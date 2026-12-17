<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Format;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\ClientInvoices;
use ResellerBill\Services\ClientServices;
use ResellerBill\Services\Invoicing;

final class DashboardController extends BaseController
{
    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $client = $this->client();
        $today = Format::today((string) $this->app->settings()->get('timezone', 'Africa/Lagos'));
        $services = (new ClientServices($this->app->db()))->listFor((int) $client['id']);

        $counts = ['all' => 0, 'active' => 0, 'due' => 0, 'setup' => 0];
        $cards = [];
        $next = null;
        foreach ($services as $s) {
            $d = ClientServices::describe($s, $today);
            $counts['all']++;
            if (isset($counts[$d['group']])) {
                $counts[$d['group']]++;
            }
            $cards[] = $s + ['d' => $d];
            if (in_array($s['status'], ['active'], true) && !empty($s['next_due_date']) && ($next === null || $s['next_due_date'] < $next['next_due_date'])) {
                $next = $s;
            }
        }
        $filter = in_array($r->input('filter'), ['active', 'due', 'setup'], true) ? $r->input('filter') : 'all';
        if ($filter !== 'all') {
            $cards = array_values(array_filter($cards, fn($c) => $c['d']['group'] === $filter));
        }
        $invoices = (new ClientInvoices($this->app->db()))->listFor((int) $client['id'], 50);
        $unpaidCount = 0;
        $unpaidTotal = 0;
        foreach ($invoices as &$inv) {
            $inv['d'] = Invoicing::describe($inv, $today);
            if ($inv['status'] !== 'paid') {
                $unpaidCount++;
                $unpaidTotal += (int) $inv['total_kobo'];
            }
        }
        unset($inv);
        $me = $this->app->db()->one('SELECT password_hash, phone, address FROM clients WHERE id = ?', [(int) $client['id']]);
        return $this->page($r, 'portal/dashboard', [
            'needsPassword' => $me['password_hash'] === null,
            'needsDetails' => trim((string) $me['phone']) === '' || trim((string) $me['address']) === '',
            'invoices' => array_slice($invoices, 0, 5),
            'unpaidCount' => $unpaidCount,
            'unpaidTotal' => $unpaidTotal,
            'cards' => $cards,
            'counts' => $counts,
            'filter' => $filter,
            'next' => $next,
            'suspended' => count(array_filter($services, fn($s) => $s['status'] === 'suspended')),
        ], 'dashboard', 'Your hosting');
    }

    /** One-click cPanel. The session URL is never logged or stored. */
    public function openCpanel(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $client = $this->client();
        $service = (new ClientServices($this->app->db()))->openable((int) $client['id'], (int) ($params['id'] ?? 0));
        if ($service === null) {
            return Response::html('Page not found', 404); // same answer for "not yours" and "does not exist"
        }
        $whm = $this->app->whm();
        if ($whm === null) {
            Flash::set('bad', 'We could not open cPanel right now. Please contact support.');
            return Response::redirect($r->url('portal'));
        }
        try {
            $url = $whm->createUserSession((string) $service['cpanel_user']);
        } catch (\Throwable) {
            Flash::set('bad', 'We could not open cPanel right now. Please try again in a moment or contact support.');
            return Response::redirect($r->url('portal'));
        }
        $this->app->audit()->log('client', (int) $client['id'], 'client.cpanel_open', 'service:' . $service['id'], $r->ip());
        return Response::redirect($url);
    }
}
