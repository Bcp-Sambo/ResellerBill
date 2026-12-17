<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Services\ClientInvoices;
use ResellerBill\Services\Invoicing;
use ResellerBill\Tests\DbTestCase;

final class ClientInvoicesTest extends DbTestCase
{
    public function testClientCannotReadAnotherClientsInvoiceAndNeverSeesDraftsOrVoid(): void
    {
        $db = $this->freshDb();
        $a = $db->insert("INSERT INTO clients (email, name) VALUES ('a@x.com', 'A')");
        $b = $db->insert("INSERT INTO clients (email, name) VALUES ('b@x.com', 'B')");
        $inv = new Invoicing($db);
        $mk = fn(int $c, string $status) => $inv->create(['client_id' => $c, 'kind' => 'manual', 'status' => $status, 'due_date' => '2027-02-01', 'items' => [['description' => 'X', 'qty' => 1, 'unit_kobo' => 100]]]);
        $ia = $mk($a, 'sent');
        $ib = $mk($b, 'sent');
        $draft = $mk($a, 'draft');
        $void = $mk($a, 'sent');
        $db->run("UPDATE invoices SET status = 'void' WHERE id = ?", [$void]);

        $ci = new ClientInvoices($db);
        $this->assertSame([$ia], array_map(fn($r) => (int) $r['id'], $ci->listFor($a)));
        $this->assertSame([$ib], array_map(fn($r) => (int) $r['id'], $ci->listFor($b)));
        $this->assertSame(null, $ci->findFor($a, $ib), 'A cannot open B invoice by changing the id');
        $this->assertSame(null, $ci->findFor($b, $ia));
        $this->assertSame(null, $ci->findFor($a, $draft), 'drafts are hidden');
        $this->assertSame(null, $ci->findFor($a, $void), 'void is hidden');
        $this->assertSame('INV-0001', $ci->findFor($a, $ia)['invoice']['number']);
        $this->assertSame(1, count($ci->findFor($a, $ia)['items']));
    }
}
