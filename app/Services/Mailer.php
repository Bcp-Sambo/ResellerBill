<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Models\Settings;

/** All outgoing mail goes through here and is logged. A failure returns false; it never throws. */
final class Mailer
{
    private string $lastError = '';

    public function __construct(private Db $db, private Settings $settings, private string $root, private string $appUrl = '') {}

    /** Wraps an email body in the branded frame: logo or company name on top, company details below. */
    public function frame(string $html): string
    {
        $company = (string) $this->settings->get('company_name', 'ResellerBill');
        $address = trim((string) $this->settings->get('company_address', ''));
        $contact = implode(' · ', array_filter([(string) $this->settings->get('company_phone', ''), (string) $this->settings->get('company_website', '')]));
        $logo = (string) $this->settings->get('logo_file', '');
        $base = rtrim($this->appUrl, '/');
        $e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $head = ($logo !== '' && $base !== '' && preg_match('/^logo-[a-f0-9]+\.(png|jpg|webp)$/', $logo))
            ? '<img src="' . $e($base . '/uploads/' . $logo) . '" alt="' . $e($company) . '" height="40" style="height:40px;width:auto;max-width:220px;display:block;border:0">'
            : '<div style="font-size:20px;font-weight:bold;color:#0F172A">' . $e($company) . '</div>';
        return '<div style="background:#EEF0FF;padding:24px 12px;font-family:Arial,sans-serif">'
            . '<div style="max-width:600px;margin:0 auto;background:#fff;border:1px solid #E3E6F5;border-radius:16px;padding:28px">'
            . '<div style="padding-bottom:16px;margin-bottom:18px;border-bottom:1px solid #E3E6F5">' . $head . '</div>'
            . $html . '</div>'
            . '<div style="max-width:600px;margin:12px auto 0;text-align:center;color:#5B6478;font-size:12px;line-height:1.5">' . $e($company) . ($address !== '' ? '<br>' . nl2br($e($address)) : '') . ($contact !== '' ? '<br>' . $e($contact) : '') . '</div></div>';
    }

    public function lastError(): string
    {
        return $this->lastError;
    }

    /** Attachments need SMTP; the plain PHP mail() fallback sends text only. */
    public function canAttach(): bool
    {
        return (string) $this->settings->get('smtp_host', '') !== '';
    }

    /** @param array<int, array{name:string, data:string, type:string}> $attachments */
    public function send(string $to, string $subject, string $html, string $text, string $template = '', array $attachments = []): bool
    {
        $this->lastError = '';
        try {
            $this->deliver($to, $subject, $this->frame($html), $text, $attachments);
            $this->record($to, $subject, $template, 'sent', null);
            return true;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            $this->record($to, $subject, $template, 'failed', $this->lastError);
            return false;
        }
    }

    /** @param array<int, array{name:string, data:string, type:string}> $attachments */
    private function deliver(string $to, string $subject, string $html, string $text, array $attachments = []): void
    {
        $fromEmail = $this->settings->get('mail_from_email') ?: ($this->settings->get('support_email') ?: 'noreply@localhost');
        $fromName = $this->settings->get('mail_from_name') ?: ($this->settings->get('company_name') ?: 'ResellerBill');
        $host = (string) $this->settings->get('smtp_host', '');

        if ($host === '') {
            // Fallback: PHP mail(). Plain text only.
            $headers = "From: $fromName <$fromEmail>\r\nContent-Type: text/plain; charset=UTF-8";
            if (!@mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text, $headers)) {
                throw new \RuntimeException('PHP mail() could not send the message. Set up SMTP in Settings for reliable delivery.');
            }
            return;
        }

        $dir = $this->root . '/vendor-lite/PHPMailer';
        require_once $dir . '/Exception.php';
        require_once $dir . '/PHPMailer.php';
        require_once $dir . '/SMTP.php';

        $m = new \PHPMailer\PHPMailer\PHPMailer(true);
        $m->isSMTP();
        $m->Host = $host;
        $m->Port = (int) ($this->settings->get('smtp_port') ?: 465);
        $secure = $this->settings->get('smtp_secure', 'ssl');
        $m->SMTPSecure = $secure === 'tls' ? 'tls' : ($secure === 'none' ? '' : 'ssl');
        $m->SMTPAutoTLS = $secure !== 'none';
        $user = (string) $this->settings->get('smtp_user', '');
        $m->SMTPAuth = $user !== '';
        $m->Username = $user;
        $m->Password = (string) $this->settings->get('smtp_password', '');
        $m->Timeout = 15;
        $m->CharSet = 'UTF-8';
        $m->setFrom($fromEmail, $fromName);
        $m->addAddress($to);
        $m->Subject = $subject;
        $m->isHTML(true);
        $m->Body = $html;
        $m->AltBody = $text;
        foreach ($attachments as $a) {
            $m->addStringAttachment($a['data'], $a['name'], 'base64', $a['type']);
        }
        $m->send();
    }

    private function record(string $to, string $subject, string $template, string $status, ?string $error): void
    {
        try {
            $this->db->run(
                'INSERT INTO email_log (to_email, subject, template, status, error) VALUES (?, ?, ?, ?, ?)',
                [$to, mb_substr($subject, 0, 255), $template, $status, $error]
            );
        } catch (\Throwable) {
            // logging must never break the caller
        }
    }
}
