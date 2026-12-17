<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Services\Addons;
use ResellerBill\Services\Audit;
use ResellerBill\Services\Invoicing;
use ResellerBill\Services\Orders;
use ResellerBill\Services\PackageDetails;
use ResellerBill\Services\PaymentProcessor;
use ResellerBill\Services\Provisioner;
use ResellerBill\Tests\DbTestCase;
use ResellerBill\Whm\WhmClient;

final class CatalogTest extends DbTestCase
{
    private $db;
    private int $cid = 0;
    private int $pid = 0;
    private PaymentProcessor $pay;

    private function setUpAll(): void
    {
        $this->db = $this->freshDb();
        $whm = new WhmClient('h.example.com', 'r', 'TOKEN', new PretendWhm());
        $prov = new Provisioner($this->db, fn() => $whm, 'Africa/Lagos');
        $this->pay = new PaymentProcessor($this->db, new Invoicing($this->db), $prov, fn(string $n) => null, new Audit($this->db));
        $this->cid = $this->db->insert("INSERT INTO clients (email, name) VALUES ('ada@example.com', 'Ada')");
        $this->pid = $this->db->insert("INSERT INTO packages (whm_plan, name, price_monthly_kobo, price_yearly_kobo, orderable) VALUES ('Starter', 'Starter', 250000, 2400000, 1)");
    }

    private function addon(string $name, string $billing, ?int $once, ?int $m, ?int $y, int $active = 1): int
    {
        return $this->db->insert('INSERT INTO addons (name, billing, price_once_kobo, price_monthly_kobo, price_yearly_kobo, active) VALUES (?, ?, ?, ?, ?, ?)', [$name, $billing, $once, $m, $y, $active]);
    }

    public function testAddonValidation(): void
    {
        $r = Addons::validate(['name' => ' Managed  hosting ', 'billing' => 'recurring', 'price_monthly' => '5,000']);
        $this->assertSame([], $r['errors']);
        $this->assertSame('Managed hosting', $r['values']['name']);
        $this->assertSame(500000, $r['values']['price_monthly_kobo']);
        $this->assertSame(6000000, $r['values']['price_yearly_kobo'], 'yearly defaults to 12 x monthly');
        $this->assertTrue(isset(Addons::validate(['name' => '', 'billing' => 'recurring', 'price_monthly' => '5000'])['errors']['name']));
        $this->assertTrue(isset(Addons::validate(['name' => 'X', 'billing' => 'recurring'])['errors']['price_monthly']), 'recurring needs a price');
        $this->assertTrue(isset(Addons::validate(['name' => 'X', 'billing' => 'one_time'])['errors']['price_once']));
        $this->assertTrue(isset(Addons::validate(['name' => 'X', 'billing' => 'one_time', 'price_once' => 'abc'])['errors']['price_once']));
        $one = Addons::validate(['name' => 'Setup', 'billing' => 'one_time', 'price_once' => '15000']);
        $this->assertSame(1500000, $one['values']['price_once_kobo']);
        $this->assertSame(null, $one['values']['price_monthly_kobo']);
    }

    public function testPackagePriceValidation(): void
    {
        $r = PackageDetails::validatePrices(['monthly' => '2,500', 'yearly' => '']);
        $this->assertSame(250000, $r['monthly']);
        $this->assertSame(3000000, $r['yearly']);
        $r = PackageDetails::validatePrices(['monthly' => '2,500', 'yearly' => '25,000']);
        $this->assertSame(2500000, $r['yearly'], 'a typed yearly price is a discount, kept as typed');
        $this->assertTrue(isset(PackageDetails::validatePrices(['monthly' => 'abc'])['errors']['monthly']));
    }

    public function testOrderWithAddonsChargesThemOnTheFirstInvoiceAndRecurringOnesRenew(): void
    {
        $this->setUpAll();
        $managed = $this->addon('Managed hosting', 'recurring', null, 500000, 5000000);
        $setup = $this->addon('Website setup', 'one_time', 1500000, null, null);
        $orders = new Orders($this->db, new Invoicing($this->db));
        $made = $orders->create($this->cid, $this->pid, 'adaeze.ng', 'monthly', '', [(string) $managed, (string) $setup]);
        $inv = $this->db->one('SELECT * FROM invoices WHERE id = ?', [$made['invoice_id']]);
        $this->assertSame(250000 + 500000 + 1500000, (int) $inv['total_kobo']);
        $this->assertSame(3, (int) $this->db->value('SELECT COUNT(*) FROM invoice_items WHERE invoice_id = ?', [$made['invoice_id']]));
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM order_addons WHERE order_id = ?', [$made['order_id']]));

        $this->pay->settle($made['invoice_id'], 'manual', 'M-1');
        $svc = $this->db->one('SELECT * FROM services');
        $this->assertSame(250000, (int) $svc['price_kobo'], 'the hosting price alone is the renewal price');
        $rows = $this->db->all('SELECT * FROM service_addons');
        $this->assertSame(1, count($rows), 'only the recurring add-on follows the service');
        $this->assertSame('Managed hosting', $rows[0]['name']);

        $renewal = (new Invoicing($this->db))->createRenewal($svc + ['package_name' => 'Starter']);
        $this->assertSame(250000 + 500000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$renewal]));
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM invoice_items WHERE invoice_id = ?', [$renewal]));
    }

    public function testAddonPriceFollowsTheCycleAndComesFromTheDatabase(): void
    {
        $this->setUpAll();
        $managed = $this->addon('Managed hosting', 'recurring', null, 500000, 5000000);
        $orders = new Orders($this->db, new Invoicing($this->db));
        $made = $orders->create($this->cid, $this->pid, 'yr.ng', 'yearly', '', [(string) $managed]);
        $this->assertSame(2400000 + 5000000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$made['invoice_id']]));
        // Changing the catalog price later does not rewrite what this order was sold at.
        $this->db->run('UPDATE addons SET price_yearly_kobo = 9000000');
        $this->assertSame(5000000, (int) $this->db->value('SELECT price_kobo FROM order_addons'));
    }

    public function testUnavailableOrInvalidAddonsAreRejectedAndNoOrderIsLeftBehind(): void
    {
        $this->setUpAll();
        $hidden = $this->addon('Hidden', 'recurring', null, 100, 1200, 0);
        $monthlyOnly = $this->addon('Monthly only', 'recurring', null, 500000, null);
        $orders = new Orders($this->db, new Invoicing($this->db));
        $this->expectException(\InvalidArgumentException::class, fn() => $orders->create($this->cid, $this->pid, 'a.ng', 'monthly', '', [(string) $hidden]));
        $this->expectException(\InvalidArgumentException::class, fn() => $orders->create($this->cid, $this->pid, 'b.ng', 'yearly', '', [(string) $monthlyOnly]));
        $this->expectException(\InvalidArgumentException::class, fn() => $orders->create($this->cid, $this->pid, 'c.ng', 'monthly', '', ['999999']));
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM orders'));
        // Junk in the list is ignored, not trusted.
        $made = $orders->create($this->cid, $this->pid, 'd.ng', 'monthly', '', ['abc', '', '0']);
        $this->assertSame(250000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$made['invoice_id']]));
    }
}
