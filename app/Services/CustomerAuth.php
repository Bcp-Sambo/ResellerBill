<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\RateLimiter;

/**
 * Customer passwords. A password only works once the customer has proved they own the email address,
 * which they do by opening a one-time link we email them (that is also how they log in without a password).
 */
final class CustomerAuth
{
    public const MAX_PER_EMAIL = 5;
    public const MAX_PER_IP = 20;
    public const WINDOW = 900;
    public const MIN_LENGTH = 10;
    public const MAX_LENGTH = 128;
    /** How long after opening an email link a customer may set a new password without knowing the old one. */
    public const FRESH_SECONDS = 1800;

    public function __construct(private Db $db, private RateLimiter $limiter, private Audit $audit) {}

    /** @return array{ok:bool, error:?string, client_id:?int} */
    public function attempt(string $email, string $password, string $ip): array
    {
        $email = strtolower(trim($email));
        $emailScope = 'cust:email:' . hash('sha256', $email);
        $ipScope = 'cust:ip:' . $ip;
        if ($this->limiter->tooMany($emailScope, self::MAX_PER_EMAIL, self::WINDOW) || $this->limiter->tooMany($ipScope, self::MAX_PER_IP, self::WINDOW)) {
            return ['ok' => false, 'error' => 'Too many attempts. Please wait 15 minutes, or use an email login link instead.', 'client_id' => null];
        }
        $c = $this->db->one("SELECT id, password_hash, email_verified_at FROM clients WHERE email = ? AND status = 'active'", [$email]);
        // Always verify against some hash so timing does not reveal whether the email has an account or a password.
        $hash = $c['password_hash'] ?? password_hash('dummy', self::algo());
        $valid = password_verify($password, $hash) && $c !== null && $c['password_hash'] !== null && $c['email_verified_at'] !== null;
        if (!$valid) {
            $this->limiter->hit($emailScope);
            $this->limiter->hit($ipScope);
            $this->audit->log('client', $c ? (int) $c['id'] : null, 'client.login_failed', null, $ip);
            return ['ok' => false, 'error' => 'Wrong email or password. You can also get a one-time login link by email.', 'client_id' => null];
        }
        $this->limiter->clear($emailScope);
        if (password_needs_rehash($c['password_hash'], self::algo())) {
            $this->db->run('UPDATE clients SET password_hash = ? WHERE id = ?', [password_hash($password, self::algo()), $c['id']]);
        }
        $this->audit->log('client', (int) $c['id'], 'client.login', 'password', $ip);
        return ['ok' => true, 'error' => null, 'client_id' => (int) $c['id']];
    }

    /** Called when a customer opens a login link: that proves they own the address. */
    public function markVerified(int $clientId): void
    {
        $this->db->run('UPDATE clients SET email_verified_at = COALESCE(email_verified_at, UTC_TIMESTAMP()) WHERE id = ?', [$clientId]);
    }

    public function hasPassword(int $clientId): bool
    {
        return $this->db->value('SELECT password_hash FROM clients WHERE id = ?', [$clientId]) !== null;
    }

    /** @return string[] problems in plain words; empty when the password is acceptable */
    public static function passwordProblems(string $password, string $email = ''): array
    {
        $len = mb_strlen($password);
        if ($len < self::MIN_LENGTH) {
            return ['Use at least ' . self::MIN_LENGTH . ' characters. A few random words make a good password.'];
        }
        if ($len > self::MAX_LENGTH) {
            return ['Use at most ' . self::MAX_LENGTH . ' characters.'];
        }
        if ($email !== '' && strtolower($password) === strtolower($email)) {
            return ['The password cannot be your email address.'];
        }
        if (count(array_unique(mb_str_split($password))) < 4) {
            return ['That password is too repetitive. Mix in more different characters.'];
        }
        return [];
    }

    /**
     * Sets or changes a password. Allowed when the email is verified and one of: no password yet, the current password
     * is right, or the customer opened an email link in the last half hour (this is how "forgot password" works).
     * @return string an error in plain words, or '' when saved
     */
    public function setPassword(int $clientId, string $new, string $confirm, string $current, bool $freshLink, string $ip): string
    {
        $c = $this->db->one('SELECT email, password_hash, email_verified_at FROM clients WHERE id = ?', [$clientId]);
        if ($c === null) {
            return 'Account not found.';
        }
        if ($c['email_verified_at'] === null) {
            return 'Confirm your email address first: log in with the link we email you, then set a password.';
        }
        if ($c['password_hash'] !== null && !$freshLink) {
            $scope = 'cust:change:' . $clientId;
            if ($this->limiter->tooMany($scope, self::MAX_PER_EMAIL, self::WINDOW)) {
                return 'Too many attempts. Please wait 15 minutes.';
            }
            if (!password_verify($current, $c['password_hash'])) {
                $this->limiter->hit($scope);
                return 'Your current password is not right.';
            }
        }
        if ($new !== $confirm) {
            return 'The two new passwords do not match.';
        }
        if ($p = self::passwordProblems($new, (string) $c['email'])) {
            return $p[0];
        }
        $this->db->run('UPDATE clients SET password_hash = ? WHERE id = ?', [password_hash($new, self::algo()), $clientId]);
        $this->audit->log('client', $clientId, 'client.password_set', null, $ip);
        return '';
    }

    /**
     * "Create account": makes the client if the email is new, and the caller then emails the login link.
     * An existing email is left alone and nothing is revealed about it.
     */
    public function register(string $name, string $email): bool
    {
        $email = strtolower(trim($email));
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '' || mb_strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            return false;
        }
        $this->db->run('INSERT IGNORE INTO clients (email, name) VALUES (?, ?)', [$email, $name]);
        return true;
    }

    private static function algo(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }
}
