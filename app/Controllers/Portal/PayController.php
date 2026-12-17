<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;

final class PayController extends BaseController
{
    /** Where Paystack sends the customer after checkout. We still verify with Paystack; the redirect alone proves nothing. */
    public function returned(Request $r): Response
    {
        $ref = $r->input('reference') ?: $r->input('trxref');
        $ref = preg_match('/^[A-Za-z0-9._=-]{1,100}$/', $ref) ? $ref : '';
        if ($ref !== '') {
            try {
                $this->app->payments()->confirm('paystack', $ref); // idempotent; the webhook may have done it already
            } catch (\Throwable) {
                // Paystack unreachable: the webhook will settle it later. The status page keeps checking.
            }
            $row = $this->app->db()->one(
                'SELECT i.id, i.order_id FROM payment_attempts a JOIN invoices i ON i.id = a.invoice_id WHERE a.gateway = ? AND a.reference = ?',
                ['paystack', $ref]
            );
            if ($row !== null) {
                if ($row['order_id'] !== null) {
                    return Response::redirect($r->url('order/status/' . $row['order_id']));
                }
                if ($this->app->db()->value('SELECT COUNT(*) FROM payment_attempt_items i JOIN payment_attempts a ON a.id = i.attempt_id WHERE a.gateway = ? AND a.reference = ?', ['paystack', $ref]) > 0) {
                    return Response::redirect($r->url($this->client() !== null ? 'portal/invoices' : 'login'));
                }
                if ($this->client() === null) {
                    // Paid from an email link: back to that invoice's pay page, which shows it as paid.
                    return Response::redirect($r->url('pay/' . $row['id'] . '/' . (new \ResellerBill\Services\PayLink((string) $this->app->config->get('secret_key')))->sign((int) $row['id'])));
                }
                return Response::redirect($r->url('portal/invoices/' . $row['id']));
            }
        }
        return Response::redirect($r->url($this->client() !== null ? 'portal/invoices' : 'login'));
    }

    /** "Pay all unpaid": one payment for every unpaid invoice. */
    public function payAll(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        try {
            $cb = rtrim((string) $this->app->config->get('app_url', ''), '/') . '/pay/return';
            return Response::redirect($this->app->payments()->startBundleCheckout('paystack', (int) $this->client()['id'], $cb));
        } catch (\Throwable) {
            Flash::set('bad', 'We could not open the payment page. Please try again in a moment.');
            return Response::redirect($r->url('portal/invoices'));
        }
    }

    /** "Pay now" on an unpaid invoice. */
    public function payInvoice(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $inv = $this->app->db()->one("SELECT id FROM invoices WHERE id = ? AND client_id = ? AND status IN ('sent', 'overdue')", [$id, $this->client()['id']]);
        if ($inv === null) {
            return Response::html('Page not found', 404);
        }
        try {
            $cb = rtrim((string) $this->app->config->get('app_url', ''), '/') . '/pay/return';
            return Response::redirect($this->app->payments()->startCheckout('paystack', $id, $cb));
        } catch (\Throwable) {
            Flash::set('bad', 'We could not open the payment page. Please try again in a moment.');
            return Response::redirect($r->url('portal/invoices/' . $id));
        }
    }
}
