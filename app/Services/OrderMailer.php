<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\View;
use ResellerBill\Models\Settings;

/** Welcome email for the customer, and "setup failed" alert for the admin. Never throws. */
final class OrderMailer
{
    public function __construct(private Db $db, private Settings $settings, private Mailer $mailer, private View $view, private string $appUrl) {}

    public function sendWelcome(int $orderId): bool
    {
        try {
            $o = $this->db->one(
                'SELECT o.domain, c.email, c.name, s.cpanel_user FROM orders o JOIN clients c ON c.id = o.client_id JOIN services s ON s.id = o.service_id WHERE o.id = ?',
                [$orderId]
            );
            if ($o === null) {
                return false;
            }
            $company = (string) $this->settings->get('company_name', 'ResellerBill');
            $data = ['o' => $o, 'company' => $company, 'link' => rtrim($this->appUrl, '/') . '/login'];
            return $this->mailer->send((string) $o['email'], "Your hosting for {$o['domain']} is ready", $this->view->render('emails/welcome', $data), $this->view->render('emails/welcome_text', $data), 'welcome');
        } catch (\Throwable) {
            return false;
        }
    }

    public function alertAdminSetupFailed(int $orderId): bool
    {
        try {
            $o = $this->db->one('SELECT o.id, o.domain, o.last_error, o.provision_attempts, c.email FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.id = ?', [$orderId]);
            $to = (string) $this->settings->get('support_email', '');
            if ($o === null || $to === '') {
                return false;
            }
            $link = rtrim($this->appUrl, '/') . '/admin';
            $text = "Setting up hosting for {$o['domain']} (customer {$o['email']}) failed on attempt {$o['provision_attempts']}.\n\nReason: {$o['last_error']}\n\nThe customer has paid. Open the dashboard and press Retry setup: $link\n";
            $html = '<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES)) . '</p>';
            return $this->mailer->send($to, "Setup failed for {$o['domain']}", $html, $text, 'setup_failed');
        } catch (\Throwable) {
            return false;
        }
    }
}
