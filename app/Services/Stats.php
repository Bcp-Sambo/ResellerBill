<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;

/** The numbers on the admin dashboard. All money is integer kobo. */
final class Stats
{
    public function __construct(private Db $db) {}

    /** Monthly recurring revenue: active services only; a yearly price counts as one twelfth. */
    public function mrrKobo(): int
    {
        return (int) $this->db->value("SELECT COALESCE(SUM(CASE cycle WHEN 'yearly' THEN price_kobo DIV 12 ELSE price_kobo END), 0) FROM services WHERE status = 'active'");
    }

    public function activeServices(): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM services WHERE status = 'active'");
    }

    public function newServicesThisMonth(string $today): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM services WHERE status IN ('active', 'suspended') AND DATE_FORMAT(created_at, '%Y-%m') = ?", [substr($today, 0, 7)]);
    }

    /** @return array{count:int, kobo:int} unpaid invoices past their due date */
    public function overdue(string $today): array
    {
        $r = $this->db->one("SELECT COUNT(*) AS n, COALESCE(SUM(total_kobo), 0) AS t FROM invoices WHERE status IN ('sent', 'overdue') AND due_date < ?", [$today]);
        return ['count' => (int) $r['n'], 'kobo' => (int) $r['t']];
    }

    public function setupFailures(): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM orders WHERE status = 'failed' AND service_id IS NULL");
    }

    /**
     * Payments received per month for the last $months months, oldest first, empty months included.
     * @return array<int, array{month:string, label:string, kobo:int}>
     */
    public function revenueByMonth(string $today, int $months = 12): array
    {
        $first = new \DateTimeImmutable(substr($today, 0, 7) . '-01');
        $start = $first->modify('-' . ($months - 1) . ' months');
        $rows = $this->db->all(
            "SELECT DATE_FORMAT(confirmed_at, '%Y-%m') AS m, SUM(amount_kobo) AS t FROM payments WHERE status = 'confirmed' AND confirmed_at >= ? GROUP BY m",
            [$start->format('Y-m-d') . ' 00:00:00']
        );
        $by = array_column($rows, 't', 'm');
        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $d = $start->modify("+$i months");
            $key = $d->format('Y-m');
            $out[] = ['month' => $key, 'label' => $d->format('M'), 'kobo' => (int) ($by[$key] ?? 0)];
        }
        return $out;
    }

    /**
     * Every active or suspended service counted once: suspended, overdue (active but an invoice is past due) or active.
     * @return array{active:int, overdue:int, suspended:int}
     */
    public function serviceStatus(string $today): array
    {
        $suspended = (int) $this->db->value("SELECT COUNT(*) FROM services WHERE status = 'suspended'");
        $overdue = (int) $this->db->value(
            "SELECT COUNT(DISTINCT s.id) FROM services s JOIN invoices i ON i.service_id = s.id
             WHERE s.status = 'active' AND i.status IN ('sent', 'overdue') AND i.due_date < ?",
            [$today]
        );
        return ['active' => $this->activeServices() - $overdue, 'overdue' => $overdue, 'suspended' => $suspended];
    }

    /** @return array<int, array<string,mixed>> */
    public function recentOrders(int $limit = 5): array
    {
        return $this->db->all(
            'SELECT o.id, o.domain, o.cycle, o.amount_kobo, o.status, o.last_error, o.provision_attempts, c.name AS client_name, p.name AS package_name
             FROM orders o JOIN clients c ON c.id = o.client_id JOIN packages p ON p.id = o.package_id ORDER BY o.id DESC LIMIT ' . (int) $limit
        );
    }

    /** @return array<int, array<string,mixed>> the oldest unpaid overdue invoices first */
    public function overdueInvoices(string $today, int $limit = 6): array
    {
        return $this->db->all(
            "SELECT i.id, i.number, i.total_kobo, i.due_date, i.status, c.name AS client_name, s.domain FROM invoices i
             JOIN clients c ON c.id = i.client_id LEFT JOIN services s ON s.id = i.service_id
             WHERE i.status IN ('sent', 'overdue') AND i.due_date < ? ORDER BY i.due_date, i.id LIMIT " . (int) $limit,
            [$today]
        );
    }
}
