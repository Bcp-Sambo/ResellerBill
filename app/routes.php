<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

use ResellerBill\Controllers\Admin\AuthController;
use ResellerBill\Controllers\Admin\ClientsController;
use ResellerBill\Controllers\Portal\TermsController;
use ResellerBill\Controllers\Admin\EmailsController;
use ResellerBill\Controllers\Admin\DashboardController;
use ResellerBill\Controllers\Portal\AccountController as PortalAccount;
use ResellerBill\Controllers\Portal\PayLinkController;
use ResellerBill\Controllers\Admin\ImportController;
use ResellerBill\Controllers\Admin\PackagesController;
use ResellerBill\Controllers\Admin\InvoicesController;
use ResellerBill\Controllers\Admin\OrdersController;
use ResellerBill\Controllers\WebhookController;
use ResellerBill\Controllers\Portal\OrderController;
use ResellerBill\Controllers\Portal\PayController;
use ResellerBill\Controllers\Admin\SchedulerController;
use ResellerBill\Controllers\Admin\ServicesController;
use ResellerBill\Controllers\Admin\SettingsController;
use ResellerBill\Controllers\Portal\AuthController as PortalAuth;
use ResellerBill\Controllers\Portal\DashboardController as PortalDashboard;
use ResellerBill\Controllers\Portal\InvoicesController as PortalInvoices;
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
    $router->get('/admin/packages', fn($r) => (new PackagesController($app))->index($r));
    $router->get('/admin/packages/{id}/edit', fn($r, $p) => (new PackagesController($app))->edit($r, $p));
    $router->post('/admin/packages/{id}', fn($r, $p) => (new PackagesController($app))->update($r, $p));
    $router->get('/admin/import', fn($r) => (new ImportController($app))->show($r));
    $router->post('/admin/import/packages', fn($r) => (new ImportController($app))->savePackages($r));
    $router->post('/admin/import/accounts', fn($r) => (new ImportController($app))->importAccounts($r));

    $router->get('/admin/invoices', fn($r) => (new InvoicesController($app))->index($r));
    $router->post('/admin/invoices', fn($r) => (new InvoicesController($app))->create($r));
    $router->get('/admin/invoices/{id}', fn($r, $p) => (new InvoicesController($app))->show($r, $p));
    $router->post('/admin/invoices/{id}/paid', fn($r, $p) => (new InvoicesController($app))->markPaid($r, $p));
    $router->post('/admin/invoices/{id}/remind', fn($r, $p) => (new InvoicesController($app))->remind($r, $p));
    $router->post('/admin/invoices/{id}/send', fn($r, $p) => (new InvoicesController($app))->send($r, $p));
    $router->post('/admin/orders/{id}/retry', fn($r, $p) => (new OrdersController($app))->retry($r, $p));
    $router->post('/admin/settings/test-paystack', fn($r) => (new SettingsController($app))->testPaystack($r));
    $router->get('/terms', fn($r) => (new TermsController($app))->show($r));
    $router->get('/admin/emails', fn($r) => (new EmailsController($app))->index($r));
    $router->get('/admin/emails/{key}', fn($r, $p) => (new EmailsController($app))->show($r, $p));
    $router->get('/admin/clients', fn($r) => (new ClientsController($app))->index($r));
    $router->get('/admin/clients/{id}', fn($r, $p) => (new ClientsController($app))->show($r, $p));
    $router->get('/admin/clients/{id}/edit', fn($r, $p) => (new ClientsController($app))->edit($r, $p));
    $router->post('/admin/clients/{id}', fn($r, $p) => (new ClientsController($app))->update($r, $p));
    $router->get('/admin/services', fn($r) => (new ServicesController($app))->index($r));
    $router->get('/admin/services/{id}', fn($r, $p) => (new ServicesController($app))->show($r, $p));
    $router->post('/admin/services/{id}/auto-suspend', fn($r, $p) => (new ServicesController($app))->setAutoSuspend($r, $p));
    $router->post('/admin/services/{id}/suspend', fn($r, $p) => (new ServicesController($app))->suspend($r, $p));
    $router->post('/admin/services/{id}/unsuspend', fn($r, $p) => (new ServicesController($app))->unsuspend($r, $p));
    $router->post('/admin/drift/run', fn($r) => (new ServicesController($app))->driftNow($r));
    $router->post('/admin/scheduler/run', fn($r) => (new SchedulerController($app))->runNow($r));
    // Customer portal
    $router->get('/login', fn($r) => (new PortalAuth($app))->showLogin($r));
    $router->post('/login', fn($r) => (new PortalAuth($app))->requestLink($r));
    $router->post('/login/password', fn($r) => (new PortalAuth($app))->password($r));
    $router->get('/register', fn($r) => (new PortalAuth($app))->showRegister($r));
    $router->post('/register', fn($r) => (new PortalAuth($app))->register($r));
    $router->get('/login/verify', fn($r) => (new PortalAuth($app))->showVerify($r));
    $router->post('/login/verify', fn($r) => (new PortalAuth($app))->verify($r));
    $router->post('/logout', fn($r) => (new PortalAuth($app))->logout($r));
    $router->get('/portal/account', fn($r) => (new PortalAccount($app))->show($r));
    $router->post('/portal/account', fn($r) => (new PortalAccount($app))->saveDetails($r));
    $router->post('/portal/account/password', fn($r) => (new PortalAccount($app))->savePassword($r));
    $router->get('/portal', fn($r) => (new PortalDashboard($app))->index($r));
    $router->get('/order', fn($r) => (new OrderController($app))->index($r));
    $router->post('/order', fn($r) => (new OrderController($app))->create($r));
    $router->get('/order/status/{id}', fn($r, $p) => (new OrderController($app))->status($r, $p));
    $router->get('/order/status/{id}/json', fn($r, $p) => (new OrderController($app))->statusJson($r, $p));
    $router->post('/order/status/{id}/pay', fn($r, $p) => (new OrderController($app))->pay($r, $p));
    $router->get('/pay/{id}/{sig}', fn($r, $p) => (new PayLinkController($app))->show($r, $p));
    $router->post('/pay/{id}/{sig}', fn($r, $p) => (new PayLinkController($app))->start($r, $p));
    $router->post('/portal/invoices/pay-all', fn($r) => (new PayController($app))->payAll($r));
    $router->get('/pay/return', fn($r) => (new PayController($app))->returned($r));
    $router->post('/portal/invoices/{id}/pay', fn($r, $p) => (new PayController($app))->payInvoice($r, $p));
    $router->post('/webhooks/{gateway}', fn($r, $p) => (new WebhookController($app))->receive($r, $p));
    $router->get('/portal/invoices', fn($r) => (new PortalInvoices($app))->index($r));
    $router->get('/portal/invoices/{id}', fn($r, $p) => (new PortalInvoices($app))->show($r, $p));
    $router->post('/portal/services/{id}/cpanel', fn($r, $p) => (new PortalDashboard($app))->openCpanel($r, $p));
};
