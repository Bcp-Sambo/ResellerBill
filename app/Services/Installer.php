<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Crypto;
use ResellerBill\Core\Db;
use ResellerBill\Core\Migrator;
use ResellerBill\Models\Admins;
use ResellerBill\Models\Settings;
use ResellerBill\Whm\Http;

/** Logic behind the /install wizard. The wizard itself (public/install) only collects input. */
final class Installer
{
    private const EXTENSIONS = ['pdo_mysql', 'curl', 'openssl', 'mbstring', 'json'];

    public static function isInstalled(string $root): bool
    {
        return is_file($root . '/config.php') || is_file($root . '/storage/installed.lock');
    }

    /** @return array<int, array{label:string, ok:bool, hint:string}> */
    public static function requirements(string $root): array
    {
        $rows = [[
            'label' => 'PHP 8.1 or newer (this server runs ' . PHP_VERSION . ')',
            'ok' => version_compare(PHP_VERSION, '8.1.0', '>='),
            'hint' => 'In cPanel open "Select PHP Version" and choose 8.1 or higher.',
        ]];
        foreach (self::EXTENSIONS as $ext) {
            $rows[] = [
                'label' => "PHP extension: $ext",
                'ok' => extension_loaded($ext),
                'hint' => "In cPanel open \"Select PHP Version\" > Extensions and tick \"$ext\".",
            ];
        }
        $rows[] = [
            'label' => 'Folder is writable (to create config.php)',
            'ok' => is_writable($root),
            'hint' => 'Set the ResellerBill folder permissions to 755 and make sure it belongs to your cPanel user.',
        ];
        $rows[] = [
            'label' => 'storage/ folder is writable (logs, locks)',
            'ok' => is_dir($root . '/storage') && is_writable($root . '/storage'),
            'hint' => 'Set the storage folder permissions to 755 (or 775).',
        ];
        return $rows;
    }

    public static function requirementsMet(string $root): bool
    {
        foreach (self::requirements($root) as $r) {
            if (!$r['ok']) {
                return false;
            }
        }
        return true;
    }

    /** "https://host.example.com:2087/" -> "host.example.com" */
    public static function cleanHost(string $input): string
    {
        $h = trim($input);
        $h = (string) preg_replace('#^https?://#i', '', $h);
        $h = (string) preg_replace('#[/:?].*$#', '', $h);
        return strtolower($h);
    }

    /** Turns a WhmClient error message into advice a non-technical owner can act on. */
    public static function explainWhmError(string $message): string
    {
        $m = strtolower($message);
        return match (true) {
            str_contains($m, 'timed out') || str_contains($m, 'timeout') =>
                'The connection timed out. Your hosting company may block outgoing connections to port 2087. Ask them to allow it.',
            str_contains($m, 'resolve') =>
                'That server name was not found. Check the WHM host name for typos.',
            str_contains($m, 'ssl') || str_contains($m, 'certificate') =>
                'The server\'s security certificate could not be verified. Use the host name shown in your WHM URL.',
            str_contains($m, 'connection failed') =>
                'Could not connect to WHM on port 2087. Check the host name, and that outgoing connections are allowed.',
            str_contains($m, 'http 401') =>
                'WHM rejected the username or API token. Check both.',
            str_contains($m, 'http 403') =>
                'WHM refused access. The token may lack permissions or your server\'s IP is not allowed in WHM.',
            str_contains($m, 'security challenge') =>
                'The server\'s firewall (for example Imunify360) is showing a "verifying your request" page instead of answering. Your password and token may be fine. Ask your hosting company to whitelist the IP address this billing site connects from, for WHM on port 2087. If you are testing from your own computer, it is your home IP they must whitelist.',
            str_contains($m, 'invalid json') =>
                'That address answered, but it is not a WHM server. Check the host name.',
            default => $message,
        };
    }

    /**
     * Paths that a visitor can download but should not be able to.
     * @return string[] exposed paths (empty means safe)
     */
    public static function exposedFiles(string $appUrl, Http $http): array
    {
        $checks = ['config.php' => ['<?php', 'secret_key'], 'migrations/001_core.sql' => ['CREATE TABLE']];
        $exposed = [];
        foreach ($checks as $path => $needles) {
            try {
                $res = $http->get(rtrim($appUrl, '/') . '/' . $path, []);
            } catch (\Throwable) {
                continue; // cannot tell; the wizard says so separately
            }
            foreach ($needles as $needle) {
                if ($res['status'] === 200 && str_contains($res['body'], $needle)) {
                    $exposed[] = $path;
                    break;
                }
            }
        }
        return $exposed;
    }

    /** @param array<string,mixed> $config */
    public static function writeConfig(string $root, array $config): void
    {
        $php = "<?php\n// Written by the ResellerBill installer. Keep private.\nreturn " . var_export($config, true) . ";\n";
        $file = $root . '/config.php';
        if (file_put_contents($file, $php, LOCK_EX) === false) {
            throw new \RuntimeException('Could not write config.php');
        }
        @chmod($file, 0600);
    }

    /**
     * Creates tables, the admin and settings, then writes config.php and the lock file last.
     * @param array{db:array,admin:array,app:array,whm?:array,cron_secret:string} $d
     */
    public static function install(array $d, string $root): void
    {
        if (self::isInstalled($root)) {
            throw new \RuntimeException('ResellerBill is already installed.');
        }
        $db = Db::connect($d['db']['host'], $d['db']['name'], $d['db']['user'], $d['db']['pass']);
        $admins = new Admins($db);
        (new Migrator($db, $root . '/migrations'))->run();
        if ($admins->count() > 0) {
            throw new \RuntimeException('This database already contains ResellerBill data. Use an empty database.');
        }

        $key = Crypto::generateKey();
        $settings = new Settings($db, new Crypto($key));
        $admins->create($d['admin']['email'], $d['admin']['name'], $d['admin']['password']);
        $settings->set('company_name', $d['app']['company']);
        $settings->set('support_email', $d['admin']['email']);
        $settings->set('timezone', $d['app']['timezone']);
        $settings->set('grace_days', '3');
        $settings->set('reminder_days', '7,3,1');
        $settings->set('cron_secret', $d['cron_secret']);
        if (!empty($d['whm'])) {
            $settings->set('whm_host', $d['whm']['host']);
            $settings->set('whm_user', $d['whm']['user']);
            $settings->set('whm_token', $d['whm']['token']);
        }

        self::writeConfig($root, [
            'db_host' => $d['db']['host'],
            'db_name' => $d['db']['name'],
            'db_user' => $d['db']['user'],
            'db_pass' => $d['db']['pass'],
            'app_url' => $d['app']['url'],
            'secret_key' => $key,
        ]);
        @file_put_contents($root . '/storage/installed.lock', gmdate('c'));
    }
}
