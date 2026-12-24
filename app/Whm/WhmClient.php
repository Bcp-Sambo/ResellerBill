<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Whm;

final class WhmClient
{
    public function __construct(
        private string $host,
        private string $user,
        private string $token,
        private Http $http,
    ) {}

    /** @return array<int, array{user:string, domain:string, email:string, plan:string, suspended:bool, created:int}> */
    public function listAccounts(): array
    {
        $data = $this->call('listaccts');
        $rows = [];
        foreach ($data['data']['acct'] ?? [] as $a) {
            $email = (string) ($a['email'] ?? '');
            $rows[] = [
                'user' => (string) $a['user'],
                'domain' => (string) ($a['domain'] ?? ''),
                'email' => $email === '*unknown*' ? '' : $email,
                'plan' => (string) ($a['plan'] ?? ''),
                'suspended' => !empty($a['suspended']),
                'created' => (int) ($a['unix_startdate'] ?? 0), // unix time the account was created on WHM, 0 if unknown
            ];
        }
        return $rows;
    }

    /**
     * WHM packages. Limits are MB / counts; null means unlimited.
     * @return array<int, array{name:string, disk_mb:?int, bandwidth_mb:?int, email_accounts:?int, domains:?int}>
     */
    public function listPackages(): array
    {
        $data = $this->call('listpkgs');
        $rows = [];
        foreach ($data['data']['pkg'] ?? [] as $p) {
            $rows[] = [
                'name' => (string) $p['name'],
                'disk_mb' => self::limit($p['QUOTA'] ?? null),
                'bandwidth_mb' => self::limit($p['BWLIMIT'] ?? null),
                'email_accounts' => self::limit($p['MAXPOP'] ?? null),
                'domains' => self::limit($p['MAXADDON'] ?? null),
            ];
        }
        return $rows;
    }

    /**
     * Returns the account's summary, or null if no such cPanel user exists.
     * @return array{user:string, domain:string, plan:string, suspended:bool}|null
     */
    public function accountSummary(string $cpUser): ?array
    {
        try {
            $data = $this->call('accountsummary', ['user' => $cpUser]);
        } catch (WhmException $e) {
            // WHM reports a missing user as an error, not an empty list.
            if (stripos($e->getMessage(), 'does not exist') !== false) {
                return null;
            }
            throw $e;
        }
        $a = $data['data']['acct'][0] ?? null;
        if (!is_array($a) || ($a['user'] ?? '') === '') {
            return null;
        }
        return [
            'user' => (string) $a['user'],
            'domain' => (string) ($a['domain'] ?? ''),
            'plan' => (string) ($a['plan'] ?? ''),
            'suspended' => !empty($a['suspended']),
        ];
    }

    /** The password is sent to WHM over TLS and is never stored or logged by this class. */
    public function createAccount(string $cpUser, string $domain, string $password, string $plan, string $contactEmail): void
    {
        $this->call('createacct', [
            'username' => $cpUser,
            'domain' => $domain,
            'password' => $password,
            'plan' => $plan,
            'contactemail' => $contactEmail,
        ]);
    }

    /** Sets a cPanel password. MySQL user passwords are left alone. The password travels in the body only. */
    public function changePassword(string $cpUser, #[\SensitiveParameter] string $password): void
    {
        if (!$this->http instanceof PostingHttp) {
            throw new WhmException('This connection cannot send a password safely.');
        }
        $body = http_build_query(['api.version' => 1, 'user' => $cpUser, 'password' => $password, 'db_pass_update' => 0], '', '&', PHP_QUERY_RFC3986);
        $res = $this->http->post("https://{$this->host}:2087/json-api/passwd", ["Authorization: whm {$this->user}:{$this->token}"], $body);
        $json = $res['status'] === 200 ? json_decode($res['body'], true) : null;
        if (!is_array($json) || ($json['metadata']['result'] ?? 0) !== 1) {
            throw new WhmException('WHM did not change the password.');
        }
    }

    private static function limit(mixed $v): ?int
    {
        if ($v === null || !is_numeric($v)) {
            return null; // "unlimited"
        }
        return (int) $v;
    }

    public function suspend(string $cpUser, string $reason): void
    {
        $this->call('suspendacct', ['user' => $cpUser, 'reason' => $reason]);
    }

    public function unsuspend(string $cpUser): void
    {
        $this->call('unsuspendacct', ['user' => $cpUser]);
    }

    public function createUserSession(string $cpUser): string
    {
        $data = $this->call('create_user_session', ['user' => $cpUser, 'service' => 'cpaneld']);
        $url = $data['data']['url'] ?? '';
        if ($url === '') {
            throw new WhmException('WHM returned no session URL');
        }
        return (string) $url;
    }

    /** @return array<string,mixed> */
    private function call(string $fn, array $params = []): array
    {
        $query = http_build_query(['api.version' => 1] + $params, '', '&', PHP_QUERY_RFC3986);
        $url = "https://{$this->host}:2087/json-api/{$fn}?{$query}";
        $res = $this->http->get($url, ["Authorization: whm {$this->user}:{$this->token}"]);
        if ($res['status'] !== 200) {
            throw new WhmException("WHM HTTP {$res['status']} for {$fn}");
        }
        $json = json_decode($res['body'], true);
        if (!is_array($json) && preg_match('/<title>[^<]*(one moment|just a moment|verif|captcha|security check)/i', $res['body'])) {
            // A firewall (such as Imunify360) answers with a "verifying your request" page instead of WHM.
            throw new WhmException("Blocked by a security challenge page for {$fn}");
        }
        if (!is_array($json)) {
            throw new WhmException("Invalid JSON from WHM for {$fn}");
        }
        if (($json['metadata']['result'] ?? 0) !== 1) {
            throw new WhmException("WHM {$fn} failed: " . ($json['metadata']['reason'] ?? 'unknown reason'));
        }
        return $json;
    }
}
