<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Format;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\Scheduler;
use ResellerBill\Services\Stats;

final class DashboardController extends BaseController
{
    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $s = $this->app->settings();
        $db = $this->app->db();
        $today = Format::today((string) $s->get('timezone', 'Africa/Lagos'));
        $stats = new Stats($db);
        $overdue = $stats->overdue($today);
        $whmReady = $s->get('whm_host', '') !== '' && $s->isSet('whm_token');
        $paystackReady = $this->app->gateway('paystack') !== null;
        $smtpReady = $s->get('smtp_host', '') !== '';
        return $this->page($r, 'admin/dashboard', [
            'scheduler' => Scheduler::status($s),
            'today' => $today,
            'mrr' => $stats->mrrKobo(),
            'activeCount' => $stats->activeServices(),
            'newThisMonth' => $stats->newServicesThisMonth($today),
            'overdue' => $overdue,
            'failures' => $stats->setupFailures(),
            'revenue' => $stats->revenueByMonth($today, 12),
            'status' => $stats->serviceStatus($today),
            'orders' => $stats->recentOrders(5),
            'overdueInvoices' => $stats->overdueInvoices($today, 6),
            'paymentFlags' => $db->all("SELECT reference, created_at FROM webhook_events WHERE result = 'amount_mismatch' AND created_at > UTC_TIMESTAMP() - INTERVAL 30 DAY ORDER BY id DESC LIMIT 10"),
            'drift' => $this->app->drift()->report(),
            'noDomainPrice' => (new \ResellerBill\Domains\DomainBilling($db))->missingPrice(),
            'setup' => ['whm' => $whmReady, 'paystack' => $paystackReady, 'smtp' => $smtpReady],
            'setupDone' => $whmReady && $paystackReady && $smtpReady,
        ], 'dashboard', 'Dashboard');
    }
}
