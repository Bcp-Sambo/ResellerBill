<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Domains;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;
use ResellerBill\Models\Settings;
use ResellerBill\Services\Audit;

/** The tracked domains: adding, checking, pricing. */
final class Domains
{
    public const MAX_BULK = 100;
    public const SOON_DAYS = 60;
    public const FAIL_LIMIT = 5;

    public function __construct(private Db $db, private Settings $settings, private ?ExpiryLookup $lookup = null) {}

    /** Every hosting account's domain is tracked automatically. Safe to run any number of times. */
    public function syncServices(): int
    {
        $rows = $this->db->all(
            "SELECT s.id, s.client_id, s.domain, s.source FROM services s
             WHERE s.domain <> '' AND s.status <> 'cancelled'
               AND NOT EXISTS (SELECT 1 FROM domains d WHERE d.domain = s.domain)
             ORDER BY s.id"
        );
        $added = 0;
        foreach ($rows as $s) {
            $name = DomainName::normalise((string) $s['domain']);
            if ($name === null) {
                continue;
            }
            $existing = $this->db->one('SELECT id, service_id FROM domains WHERE domain = ?', [$name]);
            if ($existing !== null) {
                if ($existing['service_id'] === null) { // looked up earlier, now it has a hosting account
                    $this->db->run('UPDATE domains SET service_id = ?, client_id = ? WHERE id = ?', [$s['id'], $s['client_id'], $existing['id']]);
                }
                continue;
            }
            $this->db->run(
                'INSERT IGNORE INTO domains (domain, client_id, service_id, source) VALUES (?, ?, ?, ?)',
                [$name, $s['client_id'], $s['id'], $s['source'] === 'imported' ? 'import' : 'manual']
            );
            $id = (int) $this->db->value('SELECT id FROM domains WHERE domain = ?', [$name]);
            $cached = $this->cached($name);
            if ($cached !== null) {
                $this->apply($id, $cached, $cached->status !== 'unknown');
            }
            $added++;
        }
        return $added;
    }

    /** A recent answer (last 24 hours) so the same name is not asked twice. */
    public function cached(string $domain): ?LookupResult
    {
        $c = $this->db->one('SELECT * FROM domain_lookups WHERE domain = ? AND checked_at > UTC_TIMESTAMP() - INTERVAL 1 DAY', [$domain]);
        return $c === null ? null : new LookupResult($domain, $c['status'], $c['expires_at'], $c['registrar'], $c['error']);
    }

    public function lookup(string $domain, bool $useCache = true): LookupResult
    {
        if ($useCache && ($c = $this->cached($domain)) !== null) {
            return $c;
        }
        if ($this->lookup === null) {
            throw new \LogicException('No lookup service.');
        }
        $r = $this->lookup->lookup($domain);
        if ($r->status !== 'unknown') { // failures are not remembered, so "try again" really tries again
            $this->db->run(
                'INSERT INTO domain_lookups (domain, status, expires_at, registrar, error, checked_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE status = VALUES(status), expires_at = VALUES(expires_at), registrar = VALUES(registrar), error = VALUES(error), checked_at = VALUES(checked_at)',
                [$r->domain, $r->status, $r->expiresAt, $r->registrar, $r->error]
            );
        }
        if ($this->lookup->whoisBlocked || $this->lookup->whoisWorked) {
            $this->settings->set('whois_blocked', $this->lookup->whoisWorked ? '0' : '1');
        }
        return $r;
    }

    /** Stores a lookup on a tracked domain. A failed check keeps the old date. */
    private function apply(int $id, LookupResult $r, bool $ok): void
    {
        $d = $this->db->one('SELECT domain, expires_at, registrar FROM domains WHERE id = ?', [$id]);
        if ($d === null) {
            return;
        }
        if (!$ok) {
            $this->db->run(
                'UPDATE domains SET last_checked_at = UTC_TIMESTAMP(), last_error = ?, check_fail_count = LEAST(check_fail_count + 1, 250) WHERE id = ?',
                [mb_substr((string) $r->error, 0, 255), $id]
            );
            return;
        }
        $expires = $r->expiresAt ?? $d['expires_at'];
        $today = Format::today('UTC');
        $status = $r->status === 'unregistered' ? 'unregistered' : ($expires === null ? 'unknown' : ($expires < $today ? 'expired' : 'active'));
        $this->db->run(
            'UPDATE domains SET expires_at = ?, status = ?, registrar = ?, last_checked_at = UTC_TIMESTAMP(), last_error = ?, check_fail_count = 0 WHERE id = ?',
            [$r->status === 'unregistered' ? null : $expires, $status, $d['registrar'] ?: $r->registrar, $r->error, $id]
        );
        if ($r->status !== 'unregistered' && $expires !== $d['expires_at'] && $d['expires_at'] !== null) {
            (new Audit($this->db))->log('system', null, 'domain.expiry_changed', $d['domain'], '', ['from' => $d['expires_at'], 'to' => $expires]);
        }
    }

    public function refresh(int $id): ?LookupResult
    {
        $d = $this->db->one('SELECT domain FROM domains WHERE id = ?', [$id]);
        if ($d === null) {
            return null;
        }
        $r = $this->lookup((string) $d['domain'], false);
        $this->apply($id, $r, $r->status !== 'unknown');
        return $r;
    }

    /** @return array{moved:bool, message:string} "Mark renewed": only a date that moved forward counts. */
    public function markRenewed(int $id): array
    {
        $before = $this->db->one('SELECT domain, expires_at FROM domains WHERE id = ?', [$id]);
        if ($before === null) {
            return ['moved' => false, 'message' => 'Domain not found.'];
        }
        $r = $this->lookup((string) $before['domain'], false);
        $moved = $r->expiresAt !== null && ($before['expires_at'] === null || $r->expiresAt > $before['expires_at']);
        if (!$moved) {
            $why = $r->status === 'unknown' ? 'The registry could not be checked.' : 'The registry still shows the old date. It can take a few hours to update.';
            return ['moved' => false, 'message' => $why . ' The date was not changed.'];
        }
        $this->apply($id, $r, true);
        $this->db->run('UPDATE domains SET renewal_invoice_id = NULL WHERE id = ?', [$id]);
        return ['moved' => true, 'message' => $before['domain'] . ' now expires ' . Format::date($r->expiresAt) . '.'];
    }

    /**
     * The nightly work, a little at a time: oldest first, domains close to expiry daily and the rest weekly.
     * Stops after $cap domains or $seconds, so one scheduler tick never runs long.
     */
    public function refreshDue(int $cap = 40, int $seconds = 30): string
    {
        $rows = $this->db->all(
            'SELECT id FROM domains WHERE last_checked_at IS NULL
                OR last_checked_at < UTC_TIMESTAMP() - INTERVAL IF(expires_at IS NOT NULL AND expires_at <= CURDATE() + INTERVAL ' . self::SOON_DAYS . ' DAY, 23, 167) HOUR
             ORDER BY last_checked_at IS NOT NULL, last_checked_at, id LIMIT ' . (int) $cap
        );
        $stop = microtime(true) + $seconds;
        $n = 0;
        foreach ($rows as $row) {
            if (microtime(true) >= $stop) {
                break;
            }
            $this->refresh((int) $row['id']);
            $n++;
        }
        // Dates pass even between checks.
        $this->db->run("UPDATE domains SET status = 'expired' WHERE status = 'active' AND expires_at < UTC_DATE()");
        return "domains checked: $n";
    }

    /** Makes every domain look unchecked, so the scheduler works through all of them. */
    public function queueAll(): void
    {
        $this->db->run('UPDATE domains SET last_checked_at = NULL');
    }

    /** Adds a looked-up domain. Returns '' on success or the reason it was not added. */
    public function track(string $domain, ?int $serviceId = null, ?int $clientId = null): string
    {
        $name = DomainName::normalise($domain);
        if ($name === null) {
            return "$domain is not a valid domain name.";
        }
        if ($this->db->value('SELECT id FROM domains WHERE domain = ?', [$name]) !== null) {
            return "$name is already tracked.";
        }
        [$serviceId, $clientId] = $this->link($serviceId, $clientId);
        $this->db->run('INSERT INTO domains (domain, client_id, service_id, source) VALUES (?, ?, ?, ?)', [$name, $clientId, $serviceId, 'lookup']);
        $id = (int) $this->db->value('SELECT id FROM domains WHERE domain = ?', [$name]);
        if (($c = $this->cached($name)) !== null) {
            $this->apply($id, $c, $c->status !== 'unknown');
        }
        return '';
    }

    /**
     * Puts a domain on a hosting account: tracks it if it is new, otherwise moves it there.
     * The account's client becomes the domain's client.
     * @return array{error:string, id:int}
     */
    public function attach(string $domain, int $serviceId): array
    {
        $name = DomainName::normalise($domain);
        if ($name === null) {
            return ['error' => "$domain is not a valid domain name.", 'id' => 0];
        }
        [$sid, $cid] = $this->link($serviceId, null);
        if ($sid === null) {
            return ['error' => 'Hosting account not found.', 'id' => 0];
        }
        $row = $this->db->one('SELECT id, client_id, renewal_invoice_id FROM domains WHERE domain = ?', [$name]);
        if ($row === null) {
            $error = $this->track($name, $sid);
            return ['error' => $error, 'id' => (int) $this->db->value('SELECT id FROM domains WHERE domain = ?', [$name])];
        }
        // An invoice already raised to another client says nothing about this one.
        if ((int) $row['client_id'] !== (int) $cid) {
            $this->db->run('UPDATE domains SET renewal_invoice_id = NULL, billed_for_expiry = NULL WHERE id = ?', [$row['id']]);
        }
        $this->db->run('UPDATE domains SET service_id = ?, client_id = ? WHERE id = ?', [$sid, $cid, $row['id']]);
        return ['error' => '', 'id' => (int) $row['id']];
    }

    /** A service always decides the client. @return array{0:?int,1:?int} */
    public function link(?int $serviceId, ?int $clientId): array
    {
        if ($serviceId !== null) {
            $s = $this->db->one('SELECT id, client_id FROM services WHERE id = ?', [$serviceId]);
            if ($s !== null) {
                return [(int) $s['id'], (int) $s['client_id']];
            }
        }
        return [null, $clientId !== null && $this->db->value('SELECT id FROM clients WHERE id = ?', [$clientId]) !== null ? $clientId : null];
    }

    /** @return array<string,int> extension => kobo */
    public static function priceList(Db $db): array
    {
        $out = [];
        foreach ($db->all('SELECT tld, renewal_price_kobo FROM domain_prices ORDER BY tld') as $p) {
            $out[$p['tld']] = (int) $p['renewal_price_kobo'];
        }
        return $out;
    }

    /** The domain's own price, else the longest matching extension price, else none. */
    public static function priceFor(array $domain, array $prices): ?int
    {
        if ($domain['renewal_price_kobo'] !== null) {
            return (int) $domain['renewal_price_kobo'];
        }
        foreach (DomainName::extensions((string) $domain['domain']) as $ext) {
            if (isset($prices[$ext])) {
                return $prices[$ext];
            }
        }
        return null;
    }

    public function setDomainPrice(int $id, ?int $kobo, ?int $adminId): void
    {
        $d = $this->db->one('SELECT domain, renewal_price_kobo FROM domains WHERE id = ?', [$id]);
        if ($d === null) {
            return;
        }
        $old = $d['renewal_price_kobo'] === null ? null : (int) $d['renewal_price_kobo'];
        if ($old === $kobo) {
            return;
        }
        $this->db->run('UPDATE domains SET renewal_price_kobo = ? WHERE id = ?', [$kobo, $id]);
        (new Audit($this->db))->log('admin', $adminId, 'domain.price', $d['domain'], '', ['old' => $old, 'new' => $kobo]);
    }

    /** New extension prices apply to future invoices only. */
    public function setExtensionPrice(string $tld, int $kobo, bool $clearOldOverrides, ?int $adminId): void
    {
        $old = $this->db->value('SELECT renewal_price_kobo FROM domain_prices WHERE tld = ?', [$tld]);
        if ($old !== null && (int) $old === $kobo) {
            return;
        }
        $this->db->run(
            'INSERT INTO domain_prices (tld, renewal_price_kobo, updated_at) VALUES (?, ?, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE renewal_price_kobo = VALUES(renewal_price_kobo), updated_at = VALUES(updated_at)',
            [$tld, $kobo]
        );
        if ($clearOldOverrides && $old !== null) {
            $like = '%.' . addcslashes($tld, '\\%_');
            $this->db->run('UPDATE domains SET renewal_price_kobo = NULL WHERE renewal_price_kobo = ? AND domain LIKE ?', [$old, $like]);
        }
        (new Audit($this->db))->log('admin', $adminId, 'domain.extension_price', $tld, '', ['old' => $old === null ? null : (int) $old, 'new' => $kobo]);
    }

    /** @return array{label:string, tone:string} */
    public static function describe(array $d, string $today): array
    {
        if ((int) ($d['check_fail_count'] ?? 0) >= self::FAIL_LIMIT) {
            return ['label' => 'Could not check', 'tone' => 'neutral'];
        }
        if ($d['status'] === 'unregistered') {
            return ['label' => 'Not registered', 'tone' => 'info'];
        }
        if ($d['expires_at'] === null) {
            return ['label' => 'Unknown', 'tone' => 'neutral'];
        }
        $days = Format::daysBetween($today, (string) $d['expires_at']);
        if ($days < 0) {
            return ['label' => 'Expired', 'tone' => 'bad'];
        }
        if ($days === 0) {
            return ['label' => 'Expires today', 'tone' => 'bad'];
        }
        return ['label' => $days . ' day' . ($days === 1 ? '' : 's'), 'tone' => $days <= 30 ? 'bad' : ($days <= self::SOON_DAYS ? 'warn' : 'ok')];
    }

    /** A CSV cell that a spreadsheet will not run as a formula. */
    public static function csvCell(string $v): string
    {
        return $v !== '' && str_contains("=+-@\t\r", $v[0]) ? "'" . $v : $v;
    }
}
