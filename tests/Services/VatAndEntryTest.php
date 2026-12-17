<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Services\Invoicing;
use ResellerBill\Services\ServiceEntry;
use ResellerBill\Tests\DbTestCase;

final class VatAndEntryTest extends DbTestCase
{
    private function invoice($db, int $cid, int $kobo): array
    {
        $id = (new Invoicing($db))->create(['client_id' => $cid, 'kind' => 'manual', 'status' => 'sent', 'due_date' => '2027-01-01', 'items' => [['description' => 'X', 'qty' => 1, 'unit_kobo' => $kobo]]]);
        return $db->one('SELECT * FROM invoices WHERE id = ?', [$id]);
    }

    public function testVatIsOffByDefaultAndIncludedModeNeverChangesTotals(): void
    {
        $db = $this->freshDb();
        $cid = $db->insert("INSERT INTO clients (email, name) VALUES ('a@example.com', 'A')");
        $db->run("INSERT INTO settings (`key`, `value`) VALUES ('vat_rate', '7.5')");
        $inv = $this->invoice($db, $cid, 1000000);
        $this->assertSame(1000000, (int) $inv['total_kobo']);
        $this->assertSame(0, (int) $inv['vat_kobo']);
        $this->assertTrue(Invoicing::vatInfo($inv, '7.5')['vat'] > 0, 'included mode shows the share inside the total');
        $this->assertSame(false, Invoicing::vatInfo($inv, '7.5')['added']);
    }

    public function testVatOnTopIsAddedOnceAndStoredOnTheInvoice(): void
    {
        $db = $this->freshDb();
        $cid = $db->insert("INSERT INTO clients (email, name) VALUES ('a@example.com', 'A')");
        $db->run("INSERT INTO settings (`key`, `value`) VALUES ('vat_rate', '7.5'), ('vat_mode', 'added')");
        $inv = $this->invoice($db, $cid, 1000000);
        $this->assertSame(1000000, (int) $inv['subtotal_kobo']);
        $this->assertSame(75000, (int) $inv['vat_kobo']);
        $this->assertSame(1075000, (int) $inv['total_kobo']);
        // Turning it off later leaves the issued invoice alone.
        $db->run("UPDATE settings SET `value` = 'included' WHERE `key` = 'vat_mode'");
        $same = $db->one('SELECT * FROM invoices WHERE id = ?', [$inv['id']]);
        $this->assertSame(1075000, (int) $same['total_kobo']);
        $info = Invoicing::vatInfo($same, '');
        $this->assertSame(75000, $info['vat']);
        $this->assertTrue($info['added']);
        // No rate means no VAT even in "added" mode.
        $db->run("UPDATE settings SET `value` = 'added' WHERE `key` = 'vat_mode'");
        $db->run("UPDATE settings SET `value` = '' WHERE `key` = 'vat_rate'");
        $this->assertSame(500000, (int) $this->invoice($db, $cid, 500000)['total_kobo']);
    }

    public function testServiceEntryValidation(): void
    {
        $pkg = ['price_monthly_kobo' => 250000, 'price_yearly_kobo' => 2400000];
        $ok = ServiceEntry::validate(['domain' => 'https://MyShop.com.ng/', 'cpanel_user' => 'MyShop', 'cycle' => 'yearly', 'due' => '2027-03-01', 'price' => ''], $pkg);
        $this->assertSame([], $ok['errors']);
        $this->assertSame('myshop.com.ng', $ok['values']['domain']);
        $this->assertSame('myshop', $ok['values']['cpanel_user']);
        $this->assertSame(2400000, $ok['values']['price_kobo'], 'package price when left empty');
        $special = ServiceEntry::validate(['domain' => 'a.com', 'cpanel_user' => 'acom', 'cycle' => 'monthly', 'due' => '2027-03-01', 'price' => '1,500'], $pkg);
        $this->assertSame(150000, $special['values']['price_kobo']);
        foreach ([['domain' => 'nodot'], ['cpanel_user' => '9bad'], ['due' => '2027-13-40'], ['price' => 'abc']] as $bad) {
            $in = $bad + ['domain' => 'a.com', 'cpanel_user' => 'acom', 'cycle' => 'monthly', 'due' => '2027-03-01', 'price' => ''];
            $this->assertTrue(ServiceEntry::validate($in, $pkg)['errors'] !== [], json_encode($bad));
        }
        $this->assertTrue(isset(ServiceEntry::validate(['domain' => 'a.com', 'cpanel_user' => 'acom', 'cycle' => 'monthly', 'due' => '2027-03-01'], null)['errors']['package_id']));
        $noPrice = ServiceEntry::validate(['domain' => 'a.com', 'cpanel_user' => 'acom', 'cycle' => 'yearly', 'due' => '2027-03-01'], ['price_monthly_kobo' => 100, 'price_yearly_kobo' => 0]);
        $this->assertTrue(isset($noPrice['errors']['price']));
    }
}
