<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Domains;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;
use ResellerBill\Models\Settings;
use ResellerBill\Services\Mailer;

/** The domain_expiring and domain_expired emails, to the customer and (combined) to the admin. */
final class DomainMailer
{
    public function __construct(private Db $db, private Settings $settings, private Mailer $mailer, private string $appUrl) {}

    public function toClient(array $d, int $daysLeft): void
    {
        $company = (string) $this->settings->get('company_name', 'ResellerBill');
        $date = Format::date((string) $d['expires_at']);
        $domain = (string) $d['domain'];
        $expired = $daysLeft <= 0;
        $subject = $expired
            ? ($daysLeft === 0 ? "$domain expires today" : "$domain has expired")
            : "$domain expires in $daysLeft day" . ($daysLeft === 1 ? '' : 's');
        $term = \ResellerBill\Services\Invoicing::termText(...array_values(DomainBilling::coverage((string) $d['expires_at'])));
        $what = $d['managed_by'] === 'client'
            ? 'You manage this domain yourself, so please renew it with your domain provider before it expires.'
            : 'We manage this domain for you. Please pay its renewal invoice when you receive it, or contact us if you have questions.';
        $text = "Hello {$d['client_name']},\n\nYour domain $domain " . ($expired ? "expires on or expired on $date." : "expires on $date.") . "\n\nDomain renewal: $domain - $term\n\n$what\n\n$company";
        $this->mailer->send((string) $d['client_email'], $subject, $this->html($text), $text, $expired ? 'domain_expired' : 'domain_expiring');
    }

    public function toAdmin(array $domains, int $step): void
    {
        $to = (string) $this->db->value('SELECT email FROM admins ORDER BY id LIMIT 1');
        if ($to === '') {
            return;
        }
        $n = count($domains);
        $subject = $step === 0 ? "$n domain" . ($n === 1 ? '' : 's') . ' expiring today' : "$n domain" . ($n === 1 ? '' : 's') . " expiring within $step days";
        $lines = array_map(
            fn(array $d) => sprintf('%s - expires %s - %s - %s - renewal covers %s', $d['domain'], Format::date((string) $d['expires_at']), $d['client_name'] ?? 'not linked', $d['managed_by'] === 'client' ? 'client renews' : 'you renew',
                \ResellerBill\Services\Invoicing::termText(...array_values(DomainBilling::coverage((string) $d['expires_at'])))),
            $domains
        );
        $text = "$subject:\n\n" . implode("\n", $lines) . "\n\nOpen your domains: " . rtrim($this->appUrl, '/') . '/admin/domains';
        $this->mailer->send($to, $subject, $this->html($text), $text, $step === 0 ? 'domain_expired' : 'domain_expiring');
    }

    private function html(string $text): string
    {
        return '<p style="line-height:1.6">' . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</p>';
    }
}
