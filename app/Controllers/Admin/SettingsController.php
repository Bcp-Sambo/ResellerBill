<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\Installer;
use ResellerBill\Services\SettingsValidator;
use ResellerBill\Whm\CurlHttp;
use ResellerBill\Whm\WhmClient;

final class SettingsController extends BaseController
{
    public function show(Request $r, array $old = [], array $errors = [], int $status = 200): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $s = $this->app->settings();
        $values = [];
        foreach (array_keys(SettingsValidator::TEXT) as $k) {
            $values[$k] = $s->get($k, '') ?? '';
        }
        foreach (['grace_days' => '3', 'reminder_days' => '7,3,1', 'smtp_port' => '465', 'smtp_secure' => 'ssl', 'domain_client_emails' => '1'] as $k => $default) {
            $values[$k] = $s->get($k, $default) ?? $default;
        }
        $values = $old + $values; // what the admin just typed wins over what is saved

        $secret = (string) $s->get('cron_secret', '');
        $appUrl = rtrim((string) $this->app->config->get('app_url', ''), '/');
        return $this->page($r, 'admin/settings', [
            'v' => $values,
            'whoisBlocked' => $this->app->settings()->get('whois_blocked') === '1',
            'errors' => $errors,
            'saved' => ['whm_token' => $s->isSet('whm_token'), 'smtp_password' => $s->isSet('smtp_password'), 'paystack_secret_key' => $s->isSet('paystack_secret_key')],
            'paystackMode' => str_starts_with((string) $s->get('paystack_secret_key', ''), 'sk_live_') ? 'live' : ($s->isSet('paystack_secret_key') ? 'test' : ''),
            'webhookBase' => $appUrl,
            'timezones' => timezone_identifiers_list(),
            'cronUrl' => '*/5 * * * * curl -fsS "' . $appUrl . '/cron.php?key=' . $secret . '" >/dev/null',
            'cronCli' => '*/5 * * * * php ' . $this->app->root . '/public/cron.php >/dev/null 2>&1',
            'lastCron' => \ResellerBill\Services\Scheduler::status($s)['text'],
        ], 'settings', 'Settings', $status);
    }

    public function save(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $res = SettingsValidator::validate($r->post);
        if ($res['errors']) {
            return $this->show($r, $res['values'], $res['errors'], 422);
        }
        $s = $this->app->settings();
        $branding = new \ResellerBill\Services\Branding($s, $this->app->root);
        foreach (['logo' => 'logo', 'logo_dark' => 'logo_dark', 'favicon' => 'favicon'] as $field => $slot) {
            $what = $slot === 'favicon' ? 'favicon' : 'logo';
            $upload = $_FILES[$field] ?? null;
            if (is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                    $err = "The $what must be smaller than 500 KB.";
                } elseif ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $upload['tmp_name'])) {
                    $err = "The $what could not be uploaded. Please try again.";
                } else {
                    $err = $branding->saveFromPath((string) $upload['tmp_name'], (int) $upload['size'], $slot);
                }
                if ($err !== '') {
                    return $this->show($r, $res['values'], [$field => $err], 422);
                }
            } elseif (!empty($r->post['remove_' . $field])) {
                $branding->remove($slot);
            }
        }
        $changed = [];
        foreach ($res['values'] as $key => $val) {
            $s->set($key, $val);
            $changed[] = $key;
        }
        $admin = $this->admin();
        $this->app->audit()->log('admin', (int) $admin['id'], 'settings.update', null, $r->ip(), ['keys' => $changed]); // keys only, never values
        Flash::set('ok', 'Settings saved.');
        return Response::redirect($r->url('admin/settings'));
    }

    public function testEmail(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $admin = $this->admin();
        $company = (string) $this->app->settings()->get('company_name', 'ResellerBill');
        $mailer = $this->app->mailer();
        $ok = $mailer->send(
            $admin['email'],
            "Test email from $company",
            '<p>This is a test email from ResellerBill. Your email settings work.</p>',
            'This is a test email from ResellerBill. Your email settings work.',
            'test'
        );
        return $this->testResult($r, $ok, $ok ? "Test email sent to {$admin['email']}." : 'Could not send: ' . $mailer->lastError());
    }

    public function testWhm(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $s = $this->app->settings();
        $host = (string) $s->get('whm_host', '');
        $user = (string) $s->get('whm_user', '');
        $token = (string) $s->get('whm_token', '');
        if ($host === '' || $user === '' || $token === '') {
            return $this->testResult($r, false, 'Save the WHM host, username and token first.');
        }
        try {
            $n = count((new WhmClient($host, $user, $token, new CurlHttp(15)))->listAccounts());
            return $this->testResult($r, true, "Connected to WHM. Found $n account" . ($n === 1 ? '' : 's') . '.');
        } catch (\Throwable $e) {
            return $this->testResult($r, false, Installer::explainWhmError($e->getMessage()));
        }
    }

    public function testCron(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $res = \ResellerBill\Services\Scheduler::cronCheck($this->app->settings());
        return $this->testResult($r, $res['ok'], $res['message']);
    }

    public function testPaystack(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $gw = $this->app->gateway('paystack');
        if ($gw === null) {
            return $this->testResult($r, false, 'Save your Paystack secret key first.');
        }
        try {
            $gw->ping();
            return $this->testResult($r, true, 'Connected to Paystack (' . ($gw->isTestKey() ? 'test' : 'LIVE') . ' mode).');
        } catch (\Throwable $e) {
            return $this->testResult($r, false, $e->getMessage());
        }
    }

    /** Animated buttons ask for JSON; without JavaScript the page reloads with a message as before. */
    private function testResult(Request $r, bool $ok, string $message): Response
    {
        if ($r->input('ajax') === '1') {
            return Response::json(['ok' => $ok, 'message' => $message]);
        }
        Flash::set($ok ? 'ok' : 'bad', $message);
        return Response::redirect($r->url('admin/settings'));
    }
}
