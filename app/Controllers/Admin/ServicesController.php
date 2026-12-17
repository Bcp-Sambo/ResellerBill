<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Format;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\Invoicing;

final class ServicesController extends BaseController
{
    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $filter = in_array($r->input('filter'), ['active', 'suspended'], true) ? $r->input('filter') : 'all';
        $rows = $this->app->db()->all(
            'SELECT s.*, c.name AS client_name, p.name AS package_name FROM services s JOIN clients c ON c.id = s.client_id JOIN packages p ON p.id = s.package_id'
            . ($filter === 'all' ? '' : ' WHERE s.status = ?') . ' ORDER BY s.domain LIMIT 500',
            $filter === 'all' ? [] : [$filter]
        );
        return $this->page($r, 'admin/services', ['rows' => $rows, 'filter' => $filter], 'services', 'Services');
    }

    public function show(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $s = $db->one('SELECT s.*, c.name AS client_name, c.email AS client_email, p.name AS package_name FROM services s JOIN clients c ON c.id = s.client_id JOIN packages p ON p.id = s.package_id WHERE s.id = ?', [(int) ($params['id'] ?? 0)]);
        if ($s === null) {
            return Response::html('Page not found', 404);
        }
        $today = Format::today((string) $this->app->settings()->get('timezone', 'Africa/Lagos'));
        $invoices = $db->all('SELECT * FROM invoices WHERE service_id = ? ORDER BY id DESC LIMIT 20', [$s['id']]);
        foreach ($invoices as &$i) {
            $i['d'] = Invoicing::describe($i, $today);
        }
        unset($i);
        return $this->page($r, 'admin/service', [
            's' => $s, 'invoices' => $invoices,
            'addons' => $db->all('SELECT * FROM service_addons WHERE service_id = ? ORDER BY id', [$s['id']]),
            'catalog' => $db->all("SELECT * FROM addons WHERE billing = 'recurring' AND id NOT IN (SELECT addon_id FROM service_addons WHERE service_id = ?) ORDER BY sort, id", [$s['id']]),
            'scripts' => ['service-addons.js'],
        ], 'services', $s['domain']);
    }

    /** A different price for this one customer (a discount, or a price rise). Applies to renewal invoices not yet created. */
    public function setPrice(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $kobo = \ResellerBill\Core\Money::parseNaira($r->input('price'));
        if ($kobo === null || $kobo < 1 || $this->app->db()->one('SELECT id FROM services WHERE id = ?', [$id]) === null) {
            Flash::set('bad', 'Enter the price in naira, for example 25,000.');
            return Response::redirect($r->url('admin/services/' . $id));
        }
        $old = (int) $this->app->db()->value('SELECT price_kobo FROM services WHERE id = ?', [$id]);
        $this->app->db()->run('UPDATE services SET price_kobo = ? WHERE id = ?', [$kobo, $id]);
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.price', (string) $id, $r->ip(), ['from_kobo' => $old, 'to_kobo' => $kobo]);
        Flash::set('ok', 'Price saved. It applies from the next renewal invoice; invoices already created keep their amount.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function addAddon(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $id = (int) ($params['id'] ?? 0);
        $s = $db->one('SELECT id, cycle FROM services WHERE id = ?', [$id]);
        $a = ctype_digit($r->input('addon_id')) ? $db->one("SELECT * FROM addons WHERE id = ? AND billing = 'recurring'", [(int) $r->input('addon_id')]) : null;
        if ($s === null || $a === null) {
            Flash::set('bad', 'Choose a recurring add-on service.');
            return Response::redirect($r->url('admin/services/' . $id));
        }
        $typed = trim($r->input('price'));
        $price = $typed === '' ? \ResellerBill\Services\Addons::priceFor($a, (string) $s['cycle']) : \ResellerBill\Core\Money::parseNaira($typed);
        if ($price === null || $price < 1) {
            Flash::set('bad', $typed === '' ? 'This add-on has no ' . $s['cycle'] . ' price. Type the price to charge.' : 'Enter the price in naira, for example 5,000.');
            return Response::redirect($r->url('admin/services/' . $id));
        }
        $n = $db->run('INSERT IGNORE INTO service_addons (service_id, addon_id, name, price_kobo) VALUES (?, ?, ?, ?)', [$id, $a['id'], $a['name'], $price])->rowCount();
        if ($n > 0) {
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.addon_add', (string) $id, $r->ip(), ['addon_id' => (int) $a['id'], 'price_kobo' => $price]);
        }
        Flash::set('ok', $n > 0 ? 'Added. It appears on the next renewal invoice.' : 'This service already has that add-on.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function removeAddon(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $n = $this->app->db()->run('DELETE FROM service_addons WHERE id = ? AND service_id = ?', [(int) ($params['aid'] ?? 0), $id])->rowCount();
        if ($n > 0) {
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.addon_remove', (string) $id, $r->ip());
        }
        Flash::set('ok', $n > 0 ? 'Removed. It stops from the next renewal invoice.' : 'Nothing to remove.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function setAutoSuspend(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $on = $r->input('auto_suspend') === '1' ? 1 : 0;
        if ($this->app->db()->run('UPDATE services SET auto_suspend = ? WHERE id = ?', [$on, $id])->rowCount() > 0) {
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.auto_suspend', (string) $id, $r->ip(), ['value' => $on]);
        }
        Flash::set('ok', $on ? 'This service will be suspended automatically if an invoice stays unpaid.' : 'This service will never be suspended automatically.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function suspend(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $res = $this->app->lifecycle()->suspend($id, 'Suspended by admin', 'manual', null, (int) $this->admin()['id']);
        $this->flashResult($res, 'suspended', 'The account was suspended.', 'This service is already suspended.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function unsuspend(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $res = $this->app->lifecycle()->unsuspend($id, (int) $this->admin()['id']);
        $this->flashResult($res, 'restored', 'The account is active again.', 'This service is not suspended.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    /** "Check now" for the out-of-sync report. */
    public function driftNow(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $res = $this->app->drift()->run();
        Flash::set(str_starts_with($res, 'failed') || str_starts_with($res, 'skipped') ? 'warn' : 'ok', 'Check finished: ' . $res . '.');
        return Response::redirect($r->url('admin'));
    }

    private function flashResult(string $res, string $okValue, string $okText, string $alreadyText): void
    {
        if ($res === $okValue) {
            Flash::set('ok', $okText);
        } elseif ($res === 'already') {
            Flash::set('warn', $alreadyText);
        } elseif (str_starts_with($res, 'failed')) {
            Flash::set('bad', 'WHM could not do it. ' . ucfirst(substr($res, 8)) . '.');
        } else {
            Flash::set('warn', 'Nothing was changed.');
        }
    }
}
