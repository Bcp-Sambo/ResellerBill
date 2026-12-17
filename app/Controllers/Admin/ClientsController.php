<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Format;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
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
                (SELECT COALESCE(SUM(i.total_kobo), 0) FROM invoices i WHERE i.client_id = c.id AND i.status IN ('sent', 'overdue')) AS unpaid_kobo
             FROM clients c" . ($q === '' ? '' : ' WHERE c.name LIKE ? OR c.email LIKE ? OR c.company LIKE ?') . ' ORDER BY c.name LIMIT 300',
            $q === '' ? [] : [$like, $like, $like]
        );
        return $this->page($r, 'admin/clients', ['rows' => $rows, 'q' => $q], 'clients', 'Clients');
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
