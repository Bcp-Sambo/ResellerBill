<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;

/** What a customer can see of their invoices. Every query is scoped by client_id; drafts and void invoices are hidden. */
final class ClientInvoices
{
    public function __construct(private Db $db) {}

    /** @return array<int, array<string,mixed>> */
    public function listFor(int $clientId, int $limit = 200): array
    {
        return $this->db->all(
            "SELECT i.*, s.domain FROM invoices i LEFT JOIN services s ON s.id = i.service_id
             WHERE i.client_id = ? AND i.status IN ('sent', 'overdue', 'paid') ORDER BY i.id DESC LIMIT " . (int) $limit,
            [$clientId]
        );
    }

    /** @return array{invoice:array, items:array}|null */
    public function findFor(int $clientId, int $invoiceId): ?array
    {
        $inv = $this->db->one(
            "SELECT i.*, s.domain FROM invoices i LEFT JOIN services s ON s.id = i.service_id
             WHERE i.id = ? AND i.client_id = ? AND i.status IN ('sent', 'overdue', 'paid')",
            [$invoiceId, $clientId]
        );
        if ($inv === null) {
            return null;
        }
        return ['invoice' => $inv, 'items' => $this->db->all('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id', [$invoiceId])];
    }
}
