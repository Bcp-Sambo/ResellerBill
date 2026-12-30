<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;

/** Creates invoices and records payments. All money is integer kobo. */
final class Invoicing
{
    public function __construct(private Db $db) {}

    /**
     * @param array{client_id:int, kind:string, due_date:string, status:string, items:array<int,array{description:string,qty:int,unit_kobo:int,package_id?:?int}>, service_id?:?int, order_id?:?int, renewal_for?:?string} $d
     * @return int invoice id
     */
    public function create(array $d): int
    {
        if (!in_array($d['status'], ['draft', 'sent'], true)) {
            throw new \InvalidArgumentException('A new invoice is either a draft or sent.');
        }
        if ($d['items'] === []) {
            throw new \InvalidArgumentException('An invoice needs at least one line.');
        }
        $total = 0;
        foreach ($d['items'] as $it) {
            if ($it['qty'] < 1 || $it['unit_kobo'] < 0) {
                throw new \InvalidArgumentException('Invalid invoice line.');
            }
            $total += $it['qty'] * $it['unit_kobo'];
        }
        // Optional VAT on top (Settings > VAT): worked out once and stored, so changing the setting later never alters an invoice.
        $vat = 0;
        $vatPercent = null;
        if ((string) $this->db->value("SELECT `value` FROM settings WHERE `key` = 'vat_mode'") === 'added') {
            $rate = (string) $this->db->value("SELECT `value` FROM settings WHERE `key` = 'vat_rate'");
            if ((float) $rate > 0) {
                $vat = (int) round($total * (float) $rate / 100);
                $vatPercent = $vat > 0 ? $rate : null;
            }
        }
        return (int) $this->db->transaction(function (Db $db) use ($d, $total, $vat, $vatPercent): int {
            $number = $this->nextNumber($db);
            $id = $db->insert(
                'INSERT INTO invoices (number, client_id, service_id, order_id, status, kind, subtotal_kobo, vat_kobo, vat_percent, total_kobo, issued_at, due_date, renewal_for)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $number, $d['client_id'], $d['service_id'] ?? null, $d['order_id'] ?? null, $d['status'], $d['kind'],
                    $total, $vat, $vatPercent, $total + $vat, $d['status'] === 'sent' ? gmdate('Y-m-d H:i:s') : null, $d['due_date'], $d['renewal_for'] ?? null,
                ]
            );
            foreach ($d['items'] as $it) {
                $db->run(
                    'INSERT INTO invoice_items (invoice_id, description, qty, unit_kobo, package_id, period_start, period_end) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$id, $it['description'], $it['qty'], $it['unit_kobo'], $it['package_id'] ?? null, $it['period_start'] ?? null, $it['period_end'] ?? null]
                );
            }
            return $id;
        });
    }

    /**
     * Creates the renewal invoice for a service's current due date. Returns null if it already exists.
     * Safe to call any number of times: the database allows only one per service and due date.
     * @param array<string,mixed> $service row from services joined with package name
     * @param ?string $payBy an earlier payment date, when a domain on the invoice expires before the hosting is due
     */
    public function createRenewal(array $service, ?string $payBy = null): ?int
    {
        $due = (string) $service['next_due_date'];
        $desc = sprintf('%s hosting, %s (%s renewal)', $service['package_name'] ?? 'Hosting', $service['domain'], $service['cycle']);
        $period = self::period($due, (string) $service['cycle']);
        $items = [['description' => $desc, 'qty' => 1, 'unit_kobo' => (int) $service['price_kobo']] + $period];
        foreach ($this->db->all('SELECT name, price_kobo FROM service_addons WHERE service_id = ? ORDER BY id', [$service['id']]) as $x) {
            $items[] = ['description' => $x['name'] . ' (' . $service['cycle'] . ' renewal)', 'qty' => 1, 'unit_kobo' => (int) $x['price_kobo']] + $period;
        }
        $billing = new \ResellerBill\Domains\DomainBilling($this->db);
        $domainLines = $billing->linesForRenewal((int) $service['id'], $due, (string) $service['cycle']);
        foreach ($domainLines as $line) {
            unset($line['domain_id']);
            $items[] = $line;
        }
        try {
            $id = $this->create([
                'client_id' => (int) $service['client_id'],
                'service_id' => (int) $service['id'],
                'kind' => 'renewal',
                'status' => 'sent',
                'due_date' => $payBy ?? $due,
                'renewal_for' => $due,
                'items' => $items,
            ]);
            foreach ($domainLines as $line) {
                $billing->markBilled($line['domain_id'], $id);
            }
            return $id;
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                return null; // already invoiced for this due date
            }
            throw $e;
        }
    }

    /** Sequential INV-0001 numbers. The counter row is locked so concurrent requests never collide. */
    private function nextNumber(Db $db): string
    {
        $db->run("INSERT INTO counters (name, value) VALUES ('invoice', 0) ON DUPLICATE KEY UPDATE value = value");
        $n = (int) $db->value("SELECT value FROM counters WHERE name = 'invoice' FOR UPDATE") + 1;
        $db->run("UPDATE counters SET value = ? WHERE name = 'invoice'", [$n]);
        return 'INV-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    /** Voids an unpaid invoice and frees its renewal date and domains, so they can be billed again. */
    public function cancel(int $invoiceId): bool
    {
        return (bool) $this->db->transaction(function (Db $db) use ($invoiceId): bool {
            $n = $db->run("UPDATE invoices SET status = 'void', renewal_for = NULL WHERE id = ? AND order_id IS NULL AND status IN ('draft', 'sent', 'overdue')", [$invoiceId])->rowCount();
            if ($n !== 1) {
                return false;
            }
            $db->run('UPDATE domains SET renewal_invoice_id = NULL, billed_for_expiry = NULL WHERE renewal_invoice_id = ?', [$invoiceId]);
            return true;
        });
    }

    /** Moves a draft to sent. */
    public function markSent(int $invoiceId): bool
    {
        return $this->db->run(
            "UPDATE invoices SET status = 'sent', issued_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'draft'",
            [$invoiceId]
        )->rowCount() === 1;
    }

    /**
     * Records a confirmed payment and marks the invoice paid, in one transaction.
     * Calling it again for the same invoice or reference changes nothing.
     * A renewal moves the service's next due date forward one cycle from the OLD due date.
     * @return array{changed:bool, reason:string}
     */
    public function markPaid(int $invoiceId, string $gateway, string $reference, ?string $rawJson = null): array
    {
        try {
            return $this->db->transaction(function (Db $db) use ($invoiceId, $gateway, $reference, $rawJson): array {
                $inv = $db->one('SELECT * FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId]);
                if ($inv === null) {
                    return ['changed' => false, 'reason' => 'not_found'];
                }
                if ($inv['status'] === 'paid') {
                    return ['changed' => false, 'reason' => 'already_paid'];
                }
                if ($inv['status'] === 'void') {
                    return ['changed' => false, 'reason' => 'void'];
                }
                $db->run(
                    "INSERT INTO payments (invoice_id, gateway, reference, amount_kobo, status, raw_json, confirmed_at) VALUES (?, ?, ?, ?, 'confirmed', ?, UTC_TIMESTAMP())",
                    [$invoiceId, $gateway, $reference, $inv['total_kobo'], $rawJson]
                );
                $db->run("UPDATE invoices SET status = 'paid', paid_at = UTC_TIMESTAMP() WHERE id = ?", [$invoiceId]);
                if ($inv['kind'] === 'renewal' && $inv['service_id'] !== null) {
                    $svc = $db->one('SELECT id, cycle, next_due_date FROM services WHERE id = ? FOR UPDATE', [$inv['service_id']]);
                    if ($svc !== null && $svc['next_due_date'] !== null && $inv['renewal_for'] !== null && $svc['next_due_date'] === $inv['renewal_for']) {
                        $db->run('UPDATE services SET next_due_date = ? WHERE id = ?', [Format::addCycle($svc['next_due_date'], $svc['cycle']), $svc['id']]);
                    }
                }
                if ($inv['order_id'] !== null) {
                    $db->run("UPDATE orders SET status = 'paid' WHERE id = ? AND status = 'pending_payment'", [$inv['order_id']]);
                }
                return ['changed' => true, 'reason' => 'paid'];
            });
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                return ['changed' => false, 'reason' => 'duplicate_reference'];
            }
            throw $e;
        }
    }

    /** @return array{label:string, tone:string} */
    public static function describe(array $inv, string $today): array
    {
        switch ($inv['status']) {
            case 'paid':
                return ['label' => 'Paid', 'tone' => 'ok'];
            case 'void':
                return ['label' => 'Void', 'tone' => 'neutral'];
            case 'draft':
                return ['label' => 'Draft', 'tone' => 'neutral'];
        }
        $days = Format::daysBetween($today, (string) $inv['due_date']);
        if ($days < 0) {
            $n = -$days;
            return ['label' => 'Overdue ' . $n . ' day' . ($n === 1 ? '' : 's'), 'tone' => 'bad'];
        }
        return match (true) {
            $days === 0 => ['label' => 'Due today', 'tone' => 'warn'],
            $days === 1 => ['label' => 'Due tomorrow', 'tone' => 'warn'],
            $days <= 7 => ['label' => 'Due in ' . $days . ' days', 'tone' => 'warn'],
            default => ['label' => 'Sent', 'tone' => 'info'],
        };
    }

    /**
     * The period a payment covers: starts on $start and ends the day before the next cycle begins.
     * @return array{period_start:string, period_end:string}
     */
    public static function period(string $start, string $cycle): array
    {
        $end = (new \DateTimeImmutable(Format::addCycle($start, $cycle)))->modify('-1 day')->format('Y-m-d');
        return ['period_start' => $start, 'period_end' => $end];
    }

    /** "1-year term (15 Apr 2027 - 14 Apr 2028)", or just the dates when the span is not exactly a month or a year. */
    public static function termText(?string $start, ?string $end): string
    {
        if ($start === null || $end === null || $start === '' || $end === '') {
            return '';
        }
        $dates = Format::date($start) . ' - ' . Format::date($end);
        foreach (['yearly' => '1-year term', 'monthly' => '1-month term'] as $cycle => $label) {
            if (self::period($start, $cycle)['period_end'] === $end) {
                return "$label ($dates)";
            }
        }
        return $dates;
    }

    /** Company details printed at the top of an invoice. @return array<string,string> */
    public static function brand(\ResellerBill\Models\Settings $s): array
    {
        return [
            'name' => (string) $s->get('company_name', 'ResellerBill'),
            'address' => (string) $s->get('company_address', ''),
            'email' => (string) $s->get('support_email', ''),
            'phone' => (string) $s->get('company_phone', ''),
            'website' => (string) $s->get('company_website', ''),
            'tax_id' => (string) $s->get('company_tax_id', ''),
            // Only "included" mode prints a rate here; VAT added on top is stored on each invoice.
            'vat_rate' => (string) $s->get('vat_mode', 'included') === 'added' ? '' : (string) $s->get('vat_rate', ''),
            'terms' => trim((string) $s->get('invoice_terms', '')),
            'footer' => trim((string) $s->get('invoice_footer', 'Thank you for your business.')),
        ];
    }

    /**
     * The VAT to show on an invoice: the amount stored on it when VAT was added on top, otherwise the share inside a
     * VAT-inclusive total (when the owner enters prices with VAT included).
     * @param array<string,mixed> $inv invoice row
     * @return array{vat:int, percent:string, added:bool}
     */
    public static function vatInfo(array $inv, string $includedRate): array
    {
        if ((int) ($inv['vat_kobo'] ?? 0) > 0) {
            return ['vat' => (int) $inv['vat_kobo'], 'percent' => (string) $inv['vat_percent'], 'added' => true];
        }
        return ['vat' => self::vatIncluded((int) $inv['total_kobo'], $includedRate), 'percent' => $includedRate, 'added' => false];
    }

    /** The VAT already inside a VAT-inclusive total, in kobo. Prices are entered with VAT included, so totals never change. */
    public static function vatIncluded(int $totalKobo, string $ratePercent): int
    {
        $bp = (int) round((float) $ratePercent * 100);
        if ($bp <= 0) {
            return 0;
        }
        $net = intdiv($totalKobo * 10000 + intdiv(10000 + $bp, 2), 10000 + $bp);
        return $totalKobo - $net;
    }
}
