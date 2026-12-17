<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Models;

use ResellerBill\Core\Crypto;
use ResellerBill\Core\Db;

/** Key/value settings. Secrets listed in SECRET_KEYS are encrypted at rest. */
final class Settings
{
    public const SECRET_KEYS = ['whm_token', 'paystack_secret_key', 'flutterwave_secret_key', 'smtp_password'];

    public function __construct(private Db $db, private Crypto $crypto) {}

    public function get(string $key, ?string $default = null): ?string
    {
        $v = $this->db->value('SELECT `value` FROM settings WHERE `key` = ?', [$key]);
        if ($v === null) {
            return $default;
        }
        return in_array($key, self::SECRET_KEYS, true) && $v !== '' ? $this->crypto->decrypt((string) $v) : (string) $v;
    }

    /** True if a non-empty value is saved. Use this (not get) to show a secret as "saved" without exposing it. */
    public function isSet(string $key): bool
    {
        return (string) $this->db->value('SELECT `value` FROM settings WHERE `key` = ?', [$key]) !== '';
    }

    public function set(string $key, string $value): void
    {
        $stored = in_array($key, self::SECRET_KEYS, true) && $value !== '' ? $this->crypto->encrypt($value) : $value;
        $this->db->run(
            'INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            [$key, $stored]
        );
    }
}
