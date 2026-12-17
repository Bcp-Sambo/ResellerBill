<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;
use ResellerBill\Services\Invoicing;
use ResellerBill\Tests\DbTestCase;

final class InvoicingTest extends DbTestCase
{
    /** @return array{0:Db,1:Invoicing,2:int,3:int} db, invoicing, client id, service id */
    private function world(string $due = '2027-01-31', string $cycle = 'monthly'): array
    {
        $db = $this->freshDb();
        $c = $db->insert("INSERT INTO clients (email, name) VALUES ('a@x.com', 'A')");
        $p = $db->insert("INSERT INTO packages (whm_plan, name) VALUES ('Starter', 'Starter')");
        $s = $db->insert(
            "INSERT INTO services (client_id, package_id, domain, cpanel_user, cycle, price_kobo, status, next_due_date) VALUES (?, ?, 'a.com', 'acct', ?, 250000, 'active', ?)",
            [$c, $p, $cycle, $due]
        );
        return [$db, new Invoicing($db), $c, $s];
    }

    private function serviceRow(Db $db, int $s): array
    {
        return $db->one('SELECT s.*, p.name AS package_name FROM services s JOIN packages p ON p.id = s.package_id WHERE s.id = ?', [$s]);
    }

    public function testNumbersAreSequentialAndTotalsAreIntegerKobo(): void
    {
        [$db, $inv, $c] = $this->world();
        $mk = fn() => $inv->create(['client_id' => $c, 'kind' => 'manual', 'status' => 'sent', 'due_date' => '2027-02-01',
            'items' => [['description' => 'Audit', 'qty' => 3, 'unit_kobo' => 1050], ['description' => 'Setup', 'qty' => 1, 'unit_kobo' => 3500000]]]);
        $a = $mk();
        $b = $mk();
        $this->assertSame('INV-0001', $db->value('SELECT number FROM invoices WHERE id = ?', [$a]));
        $this->assertSame('INV-0002', $db->value('SELECT number FROM invoices WHERE id = ?', [$b]));
        $this->assertSame(3503150, (int) $db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$a]));
        $this->assertTrue($db->value('SELECT issued_at FROM invoices WHERE id = ?', [$a]) !== null);
    }

    public function testDraftHasNoIssueDateUntilSent(): void
    {
        [$db, $inv, $c] = $this->world();
        $id = $inv->create(['client_id' => $c, 'kind' => 'manual', 'status' => 'draft', 'due_date' => '2027-02-01', 'items' => [['description' => 'X', 'qty' => 1, 'unit_kobo' => 100]]]);
        $this->assertSame(null, $db->value('SELECT issued_at FROM invoices WHERE id = ?', [$id]));
        $this->assertTrue($inv->markSent($id));
        $this->assertTrue(!$inv->markSent($id), 'only a draft can be sent');
        $this->assertSame('sent', $db->value('SELECT status FROM invoices WHERE id = ?', [$id]));
    }

    public function testRenewalIsCreatedOnceNoMatterHowOftenItIsRequested(): void
    {
        [$db, $inv, , $s] = $this->world();
        $created = 0;
        for ($i = 0; $i < 20; $i++) {
            if ($inv->createRenewal($this->serviceRow($db, $s)) !== null) {
                $created++;
            }
        }
        $this->assertSame(1, $created);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM invoices'));
        $this->assertSame(1, (int) $db->value('SELECT value FROM counters'), 'failed attempts do not burn invoice numbers');
        $this->assertSame(250000, (int) $db->value('SELECT total_kobo FROM invoices'));
    }

    public function testMarkPaidIsIdempotentAndExtendsDueDateFromTheOldDueDate(): void
    {
        [$db, $inv, , $s] = $this->world('2027-01-31', 'monthly');
        $id = $inv->createRenewal($this->serviceRow($db, $s));
        $r = $inv->markPaid($id, 'manual', 'MAN-1');
        $this->assertTrue($r['changed']);
        $this->assertSame('2027-02-28', $db->value('SELECT next_due_date FROM services WHERE id = ?', [$s]), 'month end clamped, counted from old due date');
        $again = $inv->markPaid($id, 'manual', 'MAN-2');
        $this->assertSame('already_paid', $again['reason']);
        $this->assertSame('2027-02-28', $db->value('SELECT next_due_date FROM services WHERE id = ?', [$s]), 'second payment does not extend again');
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM payments'));
    }

    public function testDuplicatePaymentReferenceIsRejectedSafely(): void
    {
        [$db, $inv, $c] = $this->world();
        $mk = fn() => $inv->create(['client_id' => $c, 'kind' => 'manual', 'status' => 'sent', 'due_date' => '2027-02-01', 'items' => [['description' => 'X', 'qty' => 1, 'unit_kobo' => 100]]]);
        $a = $mk();
        $b = $mk();
        $this->assertTrue($inv->markPaid($a, 'paystack', 'REF1')['changed']);
        $r = $inv->markPaid($b, 'paystack', 'REF1');
        $this->assertSame('duplicate_reference', $r['reason']);
        $this->assertSame('sent', $db->value('SELECT status FROM invoices WHERE id = ?', [$b]), 'second invoice left unpaid');
    }

    public function testCannotPayAVoidOrMissingInvoice(): void
    {
        [$db, $inv, $c] = $this->world();
        $id = $inv->create(['client_id' => $c, 'kind' => 'manual', 'status' => 'sent', 'due_date' => '2027-02-01', 'items' => [['description' => 'X', 'qty' => 1, 'unit_kobo' => 100]]]);
        $db->run("UPDATE invoices SET status = 'void' WHERE id = ?", [$id]);
        $this->assertSame('void', $inv->markPaid($id, 'manual', 'M1')['reason']);
        $this->assertSame('not_found', $inv->markPaid(9999, 'manual', 'M2')['reason']);
    }

    public function testInvalidInvoicesAreRejected(): void
    {
        [, $inv, $c] = $this->world();
        $this->expectException(\InvalidArgumentException::class, fn() => $inv->create(['client_id' => $c, 'kind' => 'manual', 'status' => 'sent', 'due_date' => '2027-02-01', 'items' => []]));
        $this->expectException(\InvalidArgumentException::class, fn() => $inv->create(['client_id' => $c, 'kind' => 'manual', 'status' => 'paid', 'due_date' => '2027-02-01', 'items' => [['description' => 'X', 'qty' => 1, 'unit_kobo' => 1]]]));
        $this->expectException(\InvalidArgumentException::class, fn() => $inv->create(['client_id' => $c, 'kind' => 'manual', 'status' => 'sent', 'due_date' => '2027-02-01', 'items' => [['description' => 'X', 'qty' => 0, 'unit_kobo' => 1]]]));
    }

    public function testStatusLabels(): void
    {
        $t = '2026-12-17';
        $d = fn(string $status, string $due) => Invoicing::describe(['status' => $status, 'due_date' => $due], $t);
        $this->assertSame(['label' => 'Paid', 'tone' => 'ok'], $d('paid', '2026-01-01'));
        $this->assertSame('Overdue 3 days', $d('sent', '2026-12-14')['label']);
        $this->assertSame('Due tomorrow', $d('sent', '2026-12-18')['label']);
        $this->assertSame('Due in 5 days', $d('sent', '2026-12-22')['label']);
        $this->assertSame('Sent', $d('sent', '2027-03-01')['label']);
        $this->assertSame('Draft', $d('draft', '2027-03-01')['label']);
    }

    public function testCycleMathAndDurations(): void
    {
        $this->assertSame('2027-02-28', Format::addCycle('2027-01-31', 'monthly'));
        $this->assertSame('2028-01-15', Format::addCycle('2027-01-15', 'yearly'));
        $this->assertSame('2027-01-20', Format::addCycle('2026-12-20', 'monthly'));
        $this->assertSame('4 min', Format::duration(240));
        $this->assertSame('2 hours', Format::duration(7300));
        $this->assertSame('a moment', Format::duration(30));
    }
}
