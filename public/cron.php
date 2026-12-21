<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Cron entry point. From the web: /cron.php?key=SECRET   From the command line: php cron.php
declare(strict_types=1);

use ResellerBill\Core\App;
use ResellerBill\Core\Config;
use ResellerBill\Services\Installer;

$root = dirname(__DIR__);
$pause = $root . '/storage/maintenance.flag';
if (is_file($pause) && (int) @filemtime($pause) > time() - 300) {
    echo "updating, try again shortly\n";
    exit(1);
}
require $root . '/app/bootstrap.php';
ini_set('display_errors', '0');
ignore_user_abort(true);
set_time_limit(120);

$cli = PHP_SAPI === 'cli';
if (!$cli) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
}
if (!Installer::isInstalled($root)) {
    echo "not installed\n";
    exit(1);
}
try {
    $app = new App($root, Config::load($root . '/config.php'));
    if (!$cli) {
        $secret = (string) $app->settings()->get('cron_secret', '');
        $given = (string) ($_GET['key'] ?? '');
        if ($secret === '' || !hash_equals($secret, $given)) {
            http_response_code(403);
            echo "forbidden\n";
            exit(1);
        }
    }
    $migrator = new \ResellerBill\Core\Migrator($app->db(), $root . '/migrations');
    if ($migrator->hasPending()) {
        $migrator->run();
    }
    $res = $app->scheduler()->run('cron');
    echo $res['ran'] ? "ok\n" : "skipped: another run is in progress\n";
    foreach ($res['results'] as $job => $out) {
        echo "$job: $out\n";
    }
    exit(0);
} catch (\Throwable $e) {
    @file_put_contents($root . '/storage/logs/cron.log', gmdate('c') . ' cron.php ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
    http_response_code(500);
    echo "error (see storage/logs/cron.log)\n";
    exit(1);
}
