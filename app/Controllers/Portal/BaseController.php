<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\App;
use ResellerBill\Core\Csrf;
use ResellerBill\Core\Flash;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;

abstract class BaseController
{
    /** Pages that exist so far. Later milestones add their entries here. */
    private const NAV = [
        ['Dashboard', '/portal', 'dashboard'],
        ['Invoices', '/portal/invoices', 'invoices'],
        ['Order a service', '/order', 'order'],
        ['Account', '/portal/account', 'account'],
    ];

    public function __construct(protected App $app) {}

    protected function csrf(): Csrf
    {
        return new Csrf($_SESSION);
    }

    /** The logged-in client, or null. */
    protected function client(): ?array
    {
        $id = $_SESSION['client_id'] ?? null;
        if (!is_int($id)) {
            return null;
        }
        return $this->app->db()->one("SELECT id, email, name FROM clients WHERE id = ? AND status = 'active'", [$id]);
    }

    protected function guard(Request $r): ?Response
    {
        if ($this->client() !== null) {
            return null;
        }
        if ($r->method === 'GET' && preg_match('#^/(portal|order)(/[A-Za-z0-9/_-]*)?$#', $r->path)) {
            $_SESSION['next'] = ltrim($r->path, '/'); // after logging in, go back to what they asked for
        }
        return Response::redirect($r->url('login'));
    }

    /** Where to send a customer who just logged in: the page they first asked for, or the dashboard. */
    protected function afterLogin(Request $r): Response
    {
        $next = $_SESSION['next'] ?? '';
        unset($_SESSION['next']);
        return Response::redirect($r->url(is_string($next) && preg_match('#^(portal|order)(/[A-Za-z0-9/_-]*)?$#', $next) ? $next : 'portal'));
    }

    protected function badCsrf(Request $r): ?Response
    {
        if ($this->csrf()->verify($r->input('_csrf'))) {
            return null;
        }
        Flash::set('bad', 'Your session expired. Please try again.');
        return Response::redirect($r->url('portal'));
    }

    protected function page(Request $r, string $template, array $data, string $active, string $title, int $status = 200): Response
    {
        $client = $this->client();
        $html = $this->app->view()->render($template, $data + [
            'base' => $r->basePath,
            'csrf' => $this->csrf(),
            'area' => 'portal',
            'nav' => $client === null ? [['Order a service', '/order', 'order']] : self::NAV,
            'guest' => $client === null,
            'active' => $active,
            'title' => $title,
            'userName' => $client['name'] ?? '',
            'company' => (string) $this->app->settings()->get('company_name', 'ResellerBill'),
            'flash' => Flash::take(),
        ], 'layouts/app');
        return Response::html($html, $status);
    }
}
