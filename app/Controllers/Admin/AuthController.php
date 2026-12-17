<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\RateLimiter;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Core\Session;
use ResellerBill\Services\AdminAuth;

final class AuthController extends BaseController
{
    public function showLogin(Request $r, string $error = '', int $status = 200): Response
    {
        if ($this->admin() !== null) {
            return Response::redirect($r->url('admin'));
        }
        $html = $this->app->view()->render('admin/login', [
            'base' => $r->basePath,
            'csrf' => $this->csrf(),
            'error' => $error,
            'email' => $r->input('email'),
        ], 'layouts/blank');
        return Response::html($html, $status);
    }

    public function login(Request $r): Response
    {
        if (!$this->csrf()->verify($r->input('_csrf'))) {
            return $this->showLogin($r, 'Your session expired. Please try again.', 400);
        }
        $db = $this->app->db();
        $auth = new AdminAuth($db, new RateLimiter($db), $this->app->audit());
        $res = $auth->attempt($r->input('email'), (string) ($r->post['password'] ?? ''), $r->ip());
        if (!$res['ok']) {
            return $this->showLogin($r, (string) $res['error'], str_starts_with((string) $res['error'], 'Too many') ? 429 : 401);
        }
        Session::regenerate();
        $_SESSION['admin_id'] = (int) $res['admin']['id'];
        return Response::redirect($r->url('admin'));
    }

    public function logout(Request $r): Response
    {
        if ($this->csrf()->verify($r->input('_csrf'))) {
            unset($_SESSION['admin_id']);
            Session::regenerate();
        }
        return Response::redirect($r->url('admin/login'));
    }
}
