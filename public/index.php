<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

use ResellerBill\Core\ErrorHandler;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Core\Router;
use ResellerBill\Services\Installer;

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
ErrorHandler::register($root . '/storage/logs');

$request = Request::fromGlobals();
if (!Installer::isInstalled($root)) {
    Response::redirect($request->url('install/'))->send();
    exit;
}

$router = new Router();
$router->get('/', fn() => Response::html('<!doctype html><meta charset="utf-8"><title>ResellerBill</title><p style="font-family:sans-serif;margin:2rem">ResellerBill is installed. Admin login arrives in the next milestone.</p>'));
$router->dispatch($request)->send();
