<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Crypto;
use ResellerBill\Models\Settings;
use ResellerBill\Services\Invoicing;
use ResellerBill\Services\LazyCron;
use ResellerBill\Services\RenewalInvoices;
use ResellerBill\Services\Scheduler;
use ResellerBill\Tests\DbTestCase;

final class SchedulerTest extends DbTestCase
{
    private function logDir(): string
    {
        $d = sys_get_temp_dir() . '/rb_logs_' . bin2hex(random_bytes(4));
        mkdir($d);
        return $d;
    }

    public function testServiceDueInSevenDaysGetsExactlyOneRenewalInvoiceAcross20Runs(): void
    {
        $db = $this->freshDb();
        $settings = new Settings($db, new Crypto(Crypto::generateKey()));
        $c = $db->insert("INSERT INTO clients (email, name) VALUES ('a@x.com', 'A')");
        $p = $db->insert("INSERT INTO packages (whm_plan, name) VALUES ('Starter', 'Starter')");
        $today = '2026-12-17';
        $mk = fn(string $user, string $status, string $due, int $price) => $db->insert(
            "INSERT INTO services (client_id, package_id, domain, cpanel_user, cycle, price_kobo, status, next_due_date) VALUES (?, ?, ?, ?, 'monthly', ?, ?, ?)",
            [$c, $p, "$user.com", $user, $price, $status, $due]
        );
        $mk('due7', 'active', '2026-12-24', 250000);       // exactly 7 days: invoiced
        $mk('due8', 'active', '2026-12-25', 250000);       // 8 days: not yet
        $mk('susp', 'suspended', '2026-12-18', 250000);    // suspended: not invoiced
        $mk('free', 'active', '2026-12-18', 0);            // no price: not invoiced
        $notified = [];
        $job = new RenewalInvoices($db, new Invoicing($db), function (int $id) use (&$notified): void { $notified[] = $id; });
        $sched = new Scheduler($db, $settings, $this->logDir(), ['renewal_invoices' => fn() => $job->run($today)]);
        for ($i = 0; $i < 20; $i++) {
            $sched->run();
        }
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM invoices'));
        $this->assertSame(1, count($notified), 'emailed once');
        $this->assertSame('2026-12-24', $db->value('SELECT due_date FROM invoices'));
        $this->assertSame('sent', $db->value('SELECT status FROM invoices'));
    }

    public function testOneFailingJobDoesNotStopTheOthersAndIsRecorded(): void
    {
        $db = $this->freshDb();
        $settings = new Settings($db, new Crypto(Crypto::generateKey()));
        $logs = $this->logDir();
        $ranSecond = false;
        $sched = new Scheduler($db, $settings, $logs, [
            'broken' => function (): void { throw new \RuntimeException('boom'); },
            'healthy' => function () use (&$ranSecond): string { $ranSecond = true; return 'fine'; },
        ]);
        $res = $sched->run();
        $this->assertTrue($res['ran']);
        $this->assertTrue($ranSecond);
        $this->assertSame('failed: boom', $res['results']['broken']);
        $this->assertSame('fine', $res['results']['healthy']);
        $this->assertTrue(str_contains((string) file_get_contents($logs . '/cron.log'), 'job=broken'));
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'scheduler.job_failed'"));
        $this->assertTrue($settings->get('last_cron_at') !== null, 'last run recorded even after a failure');
    }

    public function testLockBlocksOverlapAndStaleLockIsTakenOver(): void
    {
        $db = $this->freshDb();
        $settings = new Settings($db, new Crypto(Crypto::generateKey()));
        $count = 0;
        $sched = new Scheduler($db, $settings, $this->logDir(), ['j' => function () use (&$count): void { $count++; }]);

        $db->run("INSERT INTO locks (name, locked_at) VALUES ('scheduler', UTC_TIMESTAMP())");
        $this->assertTrue(!$sched->run()['ran'], 'fresh lock blocks a second run');
        $this->assertSame(0, $count);

        $db->run("UPDATE locks SET locked_at = UTC_TIMESTAMP() - INTERVAL 11 MINUTE WHERE name = 'scheduler'");
        $this->assertTrue($sched->run()['ran'], 'stale lock is taken over');
        $this->assertSame(1, $count);
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM locks"), 'lock released afterwards');
        $this->assertTrue($sched->run()['ran']);
    }

    public function testLockIsReleasedEvenWhenTheRunCrashes(): void
    {
        $db = $this->freshDb();
        $settings = new Settings($db, new Crypto(Crypto::generateKey()));
        $sched = new Scheduler($db, $settings, '/nonexistent/dir', ['j' => function (): void { throw new \Error('fatal-ish'); }]);
        $sched->run();
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM locks'));
    }

    public function testCronCheckOnlyCountsTheRealCronJob(): void
    {
        $db = $this->freshDb();
        $s = new Settings($db, new Crypto(Crypto::generateKey()));
        $now = strtotime('2026-12-17 12:00:00 UTC');
        $this->assertTrue(!Scheduler::cronCheck($s, $now)['ok'], 'never ran');
        $s->set('last_cron_at', '2026-12-17 11:58:00'); // a page-visit run only
        $r = Scheduler::cronCheck($s, $now);
        $this->assertTrue(!$r['ok'] && str_contains($r['message'], 'visits'), 'visit runs do not count as cron');
        $s->set('last_real_cron_at', '2026-12-17 11:56:00');
        $this->assertTrue(Scheduler::cronCheck($s, $now)['ok'], 'recent cron run passes');
        $s->set('last_real_cron_at', '2026-12-17 10:00:00');
        $this->assertTrue(!Scheduler::cronCheck($s, $now)['ok'], 'stale cron run fails');
    }

    public function testSchedulerRecordsWhoRanIt(): void
    {
        $db = $this->freshDb();
        $s = new Settings($db, new Crypto(Crypto::generateKey()));
        $sch = new Scheduler($db, $s, sys_get_temp_dir(), ['a' => fn() => 'ok']);
        $sch->run('visit');
        $this->assertTrue($s->get('last_real_cron_at') === null, 'a visit is not the cron job');
        $sch->run('cron');
        $this->assertTrue($s->get('last_real_cron_at') !== null, 'the cron entry point is recorded');
    }

    public function testStatusTextAndLazyCronTiming(): void
    {
        $db = $this->freshDb();
        $s = new Settings($db, new Crypto(Crypto::generateKey()));
        $this->assertSame(['ok' => false, 'text' => 'Scheduler has never run'], Scheduler::status($s));
        $now = strtotime('2026-12-17 12:00:00 UTC');
        $s->set('last_cron_at', '2026-12-17 11:56:00');
        $this->assertSame(['ok' => true, 'text' => 'Scheduler ran 4 min ago'], Scheduler::status($s, $now));
        $s->set('last_cron_at', '2026-12-17 10:00:00');
        $this->assertSame(['ok' => false, 'text' => 'Scheduler has not run for 2 hours'], Scheduler::status($s, $now));

        $this->assertTrue(LazyCron::due(null));
        $this->assertTrue(!LazyCron::due('2026-12-17 11:55:00', $now), '5 minutes: not yet');
        $this->assertTrue(LazyCron::due('2026-12-17 11:49:00', $now), '11 minutes: run');
    }
}
