<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\PackageDetails;

/** Edit how a package looks to customers. Prices and "orderable" stay on the import screen; the WHM plan name never changes. */
final class PackagesController extends BaseController
{
    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $rows = $this->app->db()->all('SELECT * FROM packages ORDER BY sort, id');
        return $this->page($r, 'admin/packages', ['rows' => $rows], 'import', 'Packages');
    }

    public function edit(Request $r, array $params, array $old = [], array $errors = [], int $status = 200): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $p = $this->app->db()->one('SELECT * FROM packages WHERE id = ?', [(int) ($params['id'] ?? 0)]);
        if ($p === null) {
            return Response::html('Page not found', 404);
        }
        return $this->page($r, 'admin/package_edit', ['p' => $p, 'v' => $old + $p, 'errors' => $errors], 'import', 'Edit ' . $p['name'], $status);
    }

    public function update(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $db = $this->app->db();
        if ($db->one('SELECT id FROM packages WHERE id = ?', [$id]) === null) {
            return Response::html('Page not found', 404);
        }
        $res = PackageDetails::validate($r->post);
        if ($res['errors']) {
            return $this->edit($r, $params, $r->post, $res['errors'], 422);
        }
        $v = $res['values'];
        $db->run('UPDATE packages SET name = ?, features = ? WHERE id = ?', [$v['name'], $v['features'] === '' ? null : $v['features'], $id]);
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'package.update', (string) $id, $r->ip());
        Flash::set('ok', 'Package saved.');
        return Response::redirect($r->url('admin/packages'));
    }
}
