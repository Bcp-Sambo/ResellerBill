<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Request;
use ResellerBill\Core\Response;

final class DashboardController extends BaseController
{
    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $s = $this->app->settings();
        $db = $this->app->db();
        return $this->page($r, 'admin/dashboard', [
            'failedOrders' => $db->all("SELECT o.id, o.domain, o.last_error, o.provision_attempts, o.next_retry_at, c.email FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.status = 'failed' AND o.service_id IS NULL ORDER BY o.id DESC LIMIT 20"),
            'paymentFlags' => $db->all("SELECT w.reference, w.result, w.created_at FROM webhook_events w WHERE w.result IN ('amount_mismatch') AND w.created_at > UTC_TIMESTAMP() - INTERVAL 30 DAY ORDER BY w.id DESC LIMIT 10"),
            'drift' => $this->app->drift()->report(),
            'suspendedCount' => (int) $db->value("SELECT COUNT(*) FROM services WHERE status = 'suspended'"),
            'paystackReady' => $this->app->gateway('paystack') !== null,
            'whmReady' => $s->get('whm_host', '') !== '' && $s->isSet('whm_token'),
            'smtpReady' => $s->get('smtp_host', '') !== '',
            'scheduler' => \ResellerBill\Services\Scheduler::status($s),
        ], 'dashboard', 'Dashboard');
    }
}
