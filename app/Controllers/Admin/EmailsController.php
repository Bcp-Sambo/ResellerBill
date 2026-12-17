<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Request;
use ResellerBill\Core\Response;

/** Shows every customer email with made-up data, exactly as the framed HTML will look. Nothing is sent. */
final class EmailsController extends BaseController
{
    /** key => [label, when it is sent] */
    private const KINDS = [
        'invoice' => ['New invoice', 'When a renewal or manual invoice is sent.'],
        'reminder' => ['Payment reminder', 'On your reminder days before the due date.'],
        'overdue' => ['Overdue notice', 'Once, the moment an invoice becomes overdue.'],
        'receipt' => ['Payment receipt', 'When an invoice is paid.'],
        'welcome' => ['Welcome', 'When a new hosting account has been created.'],
        'login_link' => ['Login link', 'When a customer asks for a login link.'],
        'suspended' => ['Suspension notice', 'When a service is suspended for non-payment.'],
        'restored' => ['Service restored', 'When a suspended service is switched back on.'],
        'setup_failed' => ['Setup failed (to you)', 'When a paid order could not be set up on WHM. Goes to your support email.'],
    ];

    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        return $this->page($r, 'admin/emails', ['kinds' => self::KINDS], 'settings', 'Email previews');
    }

    public function show(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $key = (string) ($params['key'] ?? '');
        if (!isset(self::KINDS[$key])) {
            return Response::html('Page not found', 404);
        }
        $s = $this->app->settings();
        $company = (string) $s->get('company_name', 'ResellerBill');
        $base = rtrim((string) $this->app->config->get('app_url', ''), '/');
        $inv = ['number' => 'INV-0042', 'client_name' => 'Adaeze Okonkwo', 'due_date' => date('Y-m-d', strtotime('+7 days')), 'total_kobo' => 2500000, 'kind' => 'renewal'];
        $invoice = [
            'inv' => $inv,
            'billTo' => "12 Allen Avenue, Ikeja\nLagos, Lagos\nNigeria",
            'items' => [['description' => 'Business hosting, yearly (adaezestyle.ng)', 'qty' => 1, 'unit_kobo' => 2400000] + \ResellerBill\Services\Invoicing::period(date('Y-m-d', strtotime('+7 days')), 'yearly'), ['description' => 'SSL certificate', 'qty' => 1, 'unit_kobo' => 100000]],
            'vatRate' => (string) $s->get('vat_rate', ''), 'vat' => \ResellerBill\Services\Invoicing::vatIncluded(2500000, (string) $s->get('vat_rate', '')), 'hasPdf' => in_array($key, ['invoice', 'receipt'], true),
            'company' => $company, 'bank' => (string) $s->get('bank_details', ''), 'link' => $base . '/portal/invoices/1', 'payLink' => $base . '/pay/1/0123456789abcdef0123456789abcdef', 'kind' => $key, 'suspendOn' => date('Y-m-d', strtotime('+4 days')),
        ];
        if ($key === 'overdue') {
            $invoice['inv']['due_date'] = date('Y-m-d', strtotime('-1 day'));
        }
        $invoice['inv']['paid_at'] = date('Y-m-d H:i:s');
        $data = match ($key) {
            'welcome' => ['o' => ['name' => 'Adaeze Okonkwo', 'domain' => 'adaezestyle.ng', 'cpanel_user' => 'adaezest'], 'company' => $company, 'link' => $base . '/login'],
            'setup_failed' => ['o' => ['domain' => 'adaezestyle.ng', 'email' => 'ada@example.com', 'provision_attempts' => 2, 'last_error' => 'Package "Starter" does not exist on this server.'], 'link' => $base . '/admin'],
            'login_link' => ['name' => 'Adaeze Okonkwo', 'link' => $base . '/login/verify?token=EXAMPLE', 'company' => $company],
            'suspended', 'restored' => ['s' => ['name' => 'Adaeze Okonkwo', 'domain' => 'adaezestyle.ng'], 'inv' => ['number' => 'INV-0042', 'total_kobo' => 2500000], 'company' => $company, 'link' => $base . '/portal/invoices/1'],
            default => $invoice,
        };
        $tpl = in_array($key, ['reminder', 'overdue'], true) ? 'invoice' : $key;
        $html = $this->app->mailer()->frame($this->app->view()->render("emails/$tpl", $data));
        $resp = Response::html($html);
        // Same-site framing only, so the previews can sit inside the previews page.
        $resp->headers['X-Frame-Options'] = 'SAMEORIGIN';
        $resp->headers['Content-Security-Policy'] = "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; frame-ancestors 'self'";
        return $resp;
    }
}
