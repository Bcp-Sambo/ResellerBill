<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Whm\WhmClient;
use ResellerBill\Whm\WhmException;

/**
 * Suspends and restores hosting accounts. Every method is safe to repeat: it looks at the database
 * status first and at the account's real state on WHM before it changes anything.
 */
final class ServiceLifecycle
{
    /**
     * @param callable():?WhmClient $whm
     * @param callable(string,int,?int):void|null $notify event 'suspended' or 'restored', service id, invoice id
     */
    public function __construct(private Db $db, private $whm, private Audit $audit, private $notify = null) {}

    /** @return string 'suspended' | 'already' | 'skipped' | 'failed: reason' */
    public function suspend(int $serviceId, string $reason, string $why, ?int $invoiceId = null, ?int $adminId = null): string
    {
        $svc = $this->db->one('SELECT * FROM services WHERE id = ?', [$serviceId]);
        if ($svc === null || !in_array($svc['status'], ['active', 'suspended'], true)) {
            return 'skipped';
        }
        if ($svc['status'] === 'suspended') {
            return 'already';
        }
        $whm = ($this->whm)();
        if ($whm === null) {
            return 'failed: WHM is not set up';
        }
        try {
            $acct = $whm->accountSummary((string) $svc['cpanel_user']);
            if ($acct === null) {
                $this->audit->log('system', null, 'service.suspend_failed', (string) $serviceId, '', ['error' => 'account missing on WHM']);
                return 'failed: the account does not exist on WHM';
            }
            if (!$acct['suspended']) {
                $whm->suspend((string) $svc['cpanel_user'], $reason);
            }
        } catch (WhmException $e) {
            $this->audit->log('system', null, 'service.suspend_failed', (string) $serviceId, '', ['error' => mb_substr($e->getMessage(), 0, 200)]);
            return 'failed: ' . $e->getMessage();
        }
        $changed = $this->db->run(
            "UPDATE services SET status = 'suspended', suspended_at = UTC_TIMESTAMP(), suspend_reason = ? WHERE id = ? AND status = 'active'",
            [$why, $serviceId]
        )->rowCount();
        if ($changed === 1) {
            $this->audit->log($adminId === null ? 'system' : 'admin', $adminId, 'service.suspend', (string) $serviceId, '', ['why' => $why]);
            $this->tell('suspended', $serviceId, $invoiceId);
        }
        return 'suspended';
    }

    /** @return string 'restored' | 'already' | 'skipped' | 'failed: reason' */
    public function unsuspend(int $serviceId, ?int $adminId = null): string
    {
        $svc = $this->db->one('SELECT * FROM services WHERE id = ?', [$serviceId]);
        if ($svc === null) {
            return 'skipped';
        }
        if ($svc['status'] !== 'suspended') {
            return 'already';
        }
        $whm = ($this->whm)();
        if ($whm === null) {
            return 'failed: WHM is not set up';
        }
        try {
            $acct = $whm->accountSummary((string) $svc['cpanel_user']);
            if ($acct === null) {
                return 'failed: the account does not exist on WHM';
            }
            if ($acct['suspended']) {
                $whm->unsuspend((string) $svc['cpanel_user']);
            }
        } catch (WhmException $e) {
            $this->audit->log('system', null, 'service.unsuspend_failed', (string) $serviceId, '', ['error' => mb_substr($e->getMessage(), 0, 200)]);
            return 'failed: ' . $e->getMessage();
        }
        $changed = $this->db->run("UPDATE services SET status = 'active', suspended_at = NULL, suspend_reason = NULL WHERE id = ? AND status = 'suspended'", [$serviceId])->rowCount();
        if ($changed === 1) {
            $this->audit->log($adminId === null ? 'system' : 'admin', $adminId, 'service.unsuspend', (string) $serviceId);
            $this->tell('restored', $serviceId, null);
        }
        return 'restored';
    }

    /**
     * Scheduler job. Suspends active services that have an unpaid renewal invoice more than $graceDays past due.
     * Services with auto_suspend = 0 are never touched. One failing account never stops the others.
     */
    public function suspendOverdue(string $today, int $graceDays): string
    {
        $rows = $this->db->all(
            "SELECT s.id, MIN(i.id) AS invoice_id FROM services s
             JOIN invoices i ON i.service_id = s.id AND i.kind = 'renewal' AND i.status IN ('sent', 'overdue')
             WHERE s.status = 'active' AND s.auto_suspend = 1 AND GREATEST(i.due_date, COALESCE(i.renewal_for, i.due_date)) < DATE_SUB(?, INTERVAL ? DAY)
             GROUP BY s.id ORDER BY s.id LIMIT 50",
            [$today, $graceDays]
        );
        $done = 0;
        $failed = [];
        foreach ($rows as $r) {
            $inv = $this->db->one('SELECT number FROM invoices WHERE id = ?', [$r['invoice_id']]);
            $res = $this->suspend((int) $r['id'], 'Unpaid invoice ' . ($inv['number'] ?? ''), 'overdue', (int) $r['invoice_id']);
            if ($res === 'suspended') {
                $done++;
            } elseif (str_starts_with($res, 'failed')) {
                $failed[] = "service {$r['id']} $res";
            }
        }
        return "suspended: $done" . ($failed ? '; ' . count($failed) . ' failed (' . implode('; ', array_slice($failed, 0, 3)) . ')' : '');
    }

    /**
     * Restores services that were suspended for non-payment and no longer owe an overdue renewal.
     * Runs right after a payment and again on every scheduler run, so a WHM hiccup at payment time heals itself.
     */
    public function restorePaid(string $today, ?int $onlyServiceId = null): string
    {
        $rows = $this->db->all(
            "SELECT s.id FROM services s WHERE s.status = 'suspended' AND s.suspend_reason = 'overdue'" . ($onlyServiceId ? ' AND s.id = ' . (int) $onlyServiceId : '') . "
               AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.service_id = s.id AND i.kind = 'renewal' AND i.status IN ('sent', 'overdue') AND GREATEST(i.due_date, COALESCE(i.renewal_for, i.due_date)) < ?)
             ORDER BY s.id LIMIT 50",
            [$today]
        );
        $done = 0;
        foreach ($rows as $r) {
            if ($this->unsuspend((int) $r['id']) === 'restored') {
                $done++;
            }
        }
        return "restored: $done";
    }

    private function tell(string $event, int $serviceId, ?int $invoiceId): void
    {
        if ($this->notify) {
            try {
                ($this->notify)($event, $serviceId, $invoiceId);
            } catch (\Throwable) {
                // an email problem never undoes a suspension or a restore
            }
        }
    }
}
