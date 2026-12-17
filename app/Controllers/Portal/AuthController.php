<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\RateLimiter;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Core\Session;
use ResellerBill\Services\MagicLink;

final class AuthController extends BaseController
{
    public function showLogin(Request $r, bool $sent = false, int $status = 200): Response
    {
        if ($this->client() !== null) {
            return Response::redirect($r->url('portal'));
        }
        return $this->blank($r, 'portal/login', ['sent' => $sent, 'email' => $sent ? '' : $r->input('email'), 'error' => ''], $status);
    }

    public function requestLink(Request $r): Response
    {
        if (!$this->csrf()->verify($r->input('_csrf'))) {
            return $this->blank($r, 'portal/login', ['sent' => false, 'email' => '', 'error' => 'Your session expired. Please try again.'], 400);
        }
        $this->magicLink()->request($r->input('email'), $r->ip(), (string) $this->app->config->get('app_url'));
        return $this->showLogin($r, true); // same answer whether or not the email has an account
    }

    /** Shows a "Log in" button. Does not use the token up: email scanners open links before people do. */
    public function showVerify(Request $r): Response
    {
        $token = $r->input('token');
        $valid = preg_match('/^[a-f0-9]{64}$/', $token) === 1 && $this->magicLink()->isValid($token);
        return $this->blank($r, 'portal/verify', ['token' => $token, 'valid' => $valid], $valid ? 200 : 410);
    }

    public function verify(Request $r): Response
    {
        if (!$this->csrf()->verify($r->input('_csrf'))) {
            return $this->blank($r, 'portal/verify', ['token' => '', 'valid' => false], 400);
        }
        $clientId = $this->magicLink()->consume($r->input('token'));
        if ($clientId === null) {
            return $this->blank($r, 'portal/verify', ['token' => '', 'valid' => false], 410);
        }
        Session::regenerate();
        $_SESSION['client_id'] = $clientId;
        $this->app->audit()->log('client', $clientId, 'client.login', null, $r->ip());
        return Response::redirect($r->url('portal'));
    }

    public function logout(Request $r): Response
    {
        if ($this->csrf()->verify($r->input('_csrf'))) {
            unset($_SESSION['client_id']);
            Session::regenerate();
        }
        return Response::redirect($r->url('login'));
    }

    private function magicLink(): MagicLink
    {
        $db = $this->app->db();
        $view = $this->app->view();
        $mailer = $this->app->mailer();
        $company = (string) $this->app->settings()->get('company_name', 'ResellerBill');
        $send = function (string $email, string $name, string $link) use ($view, $mailer, $company): void {
            $data = ['name' => $name, 'link' => $link, 'company' => $company];
            $mailer->send($email, "Your login link for $company", $view->render('emails/login_link', $data), $view->render('emails/login_link_text', $data), 'login_link');
        };
        return new MagicLink($db, new RateLimiter($db), $send);
    }

    private function blank(Request $r, string $template, array $data, int $status): Response
    {
        $html = $this->app->view()->render($template, $data + [
            'base' => $r->basePath,
            'csrf' => $this->csrf(),
            'title' => 'Login',
        ], 'layouts/blank');
        return Response::html($html, $status);
    }
}
