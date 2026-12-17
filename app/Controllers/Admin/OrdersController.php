<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;

final class OrdersController extends BaseController
{
    /** "Retry setup" on a paid order whose account could not be created. */
    public function retry(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $db = $this->app->db();
        if ($db->one('SELECT id FROM orders WHERE id = ?', [$id]) === null) {
            return Response::html('Page not found', 404);
        }
        $result = $this->app->provisioner()->run($id);
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'order.retry_setup', (string) $id, $r->ip(), ['result' => $result]);
        if ($result === 'complete') {
            Flash::set('ok', 'Setup finished. The customer was emailed their welcome message.');
        } elseif ($result === 'failed') {
            Flash::set('bad', 'Setup failed again: ' . (string) $db->value('SELECT last_error FROM orders WHERE id = ?', [$id]));
        } else {
            Flash::set('warn', 'Nothing to retry. This order may already be set up or is still waiting for payment.');
        }
        return Response::redirect($r->url('admin'));
    }
}
