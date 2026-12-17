<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

use ResellerBill\Controllers\Admin\AuthController;
use ResellerBill\Controllers\Admin\DashboardController;
use ResellerBill\Controllers\Admin\ImportController;
use ResellerBill\Controllers\Admin\SettingsController;
use ResellerBill\Core\App;
use ResellerBill\Core\Router;

/** Registers every route. Each milestone adds its own block. */
return static function (Router $router, App $app): void {
    // Admin
    $router->get('/admin/login', fn($r) => (new AuthController($app))->showLogin($r));
    $router->post('/admin/login', fn($r) => (new AuthController($app))->login($r));
    $router->post('/admin/logout', fn($r) => (new AuthController($app))->logout($r));
    $router->get('/admin', fn($r) => (new DashboardController($app))->index($r));
    $router->get('/admin/settings', fn($r) => (new SettingsController($app))->show($r));
    $router->post('/admin/settings', fn($r) => (new SettingsController($app))->save($r));
    $router->post('/admin/settings/test-email', fn($r) => (new SettingsController($app))->testEmail($r));
    $router->post('/admin/settings/test-whm', fn($r) => (new SettingsController($app))->testWhm($r));
    $router->get('/admin/import', fn($r) => (new ImportController($app))->show($r));
    $router->post('/admin/import/packages', fn($r) => (new ImportController($app))->savePackages($r));
    $router->post('/admin/import/accounts', fn($r) => (new ImportController($app))->importAccounts($r));
};
