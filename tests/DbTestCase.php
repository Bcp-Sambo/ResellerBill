<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests;

use ResellerBill\Core\Db;
use ResellerBill\Core\Migrator;

/**
 * Base for tests that need a real MySQL. Uses a throwaway database on a local server
 * (RB_TEST_DB_HOST / RB_TEST_DB_USER / RB_TEST_DB_PASS, default 127.0.0.1 root no password)
 * and skips cleanly when none is reachable. Never touches the internet.
 */
abstract class DbTestCase extends TestCase
{
    protected function freshDb(): Db
    {
        $host = getenv('RB_TEST_DB_HOST') ?: '127.0.0.1';
        $user = getenv('RB_TEST_DB_USER') ?: 'root';
        $pass = getenv('RB_TEST_DB_PASS') ?: '';
        $name = 'rb_test_' . bin2hex(random_bytes(4));
        try {
            $pdo = new \PDO("mysql:host=$host", $user, $pass, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 3]);
            $pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");
        } catch (\Throwable $e) {
            throw new SkipException('no test MySQL available');
        }
        register_shutdown_function(static function () use ($pdo, $name): void {
            $pdo->exec("DROP DATABASE IF EXISTS `$name`");
        });
        $db = Db::connect($host, $name, $user, $pass);
        (new Migrator($db, dirname(__DIR__) . '/migrations'))->run();
        return $db;
    }
}
