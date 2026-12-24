<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Whm\Http;

/** Cleans and validates the Settings form. Pure function: no database, easy to test. */
final class SettingsValidator
{
    /** Plain (non-secret) text settings: key => max length. */
    public const TEXT = [
        'company_name' => 120, 'company_address' => 300, 'company_phone' => 40, 'company_website' => 190, 'company_tax_id' => 60, 'vat_rate' => 6, 'vat_mode' => 10, 'late_fee_percent' => 6, 'invoice_terms' => 4000, 'invoice_footer' => 300, 'support_email' => 190, 'timezone' => 60, 'bank_details' => 1000,
        'whm_host' => 190, 'whm_user' => 100,
        'smtp_host' => 190, 'smtp_user' => 190, 'mail_from_email' => 190, 'mail_from_name' => 120,
        'ns1' => 190, 'ns2' => 190, 'server_ip' => 45, 'domain_client_emails' => 1,
    ];
    public const SECRET = ['whm_token', 'smtp_password', 'paystack_secret_key'];

    /**
     * @param array<string,mixed> $in raw POST
     * @return array{values:array<string,string>, errors:array<string,string>}
     */
    public static function validate(array $in): array
    {
        $v = [];
        $err = [];
        foreach (self::TEXT as $key => $max) {
            $val = isset($in[$key]) && is_string($in[$key]) ? trim($in[$key]) : '';
            $v[$key] = mb_substr($val, 0, $max);
        }
        foreach (self::SECRET as $key) {
            $val = isset($in[$key]) && is_string($in[$key]) ? $in[$key] : '';
            if ($val !== '') {
                $v[$key] = $val; // blank means "keep what is saved"
            }
        }

        if ($v['company_name'] === '') {
            $err['company_name'] = 'Enter your company name.';
        }
        foreach (['support_email', 'mail_from_email'] as $k) {
            if ($v[$k] !== '' && !filter_var($v[$k], FILTER_VALIDATE_EMAIL)) {
                $err[$k] = 'Enter a valid email address.';
            }
        }
        if ($v['support_email'] === '') {
            $err['support_email'] = 'Enter a support email address.';
        }
        if ($v['late_fee_percent'] !== '' && (!preg_match('/^\d{1,2}(\.\d{1,2})?$/', $v['late_fee_percent']))) {
            $err['late_fee_percent'] = 'Enter a percentage such as 5, or leave it empty for no late fee.';
        }
        if ($v['vat_rate'] !== '' && (!preg_match('/^\d{1,2}(\.\d{1,2})?$|^100$/', $v['vat_rate']) || (float) $v['vat_rate'] > 100)) {
            $err['vat_rate'] = 'Enter a percentage such as 7.5, or leave it empty.';
        }
        $v['vat_mode'] = $v['vat_mode'] === 'added' ? 'added' : 'included';
        if (!in_array($v['timezone'], \timezone_identifiers_list(), true)) {
            $err['timezone'] = 'Choose a timezone from the list.';
        }

        $grace = $in['grace_days'] ?? '';
        if (!is_string($grace) || !ctype_digit(trim($grace)) || (int) $grace > 60) {
            $err['grace_days'] = 'Enter a whole number from 0 to 60.';
        } else {
            $v['grace_days'] = (string) (int) $grace;
        }

        $rem = isset($in['reminder_days']) && is_string($in['reminder_days']) ? preg_replace('/\s+/', '', $in['reminder_days']) : '';
        $days = $rem === '' ? [] : explode(',', $rem);
        $okDays = $days !== [];
        foreach ($days as $d) {
            if (!ctype_digit($d) || (int) $d < 1 || (int) $d > 60) {
                $okDays = false;
            }
        }
        if (!$okDays) {
            $err['reminder_days'] = 'Enter day numbers separated by commas, for example 7,3,1.';
        } else {
            $nums = array_unique(array_map('intval', $days));
            rsort($nums);
            $v['reminder_days'] = implode(',', $nums);
        }

        $port = isset($in['smtp_port']) && is_string($in['smtp_port']) ? trim($in['smtp_port']) : '';
        if ($port !== '' && (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535)) {
            $err['smtp_port'] = 'Enter a port number such as 465 or 587.';
        }
        $v['smtp_port'] = $port;
        $sec = isset($in['smtp_secure']) && is_string($in['smtp_secure']) ? $in['smtp_secure'] : 'ssl';
        $v['smtp_secure'] = in_array($sec, ['ssl', 'tls', 'none'], true) ? $sec : 'ssl';

        if (isset($v['paystack_secret_key']) && !preg_match('/^sk_(test|live)_[A-Za-z0-9]{8,}$/', $v['paystack_secret_key'])) {
            $err['paystack_secret_key'] = 'A Paystack secret key starts with sk_test_ or sk_live_. Copy it from Paystack > Settings > API Keys.';
        }

        $v['whm_host'] = Installer::cleanHost($v['whm_host']);
        $v['domain_client_emails'] = $v['domain_client_emails'] === '1' ? '1' : '0';
        if ($v['server_ip'] !== '' && !filter_var($v['server_ip'], FILTER_VALIDATE_IP)) {
            $err['server_ip'] = 'Enter an IP address such as 102.89.14.27, or leave it empty.';
        }
        return ['values' => $v, 'errors' => $err];
    }
}
