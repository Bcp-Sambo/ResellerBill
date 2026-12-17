<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;
use ResellerBill\Whm\WhmClient;
use ResellerBill\Whm\WhmException;

/**
 * Creates the hosting account for a paid order. Safe to call any number of times for the same order:
 * a row lock plus the order's service_id make sure only one account is ever made, and a retry adopts
 * an account that an earlier, timed-out attempt already created.
 */
final class Provisioner
{
    public const MAX_AUTO_ATTEMPTS = 4;          // first try + 3 retries
    private const BACKOFF_MINUTES = [1 => 5, 2 => 30, 3 => 180];
    private const STUCK_AFTER_MINUTES = 15;      // a "provisioning" order untouched this long crashed mid-way

    /**
     * @param callable():?WhmClient $whm
     * @param callable(int):void|null $onComplete called after the service exists
     * @param callable(int):void|null $onFailed called after a failed attempt
     */
    public function __construct(private Db $db, private $whm, private string $timezone = 'Africa/Lagos', private $onComplete = null, private $onFailed = null) {}

    /** @return string 'complete' | 'failed' | 'skipped' */
    public function run(int $orderId): string
    {
        $order = $this->claim($orderId);
        if ($order === null) {
            return 'skipped';
        }
        $client = $this->db->one('SELECT * FROM clients WHERE id = ?', [$order['client_id']]);
        $pkg = $this->db->one('SELECT * FROM packages WHERE id = ?', [$order['package_id']]);
        $whm = ($this->whm)();
        if ($client === null || $pkg === null) {
            return $this->fail($order, 'The client or package no longer exists.');
        }
        if ($whm === null) {
            return $this->fail($order, 'WHM is not set up. Add the WHM details in Settings, then retry.');
        }
        try {
            [$user, $adopted] = $this->chooseUser($whm, (string) $order['domain']);
            if (!$adopted) {
                // The password is random and thrown away: customers enter cPanel through the one-click login.
                $whm->createAccount($user, (string) $order['domain'], bin2hex(random_bytes(10)), (string) $pkg['whm_plan'], (string) $client['email']);
            }
        } catch (WhmException $e) {
            return $this->fail($order, $e->getMessage());
        }
        try {
            $this->db->transaction(function (Db $db) use ($order, $user): void {
                $o = $db->one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$order['id']]);
                if ($o === null || $o['service_id'] !== null) {
                    return; // someone else finished it already
                }
                $service = $db->insert(
                    "INSERT INTO services (client_id, package_id, domain, cpanel_user, cycle, price_kobo, status, next_due_date, source)
                     VALUES (?, ?, ?, ?, ?, ?, 'active', ?, 'ordered')",
                    [$o['client_id'], $o['package_id'], $o['domain'], $user, $o['cycle'], $o['amount_kobo'], Format::addCycle(Format::today($this->timezone), $o['cycle'])]
                );
                $db->run("INSERT IGNORE INTO service_addons (service_id, addon_id, name, price_kobo) SELECT ?, addon_id, name, price_kobo FROM order_addons WHERE order_id = ? AND billing = 'recurring'", [$service, $o['id']]);
                $db->run("UPDATE orders SET status = 'complete', service_id = ?, last_error = NULL, next_retry_at = NULL WHERE id = ?", [$service, $o['id']]);
                if ($o['invoice_id'] !== null) {
                    $db->run('UPDATE invoices SET service_id = ? WHERE id = ?', [$service, $o['invoice_id']]);
                }
            });
        } catch (\PDOException $e) {
            // The WHM account exists but we could not record it (for example the username is already in our table).
            // Retry will adopt the account once the clash is fixed.
            return $this->fail($order, 'The account was created but could not be saved: ' . $e->getMessage());
        }
        if ($this->onComplete) {
            ($this->onComplete)((int) $order['id']);
        }
        return 'complete';
    }

    /** Orders whose automatic retry is due. @return int how many were attempted */
    public function runDue(): int
    {
        $ids = array_column($this->db->all(
            "SELECT id FROM orders WHERE service_id IS NULL AND (
                (status = 'failed' AND next_retry_at IS NOT NULL AND next_retry_at <= UTC_TIMESTAMP() AND provision_attempts < ?)
                OR (status = 'provisioning' AND updated_at < UTC_TIMESTAMP() - INTERVAL " . self::STUCK_AFTER_MINUTES . " MINUTE)
             ) ORDER BY id LIMIT 20",
            [self::MAX_AUTO_ATTEMPTS]
        ), 'id');
        foreach ($ids as $id) {
            $this->run((int) $id);
        }
        return count($ids);
    }

    /** Locks the order and moves it to "provisioning", or returns null when there is nothing to do. */
    private function claim(int $orderId): ?array
    {
        return $this->db->transaction(function (Db $db) use ($orderId): ?array {
            $o = $db->one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            if ($o === null || $o['service_id'] !== null) {
                return null;
            }
            $stuck = $o['status'] === 'provisioning' && strtotime((string) $o['updated_at'] . ' UTC') < time() - self::STUCK_AFTER_MINUTES * 60;
            if (!in_array($o['status'], ['paid', 'failed'], true) && !$stuck) {
                return null;
            }
            $db->run("UPDATE orders SET status = 'provisioning', provision_attempts = provision_attempts + 1, next_retry_at = NULL WHERE id = ?", [$orderId]);
            $o['provision_attempts'] = (int) $o['provision_attempts'] + 1;
            return $o;
        });
    }

    private function fail(array $order, string $error): string
    {
        $n = (int) $order['provision_attempts'];
        $minutes = self::BACKOFF_MINUTES[$n] ?? null;
        $this->db->run(
            "UPDATE orders SET status = 'failed', last_error = ?, next_retry_at = " . ($minutes === null ? 'NULL' : 'UTC_TIMESTAMP() + INTERVAL ' . (int) $minutes . ' MINUTE') . ' WHERE id = ?',
            [mb_substr($error, 0, 500), $order['id']]
        );
        if ($this->onFailed) {
            ($this->onFailed)((int) $order['id']);
        }
        return 'failed';
    }

    /** @return array{0:string, 1:bool} [cPanel user, true when the account already exists for this domain] */
    private function chooseUser(WhmClient $whm, string $domain): array
    {
        foreach (self::usernameCandidates($domain) as $user) {
            if ($this->db->value('SELECT COUNT(*) FROM services WHERE cpanel_user = ?', [$user]) > 0) {
                continue; // used by another service of ours
            }
            $existing = $whm->accountSummary($user);
            if ($existing === null) {
                return [$user, false];
            }
            if (strcasecmp($existing['domain'], $domain) === 0) {
                return [$user, true]; // an earlier attempt created it before timing out: adopt it
            }
        }
        throw new WhmException('Could not find a free cPanel username for ' . $domain . '.');
    }

    /**
     * First 8 letters/digits of the domain, starting with a letter; then the same with 1..9 and random digits added.
     * @return \Generator<string>
     */
    public static function usernameCandidates(string $domain): \Generator
    {
        $base = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $domain));
        $base = ltrim($base, '0123456789');
        $base = substr($base === '' ? 'site' : $base, 0, 8);
        yield $base;
        for ($i = 1; $i <= 9; $i++) {
            yield substr($base, 0, 8 - strlen((string) $i)) . $i;
        }
        for ($i = 0; $i < 10; $i++) {
            yield substr($base, 0, 6) . random_int(10, 99);
        }
    }
}
