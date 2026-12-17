<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;

final class Audit
{
    public function __construct(private Db $db) {}

    /** Never put secrets or session URLs in $meta. */
    public function log(string $actorType, ?int $actorId, string $action, ?string $target = null, string $ip = '', array $meta = []): void
    {
        $this->db->run(
            'INSERT INTO audit_log (actor_type, actor_id, action, target, ip, meta_json) VALUES (?, ?, ?, ?, ?, ?)',
            [$actorType, $actorId, $action, $target, $ip, $meta ? json_encode($meta) : null]
        );
    }
}
