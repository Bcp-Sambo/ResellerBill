<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\PackageDetails;

/**
 * The hosting packages you sell: add one, rename it, change its prices and what it includes.
 * The WHM plan name behind a package never changes, because new accounts are created on that plan.
 */
final class PackagesController extends BaseController
{
    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $rows = $this->app->db()->all(
            "SELECT p.*, (SELECT COUNT(*) FROM services s WHERE s.package_id = p.id AND s.status <> 'cancelled') AS accounts FROM packages p ORDER BY p.sort, p.id"
        );
        return $this->page($r, 'admin/packages', ['rows' => $rows], 'catalog', 'Catalog');
    }

    public function create(Request $r, array $params = [], array $old = [], array $errors = [], int $status = 200): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        return $this->page($r, 'admin/package_edit', ['p' => null, 'v' => $old + ['name' => '', 'whm_plan' => '', 'features' => '', 'monthly' => '', 'yearly' => '', 'orderable' => '1'], 'errors' => $errors, 'affected' => []], 'catalog', 'Add a package', $status);
    }

    public function store(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $plan = trim((string) ($r->post['whm_plan'] ?? ''));
        $res = PackageDetails::validate($r->post + ['name' => $plan]);
        $prices = PackageDetails::validatePrices($r->post);
        $errors = $res['errors'] + $prices['errors'];
        if ($plan === '' || mb_strlen($plan) > 100) {
            $errors['whm_plan'] = 'Enter the exact name of the package on WHM.';
        } elseif ($db->value('SELECT id FROM packages WHERE whm_plan = ?', [$plan]) !== null) {
            $errors['whm_plan'] = 'This WHM package is already in your catalog.';
        }
        // The disk, email and domain limits come from WHM when it is connected, so the order page can show them.
        $limits = ['disk_mb' => null, 'bandwidth_mb' => null, 'email_accounts' => null, 'domains' => null];
        $note = '';
        $haveLimits = false;
        if (!isset($errors['whm_plan'])) {
            $whm = $this->app->whm();
            if ($whm === null) {
                $note = 'WHM is not connected, so we could not check that this package exists there.';
            } else {
                try {
                    $found = null;
                    foreach ($whm->listPackages() as $p) {
                        if ($p['name'] === $plan) {
                            $found = $p;
                        }
                    }
                    if ($found === null) {
                        $errors['whm_plan'] = 'WHM has no package with this exact name. Create it in WHM first, or check the spelling.';
                    } else {
                        $limits = array_intersect_key($found, $limits);
                        $haveLimits = true;
                    }
                } catch (\Throwable) {
                    $note = 'We could not reach WHM to check the package, so it was added without checking.';
                }
            }
        }
        if (!$errors && $res['values']['features'] === '' && !$haveLimits) {
            $errors['features'] = 'WHM details are not available, so describe what this package includes.';
        }
        $old = ['name' => $res['values']['name'], 'whm_plan' => $plan, 'features' => $res['values']['features'], 'monthly' => (string) ($r->post['monthly'] ?? ''), 'yearly' => (string) ($r->post['yearly'] ?? ''), 'orderable' => !empty($r->post['orderable']) ? '1' : '0'];
        if ($errors) {
            return $this->create($r, [], $old, $errors, 422);
        }
        $priced = ($prices['monthly'] ?? 0) > 0 || ($prices['yearly'] ?? 0) > 0;
        $id = $db->insert(
            'INSERT INTO packages (whm_plan, name, disk_mb, bandwidth_mb, email_accounts, domains, features, price_monthly_kobo, price_yearly_kobo, orderable) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$plan, $res['values']['name'], $limits['disk_mb'], $limits['bandwidth_mb'], $limits['email_accounts'], $limits['domains'], $res['values']['features'] === '' ? null : $res['values']['features'], $prices['monthly'], $prices['yearly'], $priced && !empty($r->post['orderable']) ? 1 : 0]
        );
        $this->saveServers($db, $id, $r);
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'package.create', (string) $id, $r->ip());
        Flash::set($note === '' ? 'ok' : 'warn', 'Package added.' . ($note === '' ? '' : ' ' . $note));
        return Response::redirect($r->url('admin/packages'));
    }

    /** Optional per-package nameservers and IP; empty means the values in Settings. */
    private function saveServers(\ResellerBill\Core\Db $db, int $id, Request $r): void
    {
        $ip = mb_substr($r->input('server_ip'), 0, 45);
        $db->run('UPDATE packages SET ns1 = ?, ns2 = ?, server_ip = ? WHERE id = ?', [mb_substr($r->input('ns1'), 0, 190), mb_substr($r->input('ns2'), 0, 190), filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '', $id]);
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
        $defaults = $p + ['monthly' => \ResellerBill\Core\Money::plain($p['price_monthly_kobo'] === null ? null : (int) $p['price_monthly_kobo']), 'yearly' => \ResellerBill\Core\Money::plain($p['price_yearly_kobo'] === null ? null : (int) $p['price_yearly_kobo'])];
        // How many services buy this package, and how many of them are on today's standard price.
        $affected = ['monthly' => ['all' => 0, 'standard' => 0], 'yearly' => ['all' => 0, 'standard' => 0]];
        foreach ($this->app->db()->all("SELECT cycle, price_kobo FROM services WHERE package_id = ? AND status IN ('active', 'suspended')", [$p['id']]) as $s) {
            if (!isset($affected[$s['cycle']])) {
                continue;
            }
            $affected[$s['cycle']]['all']++;
            if ((int) $s['price_kobo'] === (int) $p['price_' . $s['cycle'] . '_kobo']) {
                $affected[$s['cycle']]['standard']++;
            }
        }
        return $this->page($r, 'admin/package_edit', ['p' => $p, 'v' => $old + $defaults, 'errors' => $errors, 'affected' => $affected], 'catalog', 'Edit ' . $p['name'], $status);
    }

    public function update(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $db = $this->app->db();
        $p = $db->one('SELECT * FROM packages WHERE id = ?', [$id]);
        if ($p === null) {
            return Response::html('Page not found', 404);
        }
        $res = PackageDetails::validate($r->post);
        $prices = PackageDetails::validatePrices($r->post);
        $errors = $res['errors'] + $prices['errors'];
        if ($errors) {
            return $this->edit($r, $params, $r->post, $errors, 422);
        }
        $v = $res['values'];
        $priced = ($prices['monthly'] ?? 0) > 0 || ($prices['yearly'] ?? 0) > 0;
        $orderable = $priced && !empty($r->post['orderable']) ? 1 : 0;
        $moved = 0;
        $db->transaction(function ($db) use ($id, $p, $v, $prices, $orderable, $r, &$moved): void {
            $db->run(
                'UPDATE packages SET name = ?, features = ?, price_monthly_kobo = ?, price_yearly_kobo = ?, orderable = ? WHERE id = ?',
                [$v['name'], $v['features'] === '' ? null : $v['features'], $prices['monthly'], $prices['yearly'], $orderable, $id]
            );
            $this->saveServers($db, $id, $r);
            if (($r->post['apply'] ?? '') === 'standard') {
                // Only services that pay the old standard price move. A customer on a special price keeps it.
                foreach (['monthly' => $prices['monthly'], 'yearly' => $prices['yearly']] as $cycle => $new) {
                    $oldPrice = $p['price_' . $cycle . '_kobo'];
                    if ($new === null || $new < 1 || $oldPrice === null || (int) $oldPrice === $new) {
                        continue;
                    }
                    $moved += $db->run(
                        "UPDATE services SET price_kobo = ? WHERE package_id = ? AND cycle = ? AND price_kobo = ? AND status IN ('active', 'suspended')",
                        [$new, $id, $cycle, (int) $oldPrice]
                    )->rowCount();
                }
            }
        });
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'package.update', (string) $id, $r->ip(), [
            'monthly_kobo' => $prices['monthly'], 'yearly_kobo' => $prices['yearly'], 'services_repriced' => $moved,
        ]);
        Flash::set('ok', 'Package saved.' . ($moved > 0 ? " $moved existing service" . ($moved === 1 ? ' now pays' : 's now pay') . ' the new price from their next renewal invoice.' : ''));
        return Response::redirect($r->url('admin/packages'));
    }
}
