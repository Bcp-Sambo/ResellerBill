<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Domains;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;
use ResellerBill\Models\Settings;

/**
 * Expiry reminders at 60, 30, 14 and 7 days and on the day. Runs once a day, so the admin gets one combined
 * email per step. A row in domain_reminders is claimed before anything is sent, so nothing goes out twice;
 * when a domain is renewed its expiry date changes and the steps start again.
 */
final class DomainReminders
{
    public const STEPS = [60, 30, 14, 7, 0];

    /**
     * @param callable(array $domain, int $daysLeft):void $toClient
     * @param callable(array $domains, int $step):void $toAdmin
     */
    public function __construct(private Db $db, private Settings $settings, private $toClient, private $toAdmin) {}

    public function run(string $today): string
    {
        if ($this->settings->get('domain_reminders_on') === $today) {
            return 'domain reminders: done for today';
        }
        $rows = $this->db->all(
            "SELECT d.*, c.name AS client_name, c.email AS client_email, c.status AS client_status
             FROM domains d LEFT JOIN clients c ON c.id = d.client_id
             WHERE d.status <> 'unregistered' AND d.expires_at IS NOT NULL
               AND d.expires_at >= DATE_SUB(?, INTERVAL 3 DAY) AND d.expires_at <= DATE_ADD(?, INTERVAL 60 DAY)
             ORDER BY d.expires_at, d.domain",
            [$today, $today]
        );
        $admin = [];
        $sent = 0;
        foreach ($rows as $d) {
            $left = Format::daysBetween($today, (string) $d['expires_at']);
            $reached = array_values(array_filter(self::STEPS, fn(int $s) => $s >= max(0, $left)));
            if ($reached === []) {
                continue;
            }
            $step = min($reached);
            $new = false;
            foreach ($reached as $s) { // earlier steps that were missed are marked done, not sent late
                $n = $this->db->run(
                    'INSERT IGNORE INTO domain_reminders (domain_id, expires_on, days_before, sent_at) VALUES (?, ?, ?, UTC_TIMESTAMP())',
                    [$d['id'], $d['expires_at'], $s]
                )->rowCount();
                $new = $new || ($s === $step && $n === 1);
            }
            if (!$new) {
                continue;
            }
            $d['days_left'] = $left;
            $admin[$step][] = $d;
            if ($d['client_email'] !== null && $d['client_status'] === 'active' && $this->settings->get('domain_client_emails', '1') === '1') {
                try {
                    ($this->toClient)($d, $left);
                    $sent++;
                } catch (\Throwable) {
                    // not retried: customers must never be spammed
                }
            }
        }
        foreach ($admin as $step => $list) {
            try {
                ($this->toAdmin)($list, $step);
            } catch (\Throwable) {
                // the Domains page still shows them
            }
        }
        $this->settings->set('domain_reminders_on', $today);
        return "domain reminders sent: $sent";
    }
}
