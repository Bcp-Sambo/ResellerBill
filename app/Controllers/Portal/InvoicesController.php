<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\Format;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\ClientInvoices;
use ResellerBill\Services\Invoicing;

final class InvoicesController extends BaseController
{
    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $today = Format::today((string) $this->app->settings()->get('timezone', 'Africa/Lagos'));
        $rows = (new ClientInvoices($this->app->db()))->listFor((int) $this->client()['id']);
        foreach ($rows as &$row) {
            $row['d'] = Invoicing::describe($row, $today);
        }
        unset($row);
        return $this->page($r, 'portal/invoices', ['rows' => $rows], 'invoices', 'Invoices');
    }

    /** Doubles as the receipt once the invoice is paid. */
    public function show(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $found = (new ClientInvoices($this->app->db()))->findFor((int) $this->client()['id'], (int) ($params['id'] ?? 0));
        if ($found === null) {
            return Response::html('Page not found', 404); // same answer for "not yours" and "does not exist"
        }
        $today = Format::today((string) $this->app->settings()->get('timezone', 'Africa/Lagos'));
        return $this->page($r, 'portal/invoice', $found + [
            'd' => Invoicing::describe($found['invoice'], $today),
            'bank' => (string) $this->app->settings()->get('bank_details', ''),
            'canPay' => $this->app->gateway('paystack') !== null,
            'companyName' => (string) $this->app->settings()->get('company_name', ''),
            'scripts' => ['print.js'],
            'billTo' => ['name' => (string) $this->client()['name'], 'email' => (string) $this->client()['email']],
            'brand' => \ResellerBill\Services\Invoicing::brand($this->app->settings()),
        ], 'invoices', $found['invoice']['number']);
    }
}
