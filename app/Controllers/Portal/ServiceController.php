<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Portal;

use ResellerBill\Core\Flash;
use ResellerBill\Core\RateLimiter;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Domains\Domains;
use ResellerBill\Services\ClientServices;
use ResellerBill\Services\CpanelPassword;

/** One hosting service: nameservers, domain facts and the cPanel password. */
final class ServiceController extends BaseController
{
    /** How recently the customer must have proved who they are to change a password. */
    private const FRESH = 900;
    private const CODE_TTL = 600;
    private const CODE_TRIES = 5;

    public function show(Request $r, array $params, string $error = '', int $status = 200): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $clientId = (int) $this->client()['id'];
        $s = $db->one(
            'SELECT s.*, p.name AS package_name, p.ns1, p.ns2, p.server_ip AS package_ip FROM services s JOIN packages p ON p.id = s.package_id WHERE s.id = ? AND s.client_id = ?',
            [(int) ($params['id'] ?? 0), $clientId]
        );
        if ($s === null) {
            return Response::html('Page not found', 404);
        }
        $settings = $this->app->settings();
        $domain = $db->one('SELECT * FROM domains WHERE service_id = ? AND client_id = ? ORDER BY id LIMIT 1', [$s['id'], $clientId]);
        return $this->page($r, 'portal/service', [
            's' => $s,
            'domain' => $domain,
            'price' => $domain === null ? null : Domains::priceFor($domain, Domains::priceList($db)),
            'ns1' => $s['ns1'] ?: (string) $settings->get('ns1', ''),
            'ns2' => $s['ns2'] ?: (string) $settings->get('ns2', ''),
            'ip' => $s['package_ip'] ?: (string) $settings->get('server_ip', ''),
            'fresh' => $this->fresh(),
            'codeSent' => isset($_SESSION['cpw_code']) && $_SESSION['cpw_code']['expires'] > time(),
            'error' => $error,
            'scripts' => ['service.js'],
        ], 'dashboard', (string) $s['domain'], $status);
    }

    public function password(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        if (!$this->fresh()) {
            return $this->show($r, $params, 'Confirm it is you first: we will email you a code.', 422);
        }
        $db = $this->app->db();
        $client = $this->client();
        $notify = function (array $service) use ($client): void {
            $text = "Hello {$client['name']},\n\nThe cPanel password for {$service['domain']} was just changed. If this was not you, contact us straight away.";
            $this->app->mailer()->send($client['email'], 'Your cPanel password was changed', '<p style="line-height:1.6">' . nl2br(e($text)) . '</p>', $text, 'cpanel_password_changed');
        };
        $change = new CpanelPassword($db, new RateLimiter($db), $this->app->audit(), $this->app->whm(), $notify);
        $error = $change->change((int) $client['id'], $id, (string) ($r->post['new_password'] ?? ''), (string) ($r->post['confirm_password'] ?? ''), $r->ip());
        if ($error !== '') {
            return $this->show($r, $params, $error, 422);
        }
        Flash::set('ok', 'Your cPanel password is changed.');
        return Response::redirect($r->url('portal/services/' . $id));
    }

    public function sendCode(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $client = $this->client();
        $back = Response::redirect($r->url('portal/services/' . (int) ($params['id'] ?? 0)));
        $limiter = new RateLimiter($this->app->db());
        $scope = 'cpw:code:' . $client['id'];
        if ($limiter->tooMany($scope, 5, 3600)) {
            Flash::set('warn', 'Too many codes requested. Please wait an hour.');
            return $back;
        }
        $limiter->hit($scope);
        $code = (string) random_int(100000, 999999);
        $_SESSION['cpw_code'] = ['hash' => hash('sha256', $code), 'expires' => time() + self::CODE_TTL, 'tries' => 0, 'client' => (int) $client['id']];
        $text = "Your code is $code. It works once, for 10 minutes. If you did not ask for it, you can ignore this email.";
        $ok = $this->app->mailer()->send($client['email'], 'Your confirmation code', '<p style="line-height:1.6">' . e($text) . '</p>', $text, 'confirm_code');
        Flash::set($ok ? 'ok' : 'bad', $ok ? 'We emailed you a 6-digit code.' : 'We could not send the code. Please contact support.');
        return $back;
    }

    public function verifyCode(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $back = Response::redirect($r->url('portal/services/' . (int) ($params['id'] ?? 0)));
        $c = $_SESSION['cpw_code'] ?? null;
        if (!is_array($c) || $c['expires'] < time() || $c['client'] !== (int) $this->client()['id'] || $c['tries'] >= self::CODE_TRIES) {
            unset($_SESSION['cpw_code']);
            Flash::set('bad', 'That code has expired. Ask for a new one.');
            return $back;
        }
        if (!hash_equals($c['hash'], hash('sha256', preg_replace('/\D/', '', $r->input('code'))))) {
            $_SESSION['cpw_code']['tries']++;
            Flash::set('bad', 'That code is not right.');
            return $back;
        }
        unset($_SESSION['cpw_code']);
        $_SESSION['auth_at'] = time();
        return $back;
    }

    private function fresh(): bool
    {
        $t = $_SESSION['auth_at'] ?? 0;
        return is_int($t) && time() - $t < self::FRESH;
    }
}
