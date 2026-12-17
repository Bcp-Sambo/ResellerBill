<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

/** Counts recent hits per scope (for example "admin:ip:1.2.3.4") in the database. */
final class RateLimiter
{
    public function __construct(private Db $db) {}

    public function tooMany(string $scope, int $max, int $windowSeconds): bool
    {
        $n = (int) $this->db->value(
            'SELECT COUNT(*) FROM login_attempts WHERE scope = ? AND created_at > (UTC_TIMESTAMP() - INTERVAL ? SECOND)',
            [$scope, $windowSeconds]
        );
        return $n >= $max;
    }

    public function hit(string $scope): void
    {
        $this->db->run('INSERT INTO login_attempts (scope) VALUES (?)', [$scope]);
        if (random_int(1, 50) === 1) { // tidy old rows now and then
            $this->db->run('DELETE FROM login_attempts WHERE created_at < (UTC_TIMESTAMP() - INTERVAL 1 DAY)');
        }
    }

    public function clear(string $scope): void
    {
        $this->db->run('DELETE FROM login_attempts WHERE scope = ?', [$scope]);
    }
}
