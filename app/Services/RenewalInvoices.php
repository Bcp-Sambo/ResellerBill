<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;

/** Scheduler job: create the renewal invoice for services due within 7 days. */
final class RenewalInvoices
{
    public const DAYS_AHEAD = 7;

    /**
     * @param callable(int):void $notify called with the invoice id after it is created (sends the email)
     * @param int $daysAhead how long before the due date the invoice is created (at least 7)
     */
    public function __construct(private Db $db, private Invoicing $invoicing, private $notify, private int $daysAhead = self::DAYS_AHEAD) {}

    public function run(string $today): string
    {
        $services = $this->db->all(
            "SELECT s.*, p.name AS package_name FROM services s JOIN packages p ON p.id = s.package_id
             WHERE s.status = 'active' AND s.price_kobo > 0 AND s.next_due_date IS NOT NULL
               AND s.next_due_date <= DATE_ADD(?, INTERVAL ? DAY)",
            [$today, max(self::DAYS_AHEAD, $this->daysAhead)]
        );
        $created = 0;
        foreach ($services as $s) {
            $id = $this->invoicing->createRenewal($s);
            if ($id === null) {
                continue;
            }
            $created++;
            try {
                ($this->notify)($id);
            } catch (\Throwable) {
                // an email problem never undoes the invoice
            }
        }
        return "renewal invoices created: $created";
    }
}
