<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Domains;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;
use ResellerBill\Services\Invoicing;

/**
 * When a domain the reseller manages is billed. It travels with the hosting it is linked to, on one invoice,
 * whichever of the two comes up first: the hosting renewal picks the domain up, or the domain (60 days before
 * expiry) brings the next hosting renewal forward. It is billed on its own only when there is no hosting to
 * join. Each expiry date is billed once. Client-managed domains and domains with no price are never billed.
 */
final class DomainBilling
{
    /** A domain this far past expiry is not added to a hosting invoice. */
    private const LAPSED_DAYS = 30;

    public function __construct(private Db $db) {}

    public static function description(string $domain): string
    {
        return "Domain renewal: $domain (1 year)";
    }

    /** True when this expiry date already has a live invoice line. */
    private function billed(array $d): bool
    {
        if ($d['billed_for_expiry'] === null || $d['billed_for_expiry'] !== $d['expires_at']) {
            return false;
        }
        $status = $d['renewal_invoice_id'] === null ? null : $this->db->value('SELECT status FROM invoices WHERE id = ?', [$d['renewal_invoice_id']]);
        return $status !== 'void';
    }

    /** Does this expiry belong to the hosting period that starts on $hostingDue? */
    private static function together(string $expires, string $hostingDue, string $cycle): bool
    {
        $gap = Format::daysBetween($hostingDue, $expires);
        // Negative: the domain expires before the hosting is due, so the hosting is brought forward with it.
        return $cycle === 'yearly' ? abs($gap) <= 366 : $gap >= -31 && $gap <= Domains::SOON_DAYS;
    }

    /** The year a renewal pays for: from the old expiry date. @return array{period_start:string, period_end:string} */
    public static function coverage(string $expires): array
    {
        return Invoicing::period($expires, 'yearly');
    }

    /**
     * Domain lines to add to a hosting renewal invoice due on $due.
     * @return array<int, array{domain_id:int, description:string, qty:int, unit_kobo:int, period_start:string, period_end:string}>
     */
    public function linesForRenewal(int $serviceId, string $due, string $cycle = 'yearly'): array
    {
        $prices = Domains::priceList($this->db);
        $out = [];
        foreach ($this->db->all("SELECT * FROM domains WHERE service_id = ? AND managed_by = 'reseller' AND expires_at IS NOT NULL AND status <> 'unregistered'
                 AND expires_at >= DATE_SUB(CURDATE(), INTERVAL " . self::LAPSED_DAYS . ' DAY) ORDER BY id', [$serviceId]) as $d) {
            $price = Domains::priceFor($d, $prices);
            if ($price === null || $price < 1 || !self::together((string) $d['expires_at'], $due, $cycle) || $this->billed($d)) {
                continue;
            }
            $out[] = ['domain_id' => (int) $d['id'], 'description' => self::description($d['domain']), 'qty' => 1, 'unit_kobo' => $price] + self::coverage((string) $d['expires_at']);
        }
        return $out;
    }

    /** Remembers which invoice carries a domain's renewal. */
    public function markBilled(int $domainId, int $invoiceId): void
    {
        $this->db->run('UPDATE domains SET renewal_invoice_id = ?, billed_for_expiry = expires_at WHERE id = ?', [$invoiceId, $domainId]);
    }

    /**
     * Invoices for domains coming up for renewal: with the hosting when the account has one to bill,
     * otherwise the domain alone. A domain-only invoice has no service, so it never suspends hosting.
     * @param callable(int):void $notify
     */
    public function run(string $today, Invoicing $invoicing, callable $notify): string
    {
        $prices = Domains::priceList($this->db);
        $rows = $this->db->all(
            "SELECT d.id FROM domains d JOIN clients c ON c.id = d.client_id AND c.status = 'active'
             WHERE d.managed_by = 'reseller' AND d.status <> 'unregistered' AND d.expires_at IS NOT NULL
               AND d.expires_at >= ? AND d.expires_at <= DATE_ADD(?, INTERVAL " . Domains::SOON_DAYS . ' DAY) ORDER BY d.expires_at, d.id',
            [$today, $today]
        );
        $made = 0;
        foreach ($rows as $row) {
            // Read again: an earlier invoice in this run may already carry it (two domains on one account).
            $d = $this->db->one('SELECT * FROM domains WHERE id = ?', [$row['id']]);
            $price = Domains::priceFor($d, $prices);
            if ($price === null || $price < 1 || $this->billed($d)) {
                continue;
            }
            $id = $this->withHosting($d, $invoicing);
            if ($id === null) {
                $id = $invoicing->create([
                    'client_id' => (int) $d['client_id'], 'kind' => 'domain', 'status' => 'sent', 'due_date' => (string) $d['expires_at'],
                    'items' => [['description' => self::description($d['domain']), 'qty' => 1, 'unit_kobo' => $price] + self::coverage((string) $d['expires_at'])],
                ]);
                $this->markBilled((int) $d['id'], $id);
            }
            $made++;
            try {
                $notify($id);
            } catch (\Throwable) {
                // an email problem never undoes the invoice
            }
        }
        return "domain invoices created: $made";
    }

    /** Brings the next hosting renewal forward so both are on one invoice, due on whichever date is first. */
    public function withHosting(array $d, Invoicing $invoicing): ?int
    {
        if ($d['service_id'] === null) {
            return null;
        }
        $s = $this->db->one(
            "SELECT s.*, p.name AS package_name FROM services s JOIN packages p ON p.id = s.package_id
             WHERE s.id = ? AND s.client_id = ? AND s.status = 'active' AND s.price_kobo > 0 AND s.next_due_date IS NOT NULL",
            [$d['service_id'], $d['client_id']]
        );
        if ($s === null || !self::together((string) $d['expires_at'], (string) $s['next_due_date'], (string) $s['cycle'])) {
            return null;
        }
        return $invoicing->createRenewal($s, min((string) $s['next_due_date'], (string) $d['expires_at'])); // null: already invoiced
    }

    /** Domains the reseller manages that cannot be billed yet, for the dashboard warning. @return string[] */
    public function missingPrice(): array
    {
        $prices = Domains::priceList($this->db);
        $out = [];
        foreach ($this->db->all("SELECT domain, renewal_price_kobo FROM domains WHERE managed_by = 'reseller' AND client_id IS NOT NULL AND expires_at IS NOT NULL AND expires_at <= CURDATE() + INTERVAL " . Domains::SOON_DAYS . ' DAY ORDER BY expires_at') as $d) {
            if (Domains::priceFor($d, $prices) === null) {
                $out[] = $d['domain'];
            }
        }
        return $out;
    }
}
