<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Services\Invoicing;
use ResellerBill\Services\Stats;
use ResellerBill\Tests\DbTestCase;

final class StatsTest extends DbTestCase
{
    public function testDashboardNumbersComeFromRealRowsAndCountEachServiceOnce(): void
    {
        $db = $this->freshDb();
        $c = $db->insert("INSERT INTO clients (email, name) VALUES ('a@x.com', 'A')");
        $p = $db->insert("INSERT INTO packages (whm_plan, name) VALUES ('S', 'S')");
        $svc = fn(string $u, string $cycle, int $price, string $status) => $db->insert(
            "INSERT INTO services (client_id, package_id, domain, cpanel_user, cycle, price_kobo, status, next_due_date, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, '2027-03-01', '2027-02-10 10:00:00')",
            [$c, $p, "$u.com", $u, $cycle, $price, $status]
        );
        $a = $svc('a', 'monthly', 250000, 'active');
        $b = $svc('b', 'yearly', 2400000, 'active');      // 200000 a month
        $late = $svc('c', 'monthly', 100000, 'active');
        $svc('d', 'monthly', 999999, 'suspended');         // not in MRR
        $svc('e', 'monthly', 999999, 'cancelled');
        $inv = new Invoicing($db);
        $mk = fn(int $sid, string $due, int $kobo) => $inv->create(['client_id' => $c, 'service_id' => $sid, 'kind' => 'renewal', 'status' => 'sent', 'due_date' => $due, 'items' => [['description' => 'x', 'qty' => 1, 'unit_kobo' => $kobo]]]);
        $mk($late, '2027-02-20', 100000);
        $mk($late, '2027-02-25', 50000);  // same service twice: still one overdue service
        $mk($a, '2027-03-20', 250000);    // not due yet
        $paid = $mk($b, '2027-02-01', 2400000);
        $inv->markPaid($paid, 'manual', 'M1');

        $st = new Stats($db);
        $today = '2027-03-01';
        $this->assertSame(550000, $st->mrrKobo());
        $this->assertSame(3, $st->activeServices());
        $this->assertSame(4, $st->newServicesThisMonth('2027-02-15'));
        $this->assertSame(0, $st->newServicesThisMonth($today));
        $this->assertSame(['count' => 2, 'kobo' => 150000], $st->overdue($today));
        $this->assertSame(['active' => 2, 'overdue' => 1, 'suspended' => 1], $st->serviceStatus($today));
        $this->assertSame(0, $st->setupFailures());
        $this->assertSame(2, count($st->overdueInvoices($today)));
        $this->assertSame('2027-02-20', $st->overdueInvoices($today)[0]['due_date'], 'oldest first');
    }

    public function testRevenueIsBucketedByMonthWithEmptyMonthsFilled(): void
    {
        $db = $this->freshDb();
        $c = $db->insert("INSERT INTO clients (email, name) VALUES ('a@x.com', 'A')");
        $inv = new Invoicing($db);
        $pay = function (string $when, int $kobo, string $ref) use ($db, $inv, $c): void {
            $id = $inv->create(['client_id' => $c, 'kind' => 'manual', 'status' => 'sent', 'due_date' => '2027-01-01', 'items' => [['description' => 'x', 'qty' => 1, 'unit_kobo' => $kobo]]]);
            $inv->markPaid($id, 'manual', $ref);
            $db->run('UPDATE payments SET confirmed_at = ? WHERE reference = ?', [$when, $ref]);
        };
        $pay('2027-03-05 10:00:00', 100000, 'R1');
        $pay('2027-03-31 23:00:00', 50000, 'R2');
        $pay('2027-01-02 10:00:00', 70000, 'R3');
        $pay('2025-12-01 10:00:00', 999999, 'R4'); // too old for a 12-month chart
        $rows = (new Stats($db))->revenueByMonth('2027-03-15', 12);
        $this->assertSame(12, count($rows));
        $this->assertSame('2026-04', $rows[0]['month']);
        $this->assertSame('2027-03', $rows[11]['month']);
        $this->assertSame('Mar', $rows[11]['label']);
        $this->assertSame(150000, $rows[11]['kobo']);
        $this->assertSame(70000, $rows[9]['kobo']);
        $this->assertSame(0, $rows[10]['kobo']);
        $this->assertSame(220000, array_sum(array_column($rows, 'kobo')));
    }

    public function testEmptyDatabaseGivesZerosNotErrors(): void
    {
        $db = $this->freshDb();
        $st = new Stats($db);
        $this->assertSame(0, $st->mrrKobo());
        $this->assertSame(['count' => 0, 'kobo' => 0], $st->overdue('2027-03-01'));
        $this->assertSame(['active' => 0, 'overdue' => 0, 'suspended' => 0], $st->serviceStatus('2027-03-01'));
        $this->assertSame([], $st->recentOrders());
        $this->assertSame(12, count($st->revenueByMonth('2027-03-01')));
    }
}
