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

    public function __construct(private Db $db, private Settings $settings, private string $root) {}

    public function lastError(): string
    {
        return $this->lastError;
    }

    public function send(string $to, string $subject, string $html, string $text, string $template = ''): bool
    {
        $this->lastError = '';
        try {
            $this->deliver($to, $subject, $html, $text);
            $this->record($to, $subject, $template, 'sent', null);
            return true;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            $this->record($to, $subject, $template, 'failed', $this->lastError);
            return false;
        }
    }

    private function deliver(string $to, string $subject, string $html, string $text): void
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
