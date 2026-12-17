<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Models;

use ResellerBill\Core\Db;

final class Admins
{
    public function __construct(private Db $db) {}

    public function count(): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM admins');
    }

    public function create(string $email, string $name, string $password): int
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return $this->db->insert(
            'INSERT INTO admins (email, name, password_hash) VALUES (?, ?, ?)',
            [strtolower($email), $name, password_hash($password, $algo)]
        );
    }
}
