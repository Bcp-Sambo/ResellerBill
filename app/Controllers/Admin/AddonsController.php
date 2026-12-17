<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Money;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\Addons;

/** Add-on services sold next to hosting, such as managed hosting, setup fees or SSL. One-time or recurring. */
final class AddonsController extends BaseController
{
    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $rows = $this->app->db()->all('SELECT a.*, (SELECT COUNT(*) FROM service_addons sa WHERE sa.addon_id = a.id) AS in_use FROM addons a ORDER BY a.sort, a.id');
        return $this->page($r, 'admin/addons', ['rows' => $rows], 'catalog', 'Add-on services');
    }

    public function form(Request $r, array $params = [], array $old = [], array $errors = [], int $status = 200): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $a = isset($params['id']) ? $this->app->db()->one('SELECT * FROM addons WHERE id = ?', [(int) $params['id']]) : null;
        if (isset($params['id']) && $a === null) {
            return Response::html('Page not found', 404);
        }
        $plain = fn($k) => Money::plain($k === null ? null : (int) $k);
        $defaults = $a === null
            ? ['name' => '', 'description' => '', 'billing' => 'recurring', 'price_once' => '', 'price_monthly' => '', 'price_yearly' => '', 'active' => '1']
            : ['name' => $a['name'], 'description' => $a['description'], 'billing' => $a['billing'], 'price_once' => $plain($a['price_once_kobo']), 'price_monthly' => $plain($a['price_monthly_kobo']), 'price_yearly' => $plain($a['price_yearly_kobo']), 'active' => (string) $a['active']];
        return $this->page($r, 'admin/addon_edit', ['a' => $a, 'v' => $old + $defaults, 'errors' => $errors, 'scripts' => ['addon-form.js']], 'catalog', $a === null ? 'Add an add-on service' : 'Edit ' . $a['name'], $status);
    }

    public function save(Request $r, array $params = []): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $id = isset($params['id']) ? (int) $params['id'] : null;
        if ($id !== null && $db->one('SELECT id FROM addons WHERE id = ?', [$id]) === null) {
            return Response::html('Page not found', 404);
        }
        $res = Addons::validate($r->post);
        if ($res['errors']) {
            $old = ['name' => (string) ($r->post['name'] ?? ''), 'description' => (string) ($r->post['description'] ?? ''), 'billing' => ($r->post['billing'] ?? '') === 'one_time' ? 'one_time' : 'recurring',
                'price_once' => (string) ($r->post['price_once'] ?? ''), 'price_monthly' => (string) ($r->post['price_monthly'] ?? ''), 'price_yearly' => (string) ($r->post['price_yearly'] ?? ''), 'active' => !empty($r->post['active']) ? '1' : '0'];
            return $this->form($r, $params, $old, $res['errors'], 422);
        }
        $v = $res['values'];
        $args = [$v['name'], $v['description'], $v['billing'], $v['price_once_kobo'], $v['price_monthly_kobo'], $v['price_yearly_kobo'], $v['active']];
        if ($id === null) {
            $id = $db->insert('INSERT INTO addons (name, description, billing, price_once_kobo, price_monthly_kobo, price_yearly_kobo, active) VALUES (?, ?, ?, ?, ?, ?, ?)', $args);
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'addon.create', (string) $id, $r->ip());
            Flash::set('ok', 'Add-on service added.');
        } else {
            $db->run('UPDATE addons SET name = ?, description = ?, billing = ?, price_once_kobo = ?, price_monthly_kobo = ?, price_yearly_kobo = ?, active = ? WHERE id = ?', [...$args, $id]);
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'addon.update', (string) $id, $r->ip(), ['once_kobo' => $v['price_once_kobo'], 'monthly_kobo' => $v['price_monthly_kobo'], 'yearly_kobo' => $v['price_yearly_kobo']]);
            Flash::set('ok', 'Saved. Customers who already have this add-on keep the price they pay now; change it on their service page.');
        }
        return Response::redirect($r->url('admin/addons'));
    }
}
