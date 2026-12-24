<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Domains;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;
use ResellerBill\Services\Invoicing;

/**
 * When a domain the reseller manages is billed. It joins the hosting renewal invoice when the two dates are
 * close; otherwise it gets its own invoice 60 days before expiry. Each expiry date is billed once.
 * Client-managed domains and domains with no price are never billed.
 */
final class DomainBilling
{
    /** Bundle when the domain expires no more than this long after the hosting is due... */
    public const AFTER_DAYS = 30;
    /** ...and not more than this long before it, so nobody is asked to pay well after the domain lapsed. */
    public const BEFORE_DAYS = 7;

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

    private static function close(string $expires, string $hostingDue): bool
    {
        $gap = Format::daysBetween($hostingDue, $expires);
        return $gap >= -self::BEFORE_DAYS && $gap <= self::AFTER_DAYS;
    }

    /**
     * Domain lines to add to a hosting renewal invoice due on $due.
     * @return array<int, array{domain_id:int, description:string, qty:int, unit_kobo:int}>
     */
    public function linesForRenewal(int $serviceId, string $due): array
    {
        $prices = Domains::priceList($this->db);
        $out = [];
        foreach ($this->db->all("SELECT * FROM domains WHERE service_id = ? AND managed_by = 'reseller' AND expires_at IS NOT NULL AND status <> 'unregistered'", [$serviceId]) as $d) {
            $price = Domains::priceFor($d, $prices);
            if ($price === null || $price < 1 || !self::close((string) $d['expires_at'], $due) || $this->billed($d)) {
                continue;
            }
            $out[] = ['domain_id' => (int) $d['id'], 'description' => self::description($d['domain']), 'qty' => 1, 'unit_kobo' => $price];
        }
        return $out;
    }

    /** Remembers which invoice carries a domain's renewal. */
    public function markBilled(int $domainId, int $invoiceId): void
    {
        $this->db->run('UPDATE domains SET renewal_invoice_id = ?, billed_for_expiry = expires_at WHERE id = ?', [$invoiceId, $domainId]);
    }

    /**
     * Separate invoices for domains that cannot join a hosting invoice. No service is put on them,
     * so an unpaid domain never suspends hosting.
     * @param callable(int):void $notify
     */
    public function run(string $today, Invoicing $invoicing, callable $notify): string
    {
        $prices = Domains::priceList($this->db);
        $rows = $this->db->all(
            "SELECT d.*, s.status AS service_status, s.next_due_date, s.price_kobo AS hosting_kobo
             FROM domains d JOIN clients c ON c.id = d.client_id AND c.status = 'active' LEFT JOIN services s ON s.id = d.service_id
             WHERE d.managed_by = 'reseller' AND d.status <> 'unregistered' AND d.expires_at IS NOT NULL
               AND d.expires_at >= ? AND d.expires_at <= DATE_ADD(?, INTERVAL " . Domains::SOON_DAYS . ' DAY)',
            [$today, $today]
        );
        $made = 0;
        foreach ($rows as $d) {
            $price = Domains::priceFor($d, $prices);
            if ($price === null || $price < 1 || $this->billed($d)) {
                continue;
            }
            $willBundle = $d['service_status'] === 'active' && (int) $d['hosting_kobo'] > 0 && $d['next_due_date'] !== null
                && self::close((string) $d['expires_at'], (string) $d['next_due_date'])
                && $this->db->value('SELECT id FROM invoices WHERE service_id = ? AND renewal_for = ?', [$d['service_id'], $d['next_due_date']]) === null;
            if ($willBundle) {
                continue;
            }
            $id = $invoicing->create([
                'client_id' => (int) $d['client_id'], 'kind' => 'domain', 'status' => 'sent', 'due_date' => (string) $d['expires_at'],
                'items' => [['description' => self::description($d['domain']), 'qty' => 1, 'unit_kobo' => $price]],
            ]);
            $this->markBilled((int) $d['id'], $id);
            $made++;
            try {
                $notify($id);
            } catch (\Throwable) {
                // an email problem never undoes the invoice
            }
        }
        return "domain invoices created: $made";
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
