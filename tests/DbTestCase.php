<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests;

use ResellerBill\Core\Db;
use ResellerBill\Core\Migrator;

/**
 * Base for tests that need a real MySQL. Uses one throwaway database per test run on a local server
 * (RB_TEST_DB_HOST / RB_TEST_DB_USER / RB_TEST_DB_PASS, default 127.0.0.1 root no password),
 * emptied before each test, and skips cleanly when none is reachable. Never touches the internet.
 */
abstract class DbTestCase extends TestCase
{
    private static ?Db $shared = null;
    private static bool $unavailable = false;

    protected function freshDb(): Db
    {
        if (self::$unavailable) {
            throw new SkipException('no test MySQL available');
        }
        if (self::$shared === null) {
            self::$shared = $this->createDatabase();
        }
        $tables = array_column(self::$shared->all('SHOW TABLES'), 'Tables_in_' . self::$shared->value('SELECT DATABASE()'));
        self::$shared->run('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $t) {
            if ($t !== 'migrations') {
                self::$shared->run("DELETE FROM `$t`");
            }
        }
        self::$shared->run('SET FOREIGN_KEY_CHECKS = 1');
        return self::$shared;
    }

    private function createDatabase(): Db
    {
        $host = getenv('RB_TEST_DB_HOST') ?: '127.0.0.1';
        $user = getenv('RB_TEST_DB_USER') ?: 'root';
        $pass = getenv('RB_TEST_DB_PASS') ?: '';
        $name = 'rb_test_' . bin2hex(random_bytes(4));
        try {
            $pdo = new \PDO("mysql:host=$host", $user, $pass, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 3]);
            $pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");
        } catch (\Throwable) {
            self::$unavailable = true;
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
