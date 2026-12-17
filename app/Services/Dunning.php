<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;

/** Scheduler jobs about unpaid invoices: reminders before the due date, and the overdue status after it. */
final class Dunning
{
    /**
     * @param callable(int):void $sendReminder emails the reminder for an invoice id
     * @param callable(int):void|null $sendOverdue emails the one-time overdue notice
     * @param callable():string|null $lateFeePercent the late fee setting, e.g. "5"; empty or 0 means no fee
     */
    public function __construct(private Db $db, private $sendReminder, private $sendOverdue = null, private $lateFeePercent = null) {}

    /**
     * Each step (for example 7, 3 and 1 days before the due date) is emailed at most once per invoice.
     * If the scheduler missed some days, only the most recent step is emailed; the earlier ones are marked done.
     * An invoice issued today gets no reminder today: the invoice email itself was the notice.
     * @param int[] $steps days before due
     */
    public function reminders(string $today, array $steps): string
    {
        rsort($steps);
        $sent = 0;
        $invoices = $this->db->all(
            "SELECT id, due_date, issued_at FROM invoices WHERE status = 'sent' AND due_date >= ? AND due_date <= DATE_ADD(?, INTERVAL ? DAY)",
            [$today, $today, $steps ? max($steps) : 0]
        );
        foreach ($invoices as $inv) {
            $left = Format::daysBetween($today, (string) $inv['due_date']);
            $due = array_values(array_filter($steps, fn(int $d) => $d >= $left));
            if ($due === []) {
                continue;
            }
            $fresh = [];
            foreach ($due as $d) {
                if ($this->db->run('INSERT IGNORE INTO invoice_reminders (invoice_id, days_before) VALUES (?, ?)', [$inv['id'], $d])->rowCount() === 1) {
                    $fresh[] = $d;
                }
            }
            $issuedBefore = $inv['issued_at'] !== null && substr((string) $inv['issued_at'], 0, 10) < $today;
            if ($fresh === [] || !$issuedBefore) {
                continue; // nothing new, or the invoice only just went out
            }
            $this->db->run('UPDATE invoice_reminders SET emailed = 1 WHERE invoice_id = ? AND days_before = ?', [$inv['id'], min($fresh)]);
            try {
                ($this->sendReminder)((int) $inv['id']);
            } catch (\Throwable) {
                // the step stays recorded; a failed email is not retried so customers are never spammed
            }
            $sent++;
        }
        return "reminders sent: $sent";
    }

    /** Unpaid invoices past their due date become 'overdue' and the customer is told once. Safe to repeat. */
    public function markOverdue(string $today): string
    {
        $n = 0;
        foreach ($this->db->all("SELECT id FROM invoices WHERE status = 'sent' AND due_date < ? ORDER BY id LIMIT 500", [$today]) as $row) {
            // Only the run that actually flips the status sends the email, so it can never go out twice.
            if ($this->db->run("UPDATE invoices SET status = 'overdue' WHERE id = ? AND status = 'sent'", [$row['id']])->rowCount() !== 1) {
                continue;
            }
            $n++;
            $this->applyLateFee((int) $row['id']);
            if ($this->sendOverdue) {
                try {
                    ($this->sendOverdue)((int) $row['id']);
                } catch (\Throwable) {
                    // a failed email never blocks the status change
                }
            }
        }
        return "invoices marked overdue: $n";
    }

    /** Adds the late fee line once, to renewal and manual invoices (an unpaid first order is not a late payment). */
    private function applyLateFee(int $invoiceId): void
    {
        $pct = $this->lateFeePercent ? trim((string) ($this->lateFeePercent)()) : '';
        if ($pct === '' || (float) $pct <= 0) {
            return;
        }
        try {
            $this->db->transaction(function (Db $db) use ($invoiceId, $pct): void {
                $inv = $db->one("SELECT total_kobo, kind, late_fee_kobo FROM invoices WHERE id = ? AND status = 'overdue' FOR UPDATE", [$invoiceId]);
                if ($inv === null || (int) $inv['late_fee_kobo'] > 0 || !in_array($inv['kind'], ['renewal', 'manual'], true)) {
                    return;
                }
                $fee = (int) round((int) $inv['total_kobo'] * (float) $pct / 100);
                if ($fee < 1) {
                    return;
                }
                $label = 'Late fee (' . rtrim(rtrim($pct, '0'), '.') . '%)';
                $db->run('INSERT INTO invoice_items (invoice_id, description, qty, unit_kobo) VALUES (?, ?, 1, ?)', [$invoiceId, $label, $fee]);
                $db->run('UPDATE invoices SET subtotal_kobo = subtotal_kobo + ?, total_kobo = total_kobo + ?, late_fee_kobo = ? WHERE id = ?', [$fee, $fee, $fee, $invoiceId]);
            });
        } catch (\Throwable) {
            // no fee is better than a stuck scheduler
        }
    }}
