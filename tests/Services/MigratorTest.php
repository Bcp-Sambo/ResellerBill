<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Migrator;
use ResellerBill\Tests\DbTestCase;

final class MigratorTest extends DbTestCase
{
    public function testPendingMigrationsAreDetectedAndAppliedOnce(): void
    {
        $db = $this->freshDb();
        $dir = sys_get_temp_dir() . '/rb_mig_' . bin2hex(random_bytes(4));
        mkdir($dir);
        foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') as $f) {
            copy($f, $dir . '/' . basename($f));
        }
        $m = new Migrator($db, $dir);
        $this->assertTrue(!$m->hasPending(), 'everything already applied');
        file_put_contents($dir . '/999_extra.sql', "CREATE TABLE IF NOT EXISTS extra_test (id INT);\n");
        $this->assertTrue($m->hasPending());
        $this->assertSame(['999_extra.sql'], $m->run());
        $this->assertTrue(!$m->hasPending());
        $this->assertSame([], $m->run());
        $db->run('DROP TABLE extra_test');
    }
}
