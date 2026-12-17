<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\RateLimiter;

final class AdminAuth
{
    public const MAX_PER_EMAIL = 5;
    public const MAX_PER_IP = 20;
    public const WINDOW = 900; // 15 minutes

    public function __construct(private Db $db, private RateLimiter $limiter, private Audit $audit) {}

    /** @return array{ok:bool, error:?string, admin:?array} */
    public function attempt(string $email, string $password, string $ip): array
    {
        $email = strtolower(trim($email));
        $emailScope = 'admin:email:' . hash('sha256', $email);
        $ipScope = 'admin:ip:' . $ip;

        if ($this->limiter->tooMany($emailScope, self::MAX_PER_EMAIL, self::WINDOW)
            || $this->limiter->tooMany($ipScope, self::MAX_PER_IP, self::WINDOW)) {
            $this->audit->log('admin', null, 'admin.login_throttled', null, $ip);
            return ['ok' => false, 'error' => 'Too many attempts. Please wait 15 minutes and try again.', 'admin' => null];
        }

        $admin = $this->db->one('SELECT * FROM admins WHERE email = ?', [$email]);
        // Always verify against some hash so timing does not reveal whether the email exists.
        $hash = $admin['password_hash'] ?? password_hash('dummy', defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
        $valid = password_verify($password, $hash) && $admin !== null;

        if (!$valid) {
            $this->limiter->hit($emailScope);
            $this->limiter->hit($ipScope);
            $this->audit->log('admin', $admin ? (int) $admin['id'] : null, 'admin.login_failed', null, $ip);
            return ['ok' => false, 'error' => 'Wrong email or password.', 'admin' => null];
        }

        $this->limiter->clear($emailScope);
        $this->db->run('UPDATE admins SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [$admin['id']]);
        $this->audit->log('admin', (int) $admin['id'], 'admin.login', null, $ip);
        return ['ok' => true, 'error' => null, 'admin' => $admin];
    }
}
