<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

use ResellerBill\Models\Settings;
use ResellerBill\Services\Audit;
use ResellerBill\Services\Mailer;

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
}
