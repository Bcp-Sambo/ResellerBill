<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Format;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\ClientDetails;
use ResellerBill\Services\Invoicing;

final class ClientsController extends BaseController
{
    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $q = mb_substr($r->input('q'), 0, 100);
        $like = '%' . addcslashes($q, '\\%_') . '%';
        $rows = $this->app->db()->all(
            "SELECT c.*,
                (SELECT COUNT(*) FROM services s WHERE s.client_id = c.id AND s.status IN ('active', 'suspended')) AS services,
                (SELECT COALESCE(SUM(i.total_kobo), 0) FROM invoices i WHERE i.client_id = c.id AND i.status IN ('sent', 'overdue')) AS unpaid_kobo,
                (SELECT COUNT(*) FROM domains d WHERE d.client_id = c.id AND d.managed_by = 'reseller') AS my_domains
             FROM clients c" . ($q === '' ? '' : ' WHERE c.name LIKE ? OR c.email LIKE ? OR c.company LIKE ?') . ' ORDER BY c.name LIMIT 300',
            $q === '' ? [] : [$like, $like, $like]
        );
        return $this->page($r, 'admin/clients', ['rows' => $rows, 'q' => $q], 'clients', 'Clients');
    }

    public function create(Request $r, array $old = [], array $errors = [], int $status = 200): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        return $this->page($r, 'admin/client_edit', ['c' => null, 'v' => $old + ['country' => 'Nigeria'], 'errors' => $errors], 'clients', 'Add a client', $status);
    }

    public function store(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $res = ClientDetails::validateEdit($r->post);
        $errors = $res['errors'];
        if (!isset($errors['email']) && $db->value('SELECT COUNT(*) FROM clients WHERE email = ?', [$res['values']['email']]) > 0) {
            $errors['email'] = 'A client with this email address already exists.';
        }
        if ($errors) {
            return $this->create($r, $res['values'], $errors, 422);
        }
        $v = $res['values'];
        $id = $db->insert(
            'INSERT INTO clients (name, email, company, phone, address, city, state, country) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$v['name'], $v['email'], $v['company'], $v['phone'], $v['address'], $v['city'], $v['state'], $v['country']]
        );
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'client.create', (string) $id, $r->ip());
        Flash::set('ok', 'Client added. Add their hosting service next, or create an invoice for them.');
        return Response::redirect($r->url('admin/clients/' . $id));
    }

    public function edit(Request $r, array $params, array $old = [], array $errors = [], int $status = 200): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $c = $this->app->db()->one('SELECT * FROM clients WHERE id = ?', [(int) ($params['id'] ?? 0)]);
        if ($c === null) {
            return Response::html('Page not found', 404);
        }
        return $this->page($r, 'admin/client_edit', ['c' => $c, 'v' => $old + $c, 'errors' => $errors], 'clients', 'Edit ' . $c['name'], $status);
    }

    public function update(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $id = (int) ($params['id'] ?? 0);
        $c = $db->one('SELECT id FROM clients WHERE id = ?', [$id]);
        if ($c === null) {
            return Response::html('Page not found', 404);
        }
        $res = ClientDetails::validateEdit($r->post);
        $errors = $res['errors'];
        if (!isset($errors['email']) && $db->value('SELECT COUNT(*) FROM clients WHERE email = ? AND id <> ?', [$res['values']['email'], $id]) > 0) {
            $errors['email'] = 'Another client already uses this email address.';
        }
        if ($errors) {
            return $this->edit($r, $params, $res['values'], $errors, 422);
        }
        $v = $res['values'];
        $oldEmail = (string) $db->value('SELECT email FROM clients WHERE id = ?', [$id]);
        $db->run(
            'UPDATE clients SET name = ?, email = ?, company = ?, phone = ?, address = ?, city = ?, state = ?, country = ? WHERE id = ?',
            [$v['name'], $v['email'], $v['company'], $v['phone'], $v['address'], $v['city'], $v['state'], $v['country'], $id]
        );
        if ($oldEmail !== $v['email']) {
            // A new address is unproven: the old password and confirmation no longer count.
            $db->run('UPDATE clients SET password_hash = NULL, email_verified_at = NULL WHERE id = ?', [$id]);
        }
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'client.update', (string) $id, $r->ip()); // no values in the log
        Flash::set('ok', 'Client details saved.');
        return Response::redirect($r->url('admin/clients/' . $id));
    }

    public function show(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $c = $db->one('SELECT * FROM clients WHERE id = ?', [(int) ($params['id'] ?? 0)]);
        if ($c === null) {
            return Response::html('Page not found', 404);
        }
        $today = Format::today((string) $this->app->settings()->get('timezone', 'Africa/Lagos'));
        $invoices = $db->all('SELECT i.*, s.domain FROM invoices i LEFT JOIN services s ON s.id = i.service_id WHERE i.client_id = ? ORDER BY i.id DESC LIMIT 50', [$c['id']]);
        foreach ($invoices as &$i) {
            $i['d'] = Invoicing::describe($i, $today);
        }
        unset($i);
        return $this->page($r, 'admin/client', [
            'c' => $c,
            'services' => $db->all('SELECT s.*, p.name AS package_name FROM services s JOIN packages p ON p.id = s.package_id WHERE s.client_id = ? ORDER BY s.domain', [$c['id']]),
            'invoices' => $invoices,
            'orders' => $db->all('SELECT o.*, p.name AS package_name FROM orders o JOIN packages p ON p.id = o.package_id WHERE o.client_id = ? ORDER BY o.id DESC LIMIT 20', [$c['id']]),
        ], 'clients', $c['name']);
    }
}
