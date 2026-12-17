<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Format;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\Invoicing;
use ResellerBill\Services\PayLink;

/** Pay one invoice from the link in an email, without logging in. */
final class PayLinkController extends BaseController
{
    public function show(Request $r, array $params): Response
    {
        $inv = $this->find($params);
        if ($inv === null) {
            return Response::html('Page not found', 404);
        }
        $today = Format::today((string) $this->app->settings()->get('timezone', 'Africa/Lagos'));
        return $this->page($r, 'portal/pay', [
            'invoice' => $inv,
            'items' => $this->app->db()->all('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id', [$inv['id']]),
            'd' => Invoicing::describe($inv, $today),
            'canPay' => $this->app->gateway('paystack') !== null,
            'bank' => (string) $this->app->settings()->get('bank_details', ''),
            'sig' => (string) $params['sig'],
        ], 'invoices', 'Pay ' . $inv['number']);
    }

    public function start(Request $r, array $params): Response
    {
        $inv = $this->find($params);
        if ($inv === null) {
            return Response::html('Page not found', 404);
        }
        $back = $r->url('pay/' . $inv['id'] . '/' . $params['sig']);
        if (!$this->csrf()->verify($r->input('_csrf'))) {
            Flash::set('bad', 'Your session expired. Please try again.');
            return Response::redirect($back);
        }
        try {
            $cb = rtrim((string) $this->app->config->get('app_url', ''), '/') . '/pay/return';
            return Response::redirect($this->app->payments()->startCheckout('paystack', (int) $inv['id'], $cb));
        } catch (\Throwable) {
            Flash::set('bad', 'We could not open the payment page. Please try again in a moment.');
            return Response::redirect($back);
        }
    }

    /** @return array<string,mixed>|null the invoice when the signature is right and the invoice is one a customer can see */
    private function find(array $params): ?array
    {
        $id = (int) ($params['id'] ?? 0);
        if (!(new PayLink((string) $this->app->config->get('secret_key')))->valid($id, (string) ($params['sig'] ?? ''))) {
            return null;
        }
        return $this->app->db()->one(
            "SELECT i.*, s.domain FROM invoices i LEFT JOIN services s ON s.id = i.service_id WHERE i.id = ? AND i.status IN ('sent', 'overdue', 'paid')",
            [$id]
        );
    }
}
