<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\View;
use ResellerBill\Models\Settings;

/** Emails the customer when a service is suspended or restored. Never throws. */
final class ServiceMailer
{
    public function __construct(private Db $db, private Settings $settings, private Mailer $mailer, private View $view, private string $appUrl) {}

    public function notify(string $event, int $serviceId, ?int $invoiceId): bool
    {
        try {
            $s = $this->db->one('SELECT s.domain, c.email, c.name FROM services s JOIN clients c ON c.id = s.client_id WHERE s.id = ?', [$serviceId]);
            if ($s === null) {
                return false;
            }
            $base = rtrim($this->appUrl, '/');
            $inv = $invoiceId ? $this->db->one('SELECT number, total_kobo FROM invoices WHERE id = ?', [$invoiceId]) : null;
            $data = [
                's' => $s,
                'inv' => $inv,
                'company' => (string) $this->settings->get('company_name', 'ResellerBill'),
                'link' => $base . ($invoiceId ? '/portal/invoices/' . $invoiceId : '/login'),
            ];
            $subject = $event === 'suspended' ? "Your hosting for {$s['domain']} has been suspended" : "Your hosting for {$s['domain']} is active again";
            $tpl = $event === 'suspended' ? 'suspended' : 'restored';
            return $this->mailer->send((string) $s['email'], $subject, $this->view->render("emails/$tpl", $data), $this->view->render("emails/{$tpl}_text", $data), $tpl);
        } catch (\Throwable) {
            return false;
        }
    }
}
