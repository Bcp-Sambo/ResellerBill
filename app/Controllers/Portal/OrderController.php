<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\Flash;
use ResellerBill\Core\RateLimiter;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\ClientDetails;
use ResellerBill\Services\Orders;

final class OrderController extends BaseController
{
    /** @return array<string,string> method => label, only the ones that work right now */
    private function methods(): array
    {
        $m = [];
        if ($this->app->gateway('paystack') !== null) {
            $m['paystack'] = 'Card, bank or USSD (Paystack)';
        }
        if ((string) $this->app->settings()->get('bank_details', '') !== '') {
            $m['transfer'] = 'Manual bank transfer';
        }
        return $m;
    }

    public function index(Request $r, array $old = [], string $error = '', int $status = 200): Response
    {
        $client = $this->client();
        $cycle = ($old['cycle'] ?? $r->input('cycle')) === 'yearly' ? 'yearly' : 'monthly';
        // Show every orderable package that has at least one price; the chosen cycle decides what can be bought.
        $pk = array_values(array_filter(
            $this->app->db()->all('SELECT * FROM packages WHERE orderable = 1 ORDER BY sort, id'),
            fn($p) => (int) $p['price_monthly_kobo'] > 0 || (int) $p['price_yearly_kobo'] > 0
        ));
        $recent = $client ? $this->app->db()->all(
            "SELECT o.*, p.name AS package_name FROM orders o JOIN packages p ON p.id = o.package_id WHERE o.client_id = ? ORDER BY o.id DESC LIMIT 5",
            [$client['id']]
        ) : [];
        return $this->page($r, 'portal/order', [
            'packages' => $pk,
            'addons' => (new \ResellerBill\Services\Addons($this->app->db()))->forOrderPage(),
            'chosenAddons' => array_map('strval', is_array($old['addons'] ?? null) ? $old['addons'] : []),
            'methods' => $this->methods(),
            'hasTerms' => trim((string) $this->app->settings()->get('invoice_terms', '')) !== '',
            'vatRate' => (string) $this->app->settings()->get('vat_rate', ''),
            'vatMode' => (string) $this->app->settings()->get('vat_mode', 'included') === 'added' ? 'added' : 'included',
            'old' => $old + ($client ? ($this->app->db()->one('SELECT phone, address, city, state, country FROM clients WHERE id = ?', [$client['id']]) ?? []) : []) + ['cycle' => $cycle, 'country' => 'Nigeria'],
            'error' => $error,
            'loggedIn' => $client !== null,
            'recent' => $recent,
        ], 'order', 'Order a service', $status);
    }

    public function create(Request $r): Response
    {
        if (!$this->csrf()->verify($r->input('_csrf'))) {
            Flash::set('bad', 'Your session expired. Please try again.');
            return Response::redirect($r->url('order'));
        }
        $old = ['package_id' => $r->input('package_id'), 'cycle' => $r->input('cycle'), 'domain' => $r->input('domain'), 'notes' => $r->input('notes'), 'method' => $r->input('method'), 'name' => $r->input('name'), 'email' => $r->input('email'),
            'phone' => $r->input('phone'), 'address' => $r->input('address'), 'city' => $r->input('city'), 'state' => $r->input('state'), 'country' => $r->input('country'), 'accept_terms' => $r->input('accept_terms'), 'addons' => is_array($r->post['addons'] ?? null) ? array_values($r->post['addons']) : []];
        $db = $this->app->db();
        $limiter = new RateLimiter($db);
        if ($limiter->tooMany('order:' . $r->ip(), 12, 3600)) {
            return $this->index($r, $old, 'Too many orders from this connection. Please try again later.', 429);
        }
        $limiter->hit('order:' . $r->ip());

        $methods = $this->methods();
        if (!isset($methods[$old['method']])) {
            return $this->index($r, $old, 'Choose how you want to pay.', 422);
        }
        $details = ClientDetails::validate($old, trim((string) $this->app->settings()->get('invoice_terms', '')) !== '');
        if ($details['error'] !== '') {
            return $this->index($r, $old, $details['error'], 422);
        }
        $client = $this->client();
        if ($client === null) {
            $email = strtolower($old['email']);
            if ($old['name'] === '' || mb_strlen($old['name']) > 150) {
                return $this->index($r, $old, 'Enter your name.', 422);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                return $this->index($r, $old, 'Enter a valid email address.', 422);
            }
            $row = $db->one('SELECT id, status FROM clients WHERE email = ?', [$email]);
            if ($row === null) {
                $clientId = $db->insert('INSERT INTO clients (email, name) VALUES (?, ?)', [$email, $old['name']]);
                ClientDetails::save($db, $clientId, $details['values'], false);
            } elseif ($row['status'] !== 'active') {
                return $this->index($r, $old, 'We could not take this order. Please contact support.', 422);
            } else {
                $clientId = (int) $row['id'];
                ClientDetails::save($db, $clientId, $details['values'], true); // fills blanks only
            }
        } else {
            $clientId = (int) $client['id'];
            ClientDetails::save($db, $clientId, $details['values'], false);
        }
        try {
            $made = $this->app->orders()->create($clientId, (int) $old['package_id'], $old['domain'], $old['cycle'], $old['notes'], $old['addons']);
        } catch (\InvalidArgumentException $e) {
            return $this->index($r, $old, $e->getMessage(), 422);
        }
        if (trim((string) $this->app->settings()->get('invoice_terms', '')) !== '') {
            $db->run('UPDATE orders SET terms_accepted_at = UTC_TIMESTAMP() WHERE id = ?', [$made['order_id']]);
        }
        $_SESSION['order_ids'] = array_slice(array_merge($_SESSION['order_ids'] ?? [], [$made['order_id']]), -20);
        $statusUrl = $r->url('order/status/' . $made['order_id']);
        if ($old['method'] === 'paystack') {
            try {
                $url = $this->app->payments()->startCheckout('paystack', $made['invoice_id'], $this->callbackUrl());
                return Response::redirect($url);
            } catch (\Throwable) {
                Flash::set('warn', 'We could not open the payment page just now. Press "Pay now" to try again.');
            }
        }
        return Response::redirect($statusUrl);
    }

    public function status(Request $r, array $params): Response
    {
        $order = $this->ownOrder((int) ($params['id'] ?? 0));
        if ($order === null) {
            return Response::html('Page not found', 404);
        }
        return $this->page($r, 'portal/order_status', [
            'order' => $order,
            'progress' => Orders::progress($order),
            'methods' => $this->methods(),
            'bank' => (string) $this->app->settings()->get('bank_details', ''),
            'invoice' => $this->app->db()->one('SELECT id, number, total_kobo FROM invoices WHERE id = ?', [$order['invoice_id']]),
            'scripts' => ['order-status.js'],
        ], 'order', 'Order status');
    }

    public function statusJson(Request $r, array $params): Response
    {
        $order = $this->ownOrder((int) ($params['id'] ?? 0));
        if ($order === null) {
            return Response::json(['error' => 'not_found'], 404);
        }
        $p = Orders::progress($order);
        return Response::json(['status' => $order['status'], 'steps' => $p['steps'], 'headline' => $p['headline'], 'done' => $p['done']]);
    }

    /** "Pay now" on an order that is still waiting for payment. */
    public function pay(Request $r, array $params): Response
    {
        $order = $this->ownOrder((int) ($params['id'] ?? 0));
        if ($order === null) {
            return Response::html('Page not found', 404);
        }
        $back = Response::redirect($r->url('order/status/' . $order['id']));
        if (!$this->csrf()->verify($r->input('_csrf'))) {
            Flash::set('bad', 'Your session expired. Please try again.');
            return $back;
        }
        if ($order['status'] !== 'pending_payment' || $order['invoice_id'] === null) {
            return $back;
        }
        try {
            return Response::redirect($this->app->payments()->startCheckout('paystack', (int) $order['invoice_id'], $this->callbackUrl()));
        } catch (\Throwable) {
            Flash::set('bad', 'We could not open the payment page. Please try again in a moment.');
            return $back;
        }
    }

    private function callbackUrl(): string
    {
        return rtrim((string) $this->app->config->get('app_url', ''), '/') . '/pay/return';
    }

    /** An order is visible to the customer who is logged in as its owner, or to the browser session that placed it. */
    private function ownOrder(int $id): ?array
    {
        $client = $this->client();
        $mine = in_array($id, $_SESSION['order_ids'] ?? [], true);
        $order = $this->app->db()->one(
            'SELECT o.*, p.name AS package_name, c.email AS client_email FROM orders o JOIN packages p ON p.id = o.package_id JOIN clients c ON c.id = o.client_id WHERE o.id = ?',
            [$id]
        );
        if ($order === null || !($mine || ($client !== null && (int) $client['id'] === (int) $order['client_id']))) {
            return null;
        }
        return $order;
    }
}
