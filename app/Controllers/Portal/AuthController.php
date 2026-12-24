<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\RateLimiter;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Core\Session;
use ResellerBill\Services\CustomerAuth;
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
        $_SESSION['auth_at'] = time();
        $_SESSION['link_login_at'] = time(); // lets them set a new password without the old one for a while
        $this->customerAuth()->markVerified($clientId); // opening the link proves they own this email address
        $this->app->audit()->log('client', $clientId, 'client.login', 'link', $r->ip());
        return $this->afterLogin($r);
    }

    /** Email + password. Only works after the email address was confirmed with a login link. */
    public function password(Request $r): Response
    {
        if (!$this->csrf()->verify($r->input('_csrf'))) {
            return $this->blank($r, 'portal/login', ['sent' => false, 'email' => '', 'error' => 'Your session expired. Please try again.'], 400);
        }
        $email = $r->input('email');
        $pw = (string) ($r->post['password'] ?? '');
        if ($pw === '') {
            return $this->blank($r, 'portal/login', ['sent' => false, 'email' => $email, 'error' => 'Enter your password, or choose "Email me a login link".'], 422);
        }
        $res = $this->customerAuth()->attempt($email, $pw, $r->ip());
        if (!$res['ok']) {
            return $this->blank($r, 'portal/login', ['sent' => false, 'email' => $email, 'error' => (string) $res['error']], 422);
        }
        Session::regenerate();
        $_SESSION['client_id'] = $res['client_id'];
        $_SESSION['auth_at'] = time();
        unset($_SESSION['link_login_at']);
        return $this->afterLogin($r);
    }

    public function showRegister(Request $r, bool $sent = false): Response
    {
        if ($this->client() !== null) {
            return Response::redirect($r->url('portal'));
        }
        return $this->blank($r, 'portal/register', ['sent' => $sent, 'name' => '', 'email' => '', 'error' => ''], 200);
    }

    /** Creates the account if the email is new, then emails the login link. The answer is the same for an email that already exists. */
    public function register(Request $r): Response
    {
        $name = $r->input('name');
        $email = $r->input('email');
        if (!$this->csrf()->verify($r->input('_csrf'))) {
            return $this->blank($r, 'portal/register', ['sent' => false, 'name' => $name, 'email' => $email, 'error' => 'Your session expired. Please try again.'], 400);
        }
        if (trim($name) === '' || !filter_var(strtolower(trim($email)), FILTER_VALIDATE_EMAIL)) {
            return $this->blank($r, 'portal/register', ['sent' => false, 'name' => $name, 'email' => $email, 'error' => 'Enter your name and a valid email address.'], 422);
        }
        // Same limits as login links, so nobody can use this to fill the database or flood an inbox.
        $limiter = new RateLimiter($this->app->db());
        $scope = 'register:ip:' . $r->ip();
        if (!$limiter->tooMany($scope, 10, 3600)) {
            $limiter->hit($scope);
            $this->customerAuth()->register($name, $email);
            $this->magicLink()->request($email, $r->ip(), (string) $this->app->config->get('app_url'));
        }
        return $this->blank($r, 'portal/register', ['sent' => true, 'name' => '', 'email' => '', 'error' => ''], 200);
    }

    public function logout(Request $r): Response
    {
        if ($this->csrf()->verify($r->input('_csrf'))) {
            unset($_SESSION['client_id']);
            Session::regenerate();
        }
        return Response::redirect($r->url('login'));
    }

    private function customerAuth(): CustomerAuth
    {
        return new CustomerAuth($this->app->db(), new RateLimiter($this->app->db()), $this->app->audit());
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
