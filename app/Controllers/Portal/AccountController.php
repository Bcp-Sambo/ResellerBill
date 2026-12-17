<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\Flash;
use ResellerBill\Core\RateLimiter;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\ClientDetails;
use ResellerBill\Services\CustomerAuth;

/** The customer's own details and password. The email address is changed only by the provider, because it is the login identity. */
final class AccountController extends BaseController
{
    public function show(Request $r, array $old = [], array $errors = [], string $pwError = '', int $status = 200): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $c = $this->app->db()->one('SELECT * FROM clients WHERE id = ?', [(int) $this->client()['id']]);
        $fresh = $this->fresh();
        return $this->page($r, 'portal/account', [
            'c' => $c, 'v' => $old + $c, 'errors' => $errors, 'pwError' => $pwError,
            'hasPassword' => $c['password_hash'] !== null, 'fresh' => $fresh, 'verified' => $c['email_verified_at'] !== null,
        ], 'account', 'Account', $status);
    }

    public function saveDetails(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) $this->client()['id'];
        $cur = $this->app->db()->one('SELECT email FROM clients WHERE id = ?', [$id]);
        $res = ClientDetails::validateEdit($r->post + ['email' => $cur['email']]);
        $errors = $res['errors'];
        unset($errors['email']);
        if ($errors) {
            return $this->show($r, $res['values'], $errors, '', 422);
        }
        $v = $res['values'];
        $this->app->db()->run(
            'UPDATE clients SET name = ?, company = ?, phone = ?, address = ?, city = ?, state = ?, country = ? WHERE id = ?',
            [$v['name'], $v['company'], $v['phone'], $v['address'], $v['city'], $v['state'], $v['country'], $id]
        );
        $this->app->audit()->log('client', $id, 'client.details_update', null, $r->ip());
        Flash::set('ok', 'Your details are saved.');
        return Response::redirect($r->url('portal/account'));
    }

    public function savePassword(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $auth = new CustomerAuth($this->app->db(), new RateLimiter($this->app->db()), $this->app->audit());
        $err = $auth->setPassword(
            (int) $this->client()['id'],
            (string) ($r->post['new_password'] ?? ''),
            (string) ($r->post['confirm_password'] ?? ''),
            (string) ($r->post['current_password'] ?? ''),
            $this->fresh(),
            $r->ip()
        );
        if ($err !== '') {
            return $this->show($r, [], [], $err, 422);
        }
        Flash::set('ok', 'Your password is saved. Next time you can log in with it.');
        return Response::redirect($r->url('portal/account'));
    }

    /** True when this session began with an email link in the last half hour. */
    private function fresh(): bool
    {
        $t = $_SESSION['link_login_at'] ?? 0;
        return is_int($t) && time() - $t < CustomerAuth::FRESH_SECONDS;
    }
}
