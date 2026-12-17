<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\Money;
use ResellerBill\Whm\WhmClient;

/**
 * Imports existing WHM packages and accounts into ResellerBill.
 * This class only ever READS from WHM (listpkgs, listaccts). It creates clients and services
 * in our own database and never sends an invoice.
 */
final class Importer
{
    public function __construct(private Db $db, private WhmClient $whm) {}

    /**
     * Everything the import screen shows.
     * @return array{packages:array, accounts:array, total_accounts:int, imported_accounts:int}
     */
    public function preview(?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $whmPackages = $this->whm->listPackages();
        $whmAccounts = $this->whm->listAccounts();

        $saved = [];
        foreach ($this->db->all('SELECT * FROM packages') as $p) {
            $saved[$p['whm_plan']] = $p;
        }
        $used = [];
        foreach ($whmAccounts as $a) {
            $used[$a['plan']] = ($used[$a['plan']] ?? 0) + 1;
        }
        $packages = [];
        foreach ($whmPackages as $p) {
            $row = $saved[$p['name']] ?? null;
            $packages[] = $p + [
                'used' => $used[$p['name']] ?? 0,
                'saved' => $row !== null,
                'monthly_kobo' => isset($row['price_monthly_kobo']) ? (int) $row['price_monthly_kobo'] : null,
                'yearly_kobo' => isset($row['price_yearly_kobo']) ? (int) $row['price_yearly_kobo'] : null,
                'orderable' => $row !== null && (int) $row['orderable'] === 1,
            ];
        }

        $imported = array_flip(array_column($this->db->all('SELECT cpanel_user FROM services'), 'cpanel_user'));
        $clients = [];
        foreach ($this->db->all('SELECT id, email FROM clients') as $c) {
            $clients[strtolower($c['email'])] = (int) $c['id'];
        }
        $accounts = [];
        foreach ($whmAccounts as $a) {
            if (isset($imported[$a['user']])) {
                continue;
            }
            $pkg = $saved[$a['plan']] ?? null;
            $accounts[] = $a + [
                'needs_email' => $a['email'] === '',
                'client_id' => $a['email'] !== '' ? ($clients[strtolower($a['email'])] ?? null) : null,
                'monthly_kobo' => isset($pkg['price_monthly_kobo']) ? (int) $pkg['price_monthly_kobo'] : null,
                'yearly_kobo' => isset($pkg['price_yearly_kobo']) ? (int) $pkg['price_yearly_kobo'] : null,
                'due_monthly' => self::suggestDue((int) $a['created'], 'monthly', $today),
                'due_yearly' => self::suggestDue((int) $a['created'], 'yearly', $today),
            ];
        }
        return [
            'packages' => $packages,
            'accounts' => $accounts,
            'total_accounts' => count($whmAccounts),
            'imported_accounts' => count($imported),
        ];
    }

    /**
     * Saves prices and "orderable" for the selected WHM packages. Nothing is saved if any price is invalid.
     * A package with no price can never be orderable.
     * @param string[] $selected plan names; $monthly/$yearly: plan => text typed by the admin; $orderable: plan names
     * @return array{saved:int, errors:string[]}
     */
    public function savePackages(array $selected, array $monthly, array $yearly, array $orderable): array
    {
        $byName = [];
        foreach ($this->whm->listPackages() as $p) {
            $byName[$p['name']] = $p;
        }
        $rows = [];
        $errors = [];
        foreach (array_unique($selected) as $plan) {
            if (!is_string($plan) || !isset($byName[$plan])) {
                continue; // not a real WHM package: ignore anything the browser invented
            }
            $m = trim((string) ($monthly[$plan] ?? ''));
            $y = trim((string) ($yearly[$plan] ?? ''));
            $mk = $m === '' ? null : Money::parseNaira($m);
            $yk = $y === '' ? null : Money::parseNaira($y);
            if (($m !== '' && $mk === null) || ($y !== '' && $yk === null)) {
                $errors[] = "The price for $plan is not a valid amount.";
                continue;
            }
            if ($y === '' && $mk !== null && $mk > 0) {
                $yk = $mk * 12; // yearly defaults to twelve months; type a yearly price to give a discount
            }
            $priced = ($mk ?? 0) > 0 || ($yk ?? 0) > 0;
            $rows[] = [$byName[$plan], $mk, $yk, $priced && in_array($plan, $orderable, true) ? 1 : 0];
        }
        if ($errors) {
            return ['saved' => 0, 'errors' => $errors];
        }
        $this->db->transaction(function (Db $db) use ($rows): void {
            foreach ($rows as [$p, $mk, $yk, $ord]) {
                $db->run(
                    'INSERT INTO packages (whm_plan, name, disk_mb, bandwidth_mb, email_accounts, domains, price_monthly_kobo, price_yearly_kobo, orderable)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE disk_mb = VALUES(disk_mb), bandwidth_mb = VALUES(bandwidth_mb), email_accounts = VALUES(email_accounts),
                       domains = VALUES(domains), price_monthly_kobo = VALUES(price_monthly_kobo), price_yearly_kobo = VALUES(price_yearly_kobo), orderable = VALUES(orderable)',
                    [$p['name'], $p['name'], $p['disk_mb'], $p['bandwidth_mb'], $p['email_accounts'], $p['domains'], $mk, $yk, $ord]
                );
            }
        });
        return ['saved' => count($rows), 'errors' => []];
    }

    /**
     * The next billing date for an account that began at $createdUnix: its next monthly or yearly anniversary on or after $today.
     * A starting guess for the admin to confirm; null when WHM does not tell us when the account started.
     */
    public static function suggestDue(int $createdUnix, string $cycle, string $today): ?string
    {
        if ($createdUnix <= 0) {
            return null;
        }
        $start = (new \DateTimeImmutable('@' . $createdUnix));
        $day = (int) $start->format('j');
        $t = new \DateTimeImmutable($today);
        $clamp = fn(int $y, int $m): string => sprintf('%04d-%02d-%02d', $y, $m, min($day, (int) (new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m)))->format('t')));
        if ($cycle === 'yearly') {
            $m = (int) $start->format('n');
            $c = $clamp((int) $t->format('Y'), $m);
            return $c >= $today ? $c : $clamp((int) $t->format('Y') + 1, $m);
        }
        $y = (int) $t->format('Y');
        $m = (int) $t->format('n');
        $c = $clamp($y, $m);
        if ($c >= $today) {
            return $c;
        }
        return $m === 12 ? $clamp($y + 1, 1) : $clamp($y, $m + 1);
    }

    /**
     * Imports the selected cPanel users, each with its own billing cycle and next due date.
     * Domain, plan and suspended state come from WHM, never from the browser.
     * Nothing is imported if any selected account has a missing or invalid cycle or date.
     * Safe to run again: users already imported are skipped.
     * @param string[] $selected cPanel usernames
     * @param array<string,string> $cycles user => monthly|yearly;  $dues: user => Y-m-d;  $emails: user => email typed for accounts WHM has no email for
     * @return array{imported:int, already:int, missing_email:int, not_found:int}
     */
    public function importAccounts(array $selected, array $cycles, array $dues, array $emails): array
    {
        foreach (array_unique($selected) as $user) {
            if (!is_string($user)) {
                continue;
            }
            if (!in_array($cycles[$user] ?? '', ['monthly', 'yearly'], true)) {
                throw new \InvalidArgumentException("Choose monthly or yearly billing for $user.");
            }
            $due = (string) ($dues[$user] ?? '');
            $d = \DateTime::createFromFormat('!Y-m-d', $due);
            if ($d === false || $d->format('Y-m-d') !== $due) {
                throw new \InvalidArgumentException("Enter the next due date for $user. Nothing was imported.");
            }
        }
        $whm = [];
        foreach ($this->whm->listAccounts() as $a) {
            $whm[$a['user']] = $a;
        }
        $res = ['imported' => 0, 'already' => 0, 'missing_email' => 0, 'not_found' => 0];
        foreach (array_unique($selected) as $user) {
            if (!is_string($user) || !isset($whm[$user])) {
                $res['not_found']++;
                continue;
            }
            if ($this->db->value('SELECT id FROM services WHERE cpanel_user = ?', [$user]) !== null) {
                $res['already']++;
                continue;
            }
            $a = $whm[$user];
            $email = $a['email'] !== '' ? $a['email'] : (string) ($emails[$user] ?? '');
            $email = strtolower(trim($email));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $res['missing_email']++;
                continue;
            }
            try {
                $cycle = $cycles[$user];
                $dueDate = $dues[$user];
                $this->db->transaction(function (Db $db) use ($a, $email, $cycle, $dueDate): void {
                    $pkgId = $this->ensurePackage($db, $a['plan']);
                    $pkg = $db->one('SELECT price_monthly_kobo, price_yearly_kobo FROM packages WHERE id = ?', [$pkgId]);
                    $price = (int) ($pkg[$cycle === 'yearly' ? 'price_yearly_kobo' : 'price_monthly_kobo'] ?? 0);
                    $clientId = $this->findOrCreateClient($db, $email, $a['domain']);
                    $db->run(
                        'INSERT INTO services (client_id, package_id, domain, cpanel_user, cycle, price_kobo, status, next_due_date, suspended_at, source)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [
                            $clientId, $pkgId, $a['domain'], $a['user'], $cycle, $price,
                            $a['suspended'] ? 'suspended' : 'active', $dueDate,
                            $a['suspended'] ? gmdate('Y-m-d H:i:s') : null, 'imported',
                        ]
                    );
                });
                $res['imported']++;
            } catch (\PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $res['already']++; // lost a race with another import of the same user
            }
        }
        return $res;
    }

    private function ensurePackage(Db $db, string $plan): int
    {
        $plan = $plan === '' ? '(none)' : $plan;
        $id = $db->value('SELECT id FROM packages WHERE whm_plan = ?', [$plan]);
        if ($id !== null) {
            return (int) $id;
        }
        $limits = ['disk_mb' => null, 'bandwidth_mb' => null, 'email_accounts' => null, 'domains' => null];
        foreach ($this->whm->listPackages() as $p) {
            if ($p['name'] === $plan) {
                $limits = array_intersect_key($p, $limits);
            }
        }
        // Not imported on step 1: add it hidden and unpriced so the account can still be linked.
        return $db->insert(
            'INSERT INTO packages (whm_plan, name, disk_mb, bandwidth_mb, email_accounts, domains, orderable) VALUES (?, ?, ?, ?, ?, ?, 0)',
            [$plan, $plan, $limits['disk_mb'], $limits['bandwidth_mb'], $limits['email_accounts'], $limits['domains']]
        );
    }

    private function findOrCreateClient(Db $db, string $email, string $domain): int
    {
        $id = $db->value('SELECT id FROM clients WHERE email = ?', [$email]);
        return $id !== null ? (int) $id : $db->insert('INSERT INTO clients (email, name) VALUES (?, ?)', [$email, $domain !== '' ? $domain : $email]);
    }
}
