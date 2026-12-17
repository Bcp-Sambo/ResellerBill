<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

use ResellerBill\Core\Csrf;
use ResellerBill\Core\Db;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Core\Session;
use ResellerBill\Core\View;
use ResellerBill\Services\Installer;
use ResellerBill\Whm\CurlHttp;
use ResellerBill\Whm\WhmClient;

$root = dirname(__DIR__, 2);
require $root . '/app/bootstrap.php';
ini_set('display_errors', '0');

$request = Request::fromGlobals();
$view = new View($root . '/views');
$page = fn(string $tpl, array $data = [], int $status = 200) =>
    Response::html($view->render("install/$tpl", $data + ['base' => $request->basePath], 'install/layout'), $status)->send();

if (Installer::isInstalled($root)) {
    $page('locked', ['step' => 'locked'], 403);
    exit;
}

Session::start('rb_install', $request->isHttps());
$csrf = new Csrf($_SESSION);
$_SESSION['install'] ??= [];
$state = &$_SESSION['install'];

$steps = ['requirements', 'database', 'admin', 'app', 'whm', 'cron', 'finish'];
$step = $request->input('step', 'requirements');
if (!in_array($step, $steps, true)) {
    $step = 'requirements';
}
$next = fn(string $s) => Response::redirect('?step=' . $steps[array_search($s, $steps, true) + 1])->send();
$error = '';

if ($request->isPost()) {
    if (!$csrf->verify($request->input('_csrf'))) {
        $page('locked', ['step' => $step, 'message' => 'Your session expired. Reload the page and try again.'], 400);
        exit;
    }
    // Live "Test connection" used by the animated buttons. Same checks as the real step, but nothing is saved.
    if ($request->input('ajax') === '1' && in_array($step, ['database', 'whm'], true)) {
        $reply = static function (bool $ok, string $message): void {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(['ok' => $ok, 'message' => $message]);
            exit;
        };
        if ($step === 'database') {
            $host = $request->input('host', 'localhost');
            $name = $request->input('name');
            $user = $request->input('user');
            if ($name === '' || $user === '') {
                $reply(false, 'Enter the database name and user.');
            }
            try {
                Db::connect($host, $name, $user, (string) ($request->post['pass'] ?? ''));
            } catch (PDOException $e) {
                $reply(false, 'Could not connect: ' . $e->getMessage());
            }
            $reply(true, 'Connected to the database.');
        }
        $host = Installer::cleanHost($request->input('host'));
        $user = $request->input('user');
        $token = (string) ($request->post['token'] ?? '');
        if ($host === '' || $user === '' || $token === '') {
            $reply(false, 'Enter the WHM host, username and API token.');
        }
        try {
            $count = count((new WhmClient($host, $user, $token, new CurlHttp(15)))->listAccounts());
        } catch (Throwable $e) {
            $reply(false, Installer::explainWhmError($e->getMessage()));
        }
        $reply(true, "Connected to WHM. Found $count account" . ($count === 1 ? '' : 's') . '.');
    }
    try {
        switch ($step) {
            case 'requirements':
                if (!Installer::requirementsMet($root)) {
                    throw new RuntimeException('Fix the items marked in red first.');
                }
                $next($step);
                exit;
            case 'database':
                $d = ['host' => $request->input('host', 'localhost'), 'name' => $request->input('name'), 'user' => $request->input('user'), 'pass' => (string) ($request->post['pass'] ?? '')];
                $state['db'] = $d;
                if ($d['name'] === '' || $d['user'] === '') {
                    throw new RuntimeException('Enter the database name and user.');
                }
                try {
                    Db::connect($d['host'], $d['name'], $d['user'], $d['pass']);
                } catch (PDOException $e) {
                    throw new RuntimeException('Could not connect: ' . $e->getMessage());
                }
                $next($step);
                exit;
            case 'admin':
                $a = ['name' => $request->input('name'), 'email' => strtolower($request->input('email'))];
                $state['admin'] = $a + ['password' => ''];
                $pw = (string) ($request->post['password'] ?? '');
                if ($a['name'] === '' || !filter_var($a['email'], FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Enter your name and a valid email address.');
                }
                if (strlen($pw) < 10) {
                    throw new RuntimeException('The password must be at least 10 characters.');
                }
                if ($pw !== (string) ($request->post['password2'] ?? '')) {
                    throw new RuntimeException('The two passwords do not match.');
                }
                $state['admin']['password'] = $pw;
                $next($step);
                exit;
            case 'app':
                $url = rtrim($request->input('url'), '/');
                $tz = $request->input('timezone', 'Africa/Lagos');
                $state['app'] = ['url' => $url, 'company' => $request->input('company'), 'timezone' => $tz];
                if (!preg_match('#^https?://#i', $url)) {
                    throw new RuntimeException('The address must start with https:// (or http://).');
                }
                if ($state['app']['company'] === '') {
                    throw new RuntimeException('Enter your company name.');
                }
                if (!in_array($tz, timezone_identifiers_list(), true)) {
                    throw new RuntimeException('Unknown timezone.');
                }
                $next($step);
                exit;
            case 'whm':
                if ($request->input('action') === 'skip') {
                    unset($state['whm']);
                    $next($step);
                    exit;
                }
                $w = ['host' => Installer::cleanHost($request->input('host')), 'user' => $request->input('user'), 'token' => (string) ($request->post['token'] ?? '')];
                $state['whm_form'] = ['host' => $w['host'], 'user' => $w['user']];
                if ($w['host'] === '' || $w['user'] === '' || $w['token'] === '') {
                    throw new RuntimeException('Enter the WHM host, username and API token.');
                }
                try {
                    (new WhmClient($w['host'], $w['user'], $w['token'], new CurlHttp(15)))->listAccounts();
                } catch (Throwable $e) {
                    throw new RuntimeException(Installer::explainWhmError($e->getMessage()));
                }
                $state['whm'] = $w;
                $next($step);
                exit;
            case 'cron':
                $next($step);
                exit;
            case 'finish':
                $data = $state + ['cron_secret' => $state['cron_secret'] ?? ''];
                foreach (['db', 'admin', 'app'] as $need) {
                    if (empty($data[$need])) {
                        throw new RuntimeException('A previous step is incomplete. Start again from step 1.');
                    }
                }
                Installer::install($data, $root);
                $exposed = Installer::exposedFiles($state['app']['url'], new CurlHttp(8));
                $loginUrl = $state['app']['url'] . '/admin/login';
                $warnedWhm = empty($state['whm']);
                $_SESSION['install'] = [];
                $page('done', ['step' => 'done', 'exposed' => $exposed, 'loginUrl' => $loginUrl, 'noWhm' => $warnedWhm]);
                exit;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

if ($step === 'cron' && empty($state['cron_secret'])) {
    $state['cron_secret'] = bin2hex(random_bytes(16));
}
$detectedUrl = ($request->isHttps() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $request->basePath;

$page($step, [
    'step' => $step,
    'steps' => $steps,
    'error' => $error,
    'csrf' => $csrf,
    'state' => $state,
    'rows' => $step === 'requirements' ? Installer::requirements($root) : [],
    'ok' => $step === 'requirements' ? Installer::requirementsMet($root) : true,
    'detectedUrl' => $detectedUrl,
    'timezones' => timezone_identifiers_list(),
    'root' => $root,
]);
