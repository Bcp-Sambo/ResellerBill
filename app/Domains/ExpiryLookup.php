<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Domains;

/**
 * Finds when a domain expires: RDAP first (the registry list comes from IANA), WHOIS where there is no RDAP.
 * A timeout or server error is "unknown", never "expired" or "free", and a date is never guessed.
 */
final class ExpiryLookup
{
    public const BOOTSTRAP_URL = 'https://data.iana.org/rdap/dns.json';

    /** @var array<string,float> server => time of the last request */
    private array $lastHit = [];
    /** @var array<string,string>|null extension => RDAP base URL */
    private ?array $rdap = null;
    /** True once a WHOIS connection failed: many shared hosts block port 43. */
    public bool $whoisBlocked = false;
    public bool $whoisWorked = false;

    /** @param array<string,string> $whoisServers */
    public function __construct(private Transport $net, private string $cacheFile, private array $whoisServers, private float $gapSeconds = 1.0) {}

    public function lookup(string $domain): LookupResult
    {
        $name = DomainName::normalise($domain);
        if ($name === null) {
            return new LookupResult($domain, 'unknown', error: 'Not a valid domain name.');
        }
        $failed = null;
        try {
            $base = $this->rdapBase($name);
            if ($base !== null) {
                $r = $this->viaRdap($name, $base);
                if ($r->status !== 'unknown') {
                    return $r;
                }
                $failed = $r;
            }
        } catch (\Throwable $e) {
            $failed = new LookupResult($name, 'unknown', error: self::short($e->getMessage()));
        }
        foreach (DomainName::extensions($name) as $ext) {
            if (isset($this->whoisServers[$ext])) {
                $w = $this->viaWhois($name, $this->whoisServers[$ext]);
                return $w->status === 'unknown' && $failed !== null ? $failed : $w;
            }
        }
        return $failed ?? new LookupResult($name, 'unknown', error: 'No public registry lookup for this extension.');
    }

    private function viaRdap(string $name, string $base): LookupResult
    {
        $this->pace($base);
        $res = $this->net->get(rtrim($base, '/') . '/domain/' . $name);
        if ($res['status'] === 404) {
            return new LookupResult($name, 'unregistered');
        }
        if ($res['status'] !== 200) {
            return new LookupResult($name, 'unknown', error: 'The registry answered with error ' . $res['status'] . '.');
        }
        $data = json_decode($res['body'], true);
        if (!is_array($data)) {
            return new LookupResult($name, 'unknown', error: 'The registry sent an answer we could not read.');
        }
        $expires = null;
        foreach ((array) ($data['events'] ?? []) as $ev) {
            if (($ev['eventAction'] ?? '') === 'expiration') {
                $expires = self::date((string) ($ev['eventDate'] ?? ''));
            }
        }
        $registrar = null;
        foreach ((array) ($data['entities'] ?? []) as $ent) {
            if (!in_array('registrar', (array) ($ent['roles'] ?? []), true)) {
                continue;
            }
            foreach ((array) ($ent['vcardArray'][1] ?? []) as $v) {
                if (($v[0] ?? '') === 'fn' && is_string($v[3] ?? null)) {
                    $registrar = $v[3];
                }
            }
        }
        return new LookupResult($name, 'registered', $expires, $registrar === null ? null : mb_substr(trim($registrar), 0, 120), $expires === null ? 'The registry gave no expiry date.' : null);
    }

    private function viaWhois(string $name, string $server): LookupResult
    {
        $this->pace($server);
        try {
            $text = $this->net->whois($server, $name);
            $this->whoisWorked = true;
        } catch (\Throwable $e) {
            $this->whoisBlocked = true;
            return new LookupResult($name, 'unknown', error: self::short($e->getMessage()));
        }
        return self::parseWhois($name, $text);
    }

    public static function parseWhois(string $name, string $text): LookupResult
    {
        if (preg_match('/^\s*(?:Registry Expiry Date|Registrar Registration Expiration Date|Expiration Date|Expiry Date|Expires On|Expires)\s*:\s*(\S+)/mi', $text, $m) && ($date = self::date($m[1])) !== null) {
            $registrar = preg_match('/^\s*(?:Registrar|Sponsoring Registrar)\s*:\s*(\S.*)$/mi', $text, $r) ? mb_substr(trim($r[1]), 0, 120) : null;
            return new LookupResult($name, 'registered', $date, $registrar);
        }
        if (preg_match('/^\s*(no match|not found|no object found|domain not found|no data found|the queried object does not exist)/mi', $text)) {
            return new LookupResult($name, 'unregistered');
        }
        return new LookupResult($name, 'unknown', error: 'Could not find an expiry date in the registry answer.');
    }

    private function rdapBase(string $name): ?string
    {
        if ($this->rdap === null) {
            $json = is_file($this->cacheFile) && filemtime($this->cacheFile) > time() - 86400 ? (string) file_get_contents($this->cacheFile) : '';
            if ($json === '') {
                try {
                    $res = $this->net->get(self::BOOTSTRAP_URL);
                    if ($res['status'] === 200 && is_array(json_decode($res['body'], true))) {
                        $json = $res['body'];
                        @file_put_contents($this->cacheFile, $json, LOCK_EX);
                    }
                } catch (\Throwable) {
                    // fall back to the old copy below
                }
                if ($json === '' && is_file($this->cacheFile)) {
                    $json = (string) file_get_contents($this->cacheFile);
                }
            }
            $data = json_decode($json, true);
            if (!is_array($data) || !is_array($data['services'] ?? null)) {
                throw new \RuntimeException('Could not load the list of registries. Try again later.');
            }
            $this->rdap = [];
            foreach ($data['services'] as $s) {
                foreach ((array) ($s[1] ?? []) as $url) {
                    if (str_starts_with((string) $url, 'https://')) {
                        foreach ((array) ($s[0] ?? []) as $tld) {
                            $this->rdap[strtolower((string) $tld)] = (string) $url;
                        }
                        break;
                    }
                }
            }
        }
        foreach (DomainName::extensions($name) as $ext) {
            if (isset($this->rdap[$ext])) {
                return $this->rdap[$ext];
            }
        }
        return null;
    }

    /** At most one request per second to each registry. */
    private function pace(string $server): void
    {
        $wait = ($this->lastHit[$server] ?? 0) + $this->gapSeconds - microtime(true);
        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }
        $this->lastHit[$server] = microtime(true);
    }

    private static function date(string $s): ?string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}|^\d{1,2}-[A-Za-z]{3}-\d{4}/', $s)) {
            return null;
        }
        try {
            return (new \DateTimeImmutable($s, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');
        } catch (\Exception) {
            return null;
        }
    }

    private static function short(string $s): string
    {
        return mb_substr($s, 0, 250);
    }
}
