<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\RateLimiter;

/** Passwordless customer login: a one-time link, valid 15 minutes, stored only as a hash. */
final class MagicLink
{
    public const TTL = 900;
    public const MAX_PER_EMAIL = 5;
    public const MAX_PER_IP = 20;
    public const WINDOW = 900;

    /** @param callable(string $email, string $name, string $link): void $send */
    public function __construct(private Db $db, private RateLimiter $limiter, private $send) {}

    /**
     * Never tells the caller whether the email has an account (the page always shows the same message).
     */
    public function request(string $email, string $ip, string $baseUrl): void
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $emailScope = 'link:email:' . hash('sha256', $email);
        $ipScope = 'link:ip:' . $ip;
        if ($this->limiter->tooMany($emailScope, self::MAX_PER_EMAIL, self::WINDOW)
            || $this->limiter->tooMany($ipScope, self::MAX_PER_IP, self::WINDOW)) {
            return;
        }
        $this->limiter->hit($emailScope);
        $this->limiter->hit($ipScope);

        $client = $this->db->one("SELECT id, name FROM clients WHERE email = ? AND status = 'active'", [$email]);
        if ($client === null) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        $this->db->run(
            'INSERT INTO login_tokens (client_id, token_hash, expires_at, ip) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL ? SECOND, ?)',
            [$client['id'], hash('sha256', $token), self::TTL, $ip]
        );
        try {
            ($this->send)($email, (string) $client['name'], rtrim($baseUrl, '/') . '/login/verify?token=' . $token);
        } catch (\Throwable) {
            // a mail failure must not reveal anything to the visitor
        }
    }

    /** True if the token exists, is unused and is not expired. Does NOT use it up (email scanners open links). */
    public function isValid(string $token): bool
    {
        return $this->db->value(
            'SELECT id FROM login_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()',
            [hash('sha256', $token)]
        ) !== null;
    }

    /** Uses the token up and returns the client id, or null. Atomic: two requests cannot both succeed. */
    public function consume(string $token): ?int
    {
        $hash = hash('sha256', $token);
        $used = $this->db->run(
            'UPDATE login_tokens SET used_at = UTC_TIMESTAMP() WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()',
            [$hash]
        )->rowCount();
        if ($used !== 1) {
            return null;
        }
        $id = $this->db->value('SELECT client_id FROM login_tokens WHERE token_hash = ?', [$hash]);
        return $id === null ? null : (int) $id;
    }
}
