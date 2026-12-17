<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

use ResellerBill\Core\App;
use ResellerBill\Core\Config;
use ResellerBill\Core\ErrorHandler;
use ResellerBill\Core\Migrator;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Core\Router;
use ResellerBill\Core\Session;
use ResellerBill\Services\Installer;
use ResellerBill\Services\LazyCron;

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
ErrorHandler::register($root . '/storage/logs');

$request = Request::fromGlobals();
if (!Installer::isInstalled($root)) {
    Response::redirect($request->url('install/'))->send();
    exit;
}

$app = new App($root, Config::load($root . '/config.php'));

// After uploading a new version, apply any new database migrations automatically (they are all idempotent).
$migrator = new Migrator($app->db(), $root . '/migrations');
if ($migrator->hasPending()) {
    $migrator->run();
}

// Admin and customer areas use different session cookies.
if ($request->path === '/admin' || str_starts_with($request->path, '/admin/')) {
    Session::start('rb_admin', $request->isHttps());
} elseif (!str_starts_with($request->path, '/webhooks/')) {
    Session::start('rb_portal', $request->isHttps());
}

$router = new Router();
(require $root . '/app/routes.php')($router, $app);
$router->dispatch($request)->send();

// Fallback cron: runs after the page has been sent, so visitors never wait for it.
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}
LazyCron::maybeRun($app);
