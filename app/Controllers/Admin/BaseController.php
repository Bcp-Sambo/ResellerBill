<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\App;
use ResellerBill\Core\Csrf;
use ResellerBill\Core\Flash;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;

abstract class BaseController
{
    /** Pages that exist so far. Later milestones add their entries here. */
    private const NAV = [
        ['Dashboard', '/admin', 'dashboard'],
        ['Clients', '/admin/clients', 'clients'],
        ['Services', '/admin/services', 'services'],
        ['Invoices', '/admin/invoices', 'invoices'],
        ['Domains', '/admin/domains', 'domains'],
        ['Catalog', '/admin/packages', 'catalog'],
        ['Import', '/admin/import', 'import'],
        ['Settings', '/admin/settings', 'settings'],
    ];

    public function __construct(protected App $app) {}

    protected function csrf(): Csrf
    {
        return new Csrf($_SESSION);
    }

    /** The logged-in admin row, or null. */
    protected function admin(): ?array
    {
        $id = $_SESSION['admin_id'] ?? null;
        if (!is_int($id)) {
            return null;
        }
        return $this->app->db()->one('SELECT id, email, name FROM admins WHERE id = ?', [$id]);
    }

    /** Returns a redirect when nobody is logged in, otherwise null. */
    protected function guard(Request $r): ?Response
    {
        return $this->admin() === null ? Response::redirect($r->url('admin/login')) : null;
    }

    protected function badCsrf(Request $r): ?Response
    {
        if ($this->csrf()->verify($r->input('_csrf'))) {
            return null;
        }
        Flash::set('bad', 'Your session expired. Please try again.');
        return Response::redirect($r->url('admin'));
    }

    /** The newer version found by the last check, or '' when there is none. Never makes a web request. */
    private function updateVersion(): string
    {
        try {
            return (string) ($this->app->updater()->available()['version'] ?? '');
        } catch (\Throwable) {
            return '';
        }
    }

    protected function page(Request $r, string $template, array $data, string $active, string $title, int $status = 200): Response
    {
        $admin = $this->admin();
        $html = $this->app->view()->render($template, $data + [
            'base' => $r->basePath,
            'csrf' => $this->csrf(),
            'area' => 'admin',
            'nav' => self::NAV,
            'active' => $active,
            'title' => $title,
            'userName' => $admin['name'] ?? '',
            'company' => (string) $this->app->settings()->get('company_name', 'ResellerBill'),
            'flash' => Flash::take(),
            'updateBanner' => $active === 'updates' ? '' : $this->updateVersion(),
        ], 'layouts/app');
        return Response::html($html, $status);
    }
}
