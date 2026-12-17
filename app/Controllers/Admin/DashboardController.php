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
        return $this->page($r, 'admin/dashboard', [
            'whmReady' => $s->get('whm_host', '') !== '' && $s->isSet('whm_token'),
            'smtpReady' => $s->get('smtp_host', '') !== '',
            'scheduler' => \ResellerBill\Services\Scheduler::status($s),
        ], 'dashboard', 'Dashboard');
    }
}
