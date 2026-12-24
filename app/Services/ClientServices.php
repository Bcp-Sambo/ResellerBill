<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;

/** Everything a customer can see about their services. Every query is scoped by client_id. */
final class ClientServices
{
    public const DUE_SOON_DAYS = 7;

    public function __construct(private Db $db) {}

    /** @return array<int, array<string,mixed>> */
    public function listFor(int $clientId): array
    {
        return $this->db->all(
            'SELECT s.*, p.name AS package_name, p.disk_mb,
                (SELECT domain FROM domains d WHERE d.service_id = s.id AND d.client_id = s.client_id ORDER BY d.id LIMIT 1) AS tracked_domain,
                (SELECT expires_at FROM domains d WHERE d.service_id = s.id AND d.client_id = s.client_id ORDER BY d.id LIMIT 1) AS domain_expires
             FROM services s JOIN packages p ON p.id = s.package_id WHERE s.client_id = ? ORDER BY s.domain',
            [$clientId]
        );
    }

    /** One service, only if it belongs to this client. */
    public function findFor(int $clientId, int $serviceId): ?array
    {
        return $this->db->one('SELECT * FROM services WHERE id = ? AND client_id = ?', [$serviceId, $clientId]);
    }

    /** The service to open in cPanel: must belong to the client and be active. */
    public function openable(int $clientId, int $serviceId): ?array
    {
        $s = $this->findFor($clientId, $serviceId);
        return ($s !== null && $s['status'] === 'active') ? $s : null;
    }

    /**
     * Label and chip colour for a service card.
     * @return array{label:string, tone:string, group:string} group is the filter it belongs to: active|due|setup|other
     */
    public static function describe(array $s, string $today): array
    {
        $status = (string) $s['status'];
        if ($status === 'suspended') {
            return ['label' => 'Suspended', 'tone' => 'bad', 'group' => 'other'];
        }
        if ($status === 'cancelled') {
            return ['label' => 'Cancelled', 'tone' => 'neutral', 'group' => 'other'];
        }
        if ($status === 'pending' || $status === 'provisioning_failed') {
            return ['label' => 'Setting up', 'tone' => 'info', 'group' => 'setup']; // customers never see the failure detail
        }
        $due = (string) ($s['next_due_date'] ?? '');
        if ($due !== '') {
            $days = Format::daysBetween($today, $due);
            if ($days < 0) {
                return ['label' => 'Overdue', 'tone' => 'bad', 'group' => 'due'];
            }
            if ($days <= self::DUE_SOON_DAYS) {
                return ['label' => $days === 0 ? 'Due today' : 'Due in ' . $days . ' day' . ($days === 1 ? '' : 's'), 'tone' => 'warn', 'group' => 'due'];
            }
        }
        return ['label' => 'Active', 'tone' => 'ok', 'group' => 'active'];
    }
}
