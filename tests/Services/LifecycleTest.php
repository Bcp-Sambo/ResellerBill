<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Crypto;
use ResellerBill\Core\Db;
use ResellerBill\Models\Settings;
use ResellerBill\Services\Audit;
use ResellerBill\Services\DriftCheck;
use ResellerBill\Services\Dunning;
use ResellerBill\Services\Invoicing;
use ResellerBill\Services\PaymentProcessor;
use ResellerBill\Services\Provisioner;
use ResellerBill\Services\RenewalInvoices;
use ResellerBill\Services\ServiceLifecycle;
use ResellerBill\Tests\DbTestCase;
use ResellerBill\Whm\Http;
use ResellerBill\Whm\WhmClient;

/** Pretend WHM with suspend state. Calls are recorded so tests can count them. */
final class StatefulWhm implements Http
{
    /** @var array<string,array{domain:string,suspended:bool}> */
    public array $accounts = [];
    public array $calls = [];
    public array $failFor = [];

    public function get(string $url, array $headers): array
    {
        preg_match('#/json-api/(\w+)\?(.*)$#', $url, $m);
        parse_str($m[2] ?? '', $q);
        $fn = $m[1] ?? '';
        $user = $q['user'] ?? '';
        $this->calls[] = $fn . ($user !== '' ? ":$user" : '');
        $ok = fn(array $d = []) => ['status' => 200, 'body' => json_encode(['metadata' => ['result' => 1], 'data' => $d])];
        $err = fn(string $why) => ['status' => 200, 'body' => json_encode(['metadata' => ['result' => 0, 'reason' => $why]])];
        if (in_array($user, $this->failFor, true) && in_array($fn, ['suspendacct', 'unsuspendacct'], true)) {
            return $err('Server busy');
        }
        switch ($fn) {
            case 'accountsummary':
                $a = $this->accounts[$user] ?? null;
                return $a === null ? $err('Account does not exist') : $ok(['acct' => [['user' => $user, 'domain' => $a['domain'], 'plan' => 'P', 'suspended' => $a['suspended'] ? 1 : 0]]]);
            case 'suspendacct':
                $this->accounts[$user]['suspended'] = true;
                return $ok();
            case 'unsuspendacct':
                $this->accounts[$user]['suspended'] = false;
                return $ok();
            case 'listaccts':
                $rows = [];
                foreach ($this->accounts as $u => $a) {
                    $rows[] = ['user' => $u, 'domain' => $a['domain'], 'email' => 'x@y.com', 'plan' => 'P', 'suspended' => $a['suspended'] ? 1 : 0];
                }
                return $ok(['acct' => $rows]);
        }
        return $err('unknown function');
    }

    public function count(string $call): int
    {
        return count(array_filter($this->calls, fn($c) => $c === $call));
    }
}

final class LifecycleTest extends DbTestCase
{
    private Db $db;
    private StatefulWhm $whm;
    private ServiceLifecycle $life;
    private Invoicing $inv;
    private int $cid = 0;
    private int $pid = 0;
    private array $events = [];
    private array $reminders = [];
    private array $overdueMails = [];
    private int $lead = 7;
    private array $steps = [7, 3, 1];
    private Settings $settings;

    private function boot(): void
    {
        $this->db = $this->freshDb();
        $this->whm = new StatefulWhm();
        $this->events = $this->reminders = $this->overdueMails = [];
        $this->lead = 7;
        $this->steps = [7, 3, 1];
        $client = new WhmClient('h.example.com', 'r', 'TOKEN', $this->whm);
        $this->life = new ServiceLifecycle($this->db, fn() => $client, new Audit($this->db), function (string $e, int $sid, ?int $iid): void { $this->events[] = "$e:$sid"; });
        $this->inv = new Invoicing($this->db);
        $this->settings = new Settings($this->db, new Crypto(Crypto::generateKey()));
        $this->cid = $this->db->insert("INSERT INTO clients (email, name) VALUES ('a@x.com', 'A')");
        $this->pid = $this->db->insert("INSERT INTO packages (whm_plan, name) VALUES ('Starter', 'Starter')");
    }

    private function service(string $user, string $due, int $autoSuspend = 1, string $cycle = 'monthly'): int
    {
        $this->whm->accounts[$user] = ['domain' => "$user.com", 'suspended' => false];
        return $this->db->insert(
            "INSERT INTO services (client_id, package_id, domain, cpanel_user, cycle, price_kobo, status, next_due_date, auto_suspend) VALUES (?, ?, ?, ?, ?, 250000, 'active', ?, ?)",
            [$this->cid, $this->pid, "$user.com", $user, $cycle, $due, $autoSuspend]
        );
    }

    private function jobs(string $today, int $grace = 3): array
    {
        $renew = new RenewalInvoices($this->db, $this->inv, function (int $id): void { $this->events[] = "invoice:$id"; }, $this->lead);
        $dun = new Dunning($this->db, function (int $id): void { $this->reminders[] = $id; }, function (int $id): void { $this->overdueMails[] = $id; });
        $maxBefore = (int) $this->db->value('SELECT COALESCE(MAX(id), 0) FROM invoices');
        $created = $renew->run($today);
        // Invoices created by this run were issued on the simulated day, not on the real calendar day.
        $this->db->run('UPDATE invoices SET issued_at = ? WHERE id > ?', [$today . ' 09:00:00', $maxBefore]);
        return [
            $created,
            $dun->reminders($today, $this->steps),
            $dun->markOverdue($today),
            $this->life->suspendOverdue($today, $grace),
            $this->life->restorePaid($today),
        ];
    }

    private function payments(string $today): PaymentProcessor
    {
        $prov = new Provisioner($this->db, fn() => null);
        return new PaymentProcessor($this->db, $this->inv, $prov, fn() => null, new Audit($this->db), null, fn(int $sid) => $this->life->restorePaid($today, $sid));
    }

    public function testFullLifecycleInvoiceRemindersOverdueSuspendPayUnsuspend(): void
    {
        $this->boot();
        $sid = $this->service('lifecyc', '2027-01-20');
        $due = '2027-01-20';

        $this->jobs('2027-01-13'); // 7 days before: invoice created and emailed
        $invoice = (int) $this->db->value('SELECT id FROM invoices');
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM invoices'));
        $this->assertSame([], $this->reminders, 'no reminder on the day the invoice went out');

        // The invoice went out "yesterday" in terms of the calendar, so reminders can start.
        $this->db->run("UPDATE invoices SET issued_at = '2027-01-12 09:00:00'");
        for ($i = 0; $i < 3; $i++) {
            $this->jobs('2027-01-13');
        }
        $this->assertSame([], $this->reminders, 'the 7-day step was already used up on the issue day');
        $this->jobs('2027-01-17'); // 3 days left
        $this->jobs('2027-01-17');
        $this->assertSame([$invoice], $this->reminders, '3-day reminder sent exactly once');
        $this->jobs('2027-01-19'); // 1 day left
        $this->jobs('2027-01-19');
        $this->assertSame([$invoice, $invoice], $this->reminders, '1-day reminder sent exactly once');

        $this->jobs('2027-01-20'); // due today: not overdue yet
        $this->assertSame('sent', $this->db->value('SELECT status FROM invoices'));

        $this->jobs('2027-01-21'); // overdue, inside the 3-day grace
        $this->assertSame('overdue', $this->db->value('SELECT status FROM invoices'));
        $this->assertSame('active', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
        $this->jobs('2027-01-23'); // 3 days late: still grace (suspend when MORE than 3 days past due)
        $this->assertSame('active', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));

        for ($i = 0; $i < 4; $i++) {
            $this->jobs('2027-01-24'); // 4 days late: suspend, however often the scheduler runs
        }
        $this->assertSame('suspended', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
        $this->assertSame('overdue', $this->db->value('SELECT suspend_reason FROM services WHERE id = ?', [$sid]));
        $this->assertSame(1, $this->whm->count('suspendacct:lifecyc'), 'WHM suspendacct called once');
        $this->assertTrue($this->whm->accounts['lifecyc']['suspended']);
        $this->assertSame(1, count(array_filter($this->events, fn($e) => $e === "suspended:$sid")), 'customer emailed once');
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'service.suspend'"));

        // Customer pays two days later.
        $res = $this->payments('2027-01-26')->settle($invoice, 'paystack', 'REF-1');
        $this->assertSame('paid', $res['reason']);
        $this->assertSame('active', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
        $this->assertTrue(!$this->whm->accounts['lifecyc']['suspended']);
        $this->assertSame(1, $this->whm->count('unsuspendacct:lifecyc'));
        $this->assertSame('2027-02-20', $this->db->value('SELECT next_due_date FROM services WHERE id = ?', [$sid]), 'due date moves on from the OLD due date, not from the payment day');
        $this->assertSame(null, $this->db->value('SELECT suspended_at FROM services WHERE id = ?', [$sid]));
        $this->assertTrue(in_array("restored:$sid", $this->events, true));

        for ($i = 0; $i < 3; $i++) {
            $this->jobs('2027-01-26');
        }
        $this->assertSame(1, $this->whm->count('unsuspendacct:lifecyc'), 'repeating does nothing more');
        $this->assertSame(1, $this->whm->count('suspendacct:lifecyc'));
        $this->assertSame('active', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
    }

    public function testHostingBilledEarlyIsNotSuspendedBeforeItsOwnDueDate(): void
    {
        $this->boot();
        $sid = $this->service('early', '2027-06-01', 1, 'yearly');
        $this->inv->createRenewal($this->db->one("SELECT s.*, 'Starter' AS package_name FROM services s WHERE id = ?", [$sid]), '2027-02-01');
        $this->jobs('2027-04-01');
        $this->assertSame('active', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]), 'hosting is still paid for');
        $this->jobs('2027-06-05');
        $this->assertSame('suspended', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
    }

    public function testAutoSuspendOffIsNeverSuspended(): void
    {
        $this->boot();
        $sid = $this->service('vip', '2027-01-10', 0);
        $this->jobs('2027-01-03');
        $this->jobs('2027-02-20');
        $this->assertSame('active', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
        $this->assertSame(0, $this->whm->count('suspendacct:vip'));
        $this->assertSame('overdue', $this->db->value('SELECT status FROM invoices'), 'still shown as overdue');
    }

    public function testOneFailingAccountDoesNotStopTheOthersAndRetriesNextRun(): void
    {
        $this->boot();
        $a = $this->service('aaa', '2027-01-10');
        $b = $this->service('bbb', '2027-01-10');
        $this->jobs('2027-01-03');
        $this->whm->failFor = ['aaa'];
        $out = $this->jobs('2027-01-20');
        $this->assertTrue(str_contains($out[3], 'suspended: 1') && str_contains($out[3], '1 failed'), $out[3]);
        $this->assertSame('active', $this->db->value('SELECT status FROM services WHERE id = ?', [$a]));
        $this->assertSame('suspended', $this->db->value('SELECT status FROM services WHERE id = ?', [$b]));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'service.suspend_failed'"));
        $this->whm->failFor = [];
        $this->jobs('2027-01-20');
        $this->assertSame('suspended', $this->db->value('SELECT status FROM services WHERE id = ?', [$a]));
        $this->assertSame(1, $this->whm->count('suspendacct:bbb'));
    }

    public function testFailedUnsuspendAtPaymentIsHealedByTheScheduler(): void
    {
        $this->boot();
        $sid = $this->service('slow', '2027-01-10');
        $this->jobs('2027-01-03');
        $invoice = (int) $this->db->value('SELECT id FROM invoices');
        $this->jobs('2027-01-20');
        $this->assertSame('suspended', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
        $this->whm->failFor = ['slow'];
        $this->payments('2027-01-21')->settle($invoice, 'manual', 'MAN-1');
        $this->assertSame('paid', $this->db->value('SELECT status FROM invoices'), 'the payment is safe');
        $this->assertSame('suspended', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
        $this->whm->failFor = [];
        $this->jobs('2027-01-21');
        $this->assertSame('active', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
    }

    public function testManualSuspensionIsNotUndoneByPaymentOrTheScheduler(): void
    {
        $this->boot();
        $sid = $this->service('manual1', '2027-03-01');
        $this->assertSame('suspended', $this->life->suspend($sid, 'Abuse report', 'manual', null, 1));
        $this->assertSame('already', $this->life->suspend($sid, 'again', 'manual'));
        $this->assertSame(1, $this->whm->count('suspendacct:manual1'));
        $this->assertSame('restored: 0', $this->life->restorePaid('2027-03-02'));
        $this->assertSame('suspended', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
        $this->assertSame('restored', $this->life->unsuspend($sid, 1));
        $this->assertSame('already', $this->life->unsuspend($sid, 1));
        $this->assertSame(1, $this->whm->count('unsuspendacct:manual1'));
    }

    public function testSuspendAdoptsAccountAlreadySuspendedOnWhmWithoutCallingIt(): void
    {
        $this->boot();
        $sid = $this->service('pre', '2027-03-01');
        $this->whm->accounts['pre']['suspended'] = true;
        $this->assertSame('suspended', $this->life->suspend($sid, 'x', 'overdue'));
        $this->assertSame(0, $this->whm->count('suspendacct:pre'));
        $this->assertSame('skipped', $this->life->suspend(999999, 'x', 'overdue'));
    }

    public function testMissingAccountOnWhmIsReportedNotSuspended(): void
    {
        $this->boot();
        $sid = $this->service('ghost', '2027-03-01');
        unset($this->whm->accounts['ghost']);
        $this->assertTrue(str_starts_with($this->life->suspend($sid, 'x', 'overdue'), 'failed'));
        $this->assertSame('active', $this->db->value('SELECT status FROM services WHERE id = ?', [$sid]));
    }

    public function testRemindersSkipToTheLatestStepAfterMissedRuns(): void
    {
        $this->boot();
        $this->service('late', '2027-01-10');
        $this->jobs('2027-01-03');
        $this->db->run("UPDATE invoices SET issued_at = '2027-01-02 09:00:00'");
        $this->jobs('2027-01-09'); // the scheduler was off for days: 1 day left
        $this->assertSame(1, count($this->reminders), 'one email, not three');
        $this->jobs('2027-01-09');
        $this->assertSame(1, count($this->reminders));
        $this->assertSame(3, (int) $this->db->value('SELECT COUNT(*) FROM invoice_reminders'));
    }

    public function testPaidInvoicesGetNoReminders(): void
    {
        $this->boot();
        $this->service('paidup', '2027-01-10');
        $this->jobs('2027-01-03');
        $invoice = (int) $this->db->value('SELECT id FROM invoices');
        $this->db->run("UPDATE invoices SET issued_at = '2027-01-02 09:00:00'");
        $this->inv->markPaid($invoice, 'manual', 'M1');
        $this->jobs('2027-01-09');
        $this->assertSame([], $this->reminders);
    }

    public function testDriftReportListsDifferencesAndFixesNothing(): void
    {
        $this->boot();
        $a = $this->service('inSync', '2027-03-01');
        $b = $this->service('whmOnly', '2027-03-01');
        $c = $this->service('billOnly', '2027-03-01');
        $d = $this->service('gone', '2027-03-01');
        $this->whm->accounts['whmOnly']['suspended'] = true;
        $this->db->run("UPDATE services SET status = 'suspended' WHERE id = ?", [$c]);
        unset($this->whm->accounts['gone']);
        $client = new WhmClient('h.example.com', 'r', 'TOKEN', $this->whm);
        $drift = new DriftCheck($this->db, $this->settings, fn() => $client);
        $this->assertSame('out of sync: 3', $drift->run());
        $kinds = [];
        foreach ($drift->report()['items'] as $i) {
            $kinds[$i['domain']] = $i['kind'];
        }
        $this->assertSame(['whmOnly.com' => 'whm_suspended', 'billOnly.com' => 'billing_suspended', 'gone.com' => 'missing_on_whm'], $kinds);
        $this->assertSame('active', $this->db->value('SELECT status FROM services WHERE id = ?', [$b]), 'reported, not fixed');
        $this->assertSame(0, $this->whm->count('suspendacct:whmOnly') + $this->whm->count('unsuspendacct:billOnly'));
        $this->assertSame('not due yet', $drift->runIfDue(), 'runs about once a night');
        $this->assertTrue($drift->report()['checked_at'] !== null);
        $this->assertSame('skipped: WHM is not set up', (new DriftCheck($this->db, $this->settings, fn() => null))->run());
    }

    public function testOverdueNoticeIsEmailedOnceWhenTheInvoiceTurnsOverdue(): void
    {
        $this->boot();
        $this->service('late1', '2027-01-10');
        $this->jobs('2027-01-03');
        $this->jobs('2027-01-10'); // due today: not overdue
        $this->assertSame([], $this->overdueMails);
        for ($i = 0; $i < 4; $i++) {
            $this->jobs('2027-01-11');
        }
        $this->assertSame(1, count($this->overdueMails), 'one notice however often the scheduler runs');
        $this->jobs('2027-01-15');
        $this->assertSame(1, count($this->overdueMails));
    }

    public function testFifteenDayReminderStartsTheInvoiceEarlierAndKeepsEachStepOnce(): void
    {
        $this->boot();
        $this->lead = 15;
        $this->steps = [15, 7, 3, 1];
        $this->service('early', '2027-02-01');
        $this->jobs('2027-01-16'); // 16 days left
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM invoices'), '16 days out: too early');
        $this->jobs('2027-01-17'); // 15 days left: the invoice goes out
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM invoices'));
        $this->assertSame([], $this->reminders, 'the invoice email is the first notice');
        $this->jobs('2027-01-17');
        $this->jobs('2027-01-25'); // 7 days left
        $this->jobs('2027-01-29'); // 3 days left
        $this->jobs('2027-01-31'); // 1 day left
        $this->jobs('2027-01-31');
        $this->assertSame(3, count($this->reminders), 'reminders at 7, 3 and 1 days, once each');
    }
}