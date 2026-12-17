<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

use ResellerBill\Gateways\CurlGatewayHttp;
use ResellerBill\Gateways\Gateway;
use ResellerBill\Gateways\Paystack;
use ResellerBill\Models\Settings;
use ResellerBill\Services\Audit;
use ResellerBill\Services\InvoiceMailer;
use ResellerBill\Services\Invoicing;
use ResellerBill\Services\Mailer;
use ResellerBill\Services\OrderMailer;
use ResellerBill\Services\Orders;
use ResellerBill\Services\PaymentProcessor;
use ResellerBill\Services\Provisioner;
use ResellerBill\Services\RenewalInvoices;
use ResellerBill\Services\Scheduler;
use ResellerBill\Whm\CurlHttp;
use ResellerBill\Whm\WhmClient;

/** Holds the shared objects for one request. Built lazily so a page that needs no database never connects. */
final class App
{
    private ?Db $db = null;
    private ?Crypto $crypto = null;
    private ?Settings $settings = null;
    private ?View $view = null;

    public function __construct(public readonly string $root, public readonly Config $config) {}

    public function db(): Db
    {
        return $this->db ??= Db::connect(
            (string) $this->config->get('db_host'),
            (string) $this->config->get('db_name'),
            (string) $this->config->get('db_user'),
            (string) $this->config->get('db_pass'),
        );
    }

    public function crypto(): Crypto
    {
        return $this->crypto ??= new Crypto((string) $this->config->get('secret_key'));
    }

    public function settings(): Settings
    {
        return $this->settings ??= new Settings($this->db(), $this->crypto());
    }

    public function view(): View
    {
        return $this->view ??= new View($this->root . '/views');
    }

    public function audit(): Audit
    {
        return new Audit($this->db());
    }

    public function mailer(): Mailer
    {
        return new Mailer($this->db(), $this->settings(), $this->root);
    }

    /** WHM client from saved settings, or null if WHM is not set up yet. */
    public function whm(): ?WhmClient
    {
        $s = $this->settings();
        $host = (string) $s->get('whm_host', '');
        $user = (string) $s->get('whm_user', '');
        $token = (string) $s->get('whm_token', '');
        return ($host === '' || $user === '' || $token === '') ? null : new WhmClient($host, $user, $token, new CurlHttp(30));
    }

    public function invoicing(): Invoicing
    {
        return new Invoicing($this->db());
    }

    public function invoiceMailer(): InvoiceMailer
    {
        return new InvoiceMailer($this->db(), $this->settings(), $this->mailer(), $this->view(), (string) $this->config->get('app_url', ''));
    }

    /** A payment provider, or null while its key is not saved in Settings. */
    public function gateway(string $name): ?Gateway
    {
        if ($name === 'paystack') {
            $key = (string) $this->settings()->get('paystack_secret_key', '');
            return $key === '' ? null : new Paystack($key, new CurlGatewayHttp(20));
        }
        return null;
    }

    private function timezone(): string
    {
        return (string) $this->settings()->get('timezone', 'Africa/Lagos');
    }

    public function orderMailer(): OrderMailer
    {
        return new OrderMailer($this->db(), $this->settings(), $this->mailer(), $this->view(), (string) $this->config->get('app_url', ''));
    }

    public function provisioner(): Provisioner
    {
        $om = $this->orderMailer();
        return new Provisioner($this->db(), fn() => $this->whm(), $this->timezone(), fn(int $id) => $om->sendWelcome($id), fn(int $id) => $om->alertAdminSetupFailed($id));
    }

    public function orders(): Orders
    {
        return new Orders($this->db(), $this->invoicing(), $this->timezone());
    }

    public function payments(): PaymentProcessor
    {
        $mailer = $this->invoiceMailer();
        return new PaymentProcessor($this->db(), $this->invoicing(), $this->provisioner(), fn(string $n) => $this->gateway($n), $this->audit(), fn(int $id) => $mailer->sendReceipt($id));
    }

    /** The scheduler with every job registered. Later milestones add their jobs here. */
    public function scheduler(): Scheduler
    {
        $mailer = $this->invoiceMailer();
        $renewals = new RenewalInvoices($this->db(), $this->invoicing(), fn(int $id) => $mailer->sendInvoice($id));
        $tz = fn(): string => (string) $this->settings()->get('timezone', 'Africa/Lagos');
        return new Scheduler($this->db(), $this->settings(), $this->root . '/storage/logs', [
            'renewal_invoices' => fn() => $renewals->run(\ResellerBill\Core\Format::today($tz())),
            'provision_retries' => fn() => 'orders retried: ' . $this->provisioner()->runDue(),
        ]);
    }
}