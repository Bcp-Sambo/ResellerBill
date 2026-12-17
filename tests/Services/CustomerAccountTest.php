<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\RateLimiter;
use ResellerBill\Services\Audit;
use ResellerBill\Services\CustomerAuth;
use ResellerBill\Services\Dunning;
use ResellerBill\Services\Invoicing;
use ResellerBill\Services\PayLink;
use ResellerBill\Services\PaymentProcessor;
use ResellerBill\Services\Provisioner;
use ResellerBill\Tests\DbTestCase;
use ResellerBill\Whm\WhmClient;

final class CustomerAccountTest extends DbTestCase
{
    private Db $db;

    private function auth(): CustomerAuth
    {
        return new CustomerAuth($this->db, new RateLimiter($this->db), new Audit($this->db));
    }

    private function client(string $email = 'ada@example.com'): int
    {
        return $this->db->insert("INSERT INTO clients (email, name) VALUES (?, 'Ada')", [$email]);
    }

    public function testPasswordWorksOnlyAfterTheEmailIsConfirmedWithALink(): void
    {
        $this->db = $this->freshDb();
        $id = $this->client();
        $a = $this->auth();
        $this->assertTrue(str_contains($a->setPassword($id, 'correct horse battery', 'correct horse battery', '', false, '1.1.1.1'), 'Confirm your email'), 'cannot set before confirming');
        $a->markVerified($id);
        $this->assertSame('', $a->setPassword($id, 'correct horse battery', 'correct horse battery', '', false, '1.1.1.1'));
        $this->assertTrue($a->attempt('ADA@example.com ', 'correct horse battery', '1.1.1.1')['ok'], 'log in with password, email case-insensitive');
        $this->assertTrue(!$a->attempt('ada@example.com', 'wrong password here', '1.1.1.1')['ok']);
        $this->assertTrue(!$a->attempt('nobody@example.com', 'correct horse battery', '1.1.1.1')['ok'], 'unknown email gives the same failure');
        $this->assertSame($a->attempt('nobody@example.com', 'x', '2.2.2.2')['error'], $a->attempt('ada@example.com', 'x', '2.2.2.2')['error'], 'same message for both');
        // The stored value is a hash, never the password.
        $this->assertTrue(!str_contains((string) $this->db->value('SELECT password_hash FROM clients WHERE id = ?', [$id]), 'correct horse'));
    }

    public function testAnUnconfirmedOrInactiveAccountCannotUseItsPassword(): void
    {
        $this->db = $this->freshDb();
        $id = $this->client();
        $a = $this->auth();
        $a->markVerified($id);
        $a->setPassword($id, 'correct horse battery', 'correct horse battery', '', false, 'x');
        // The admin changes the email: password and confirmation are wiped, as the controller does.
        $this->db->run('UPDATE clients SET email = ?, password_hash = NULL, email_verified_at = NULL WHERE id = ?', ['new@example.com', $id]);
        $this->assertTrue(!$a->attempt('new@example.com', 'correct horse battery', 'y')['ok']);
        // A password that exists but whose email is unconfirmed still does not work.
        $this->db->run("UPDATE clients SET password_hash = ? WHERE id = ?", [password_hash('some long password', PASSWORD_DEFAULT), $id]);
        $this->assertTrue(!$a->attempt('new@example.com', 'some long password', 'y')['ok']);
        $a->markVerified($id);
        $this->assertTrue($a->attempt('new@example.com', 'some long password', 'y')['ok']);
        $this->db->run("UPDATE clients SET status = 'closed' WHERE id = ?", [$id]);
        $this->assertTrue(!$a->attempt('new@example.com', 'some long password', 'y2')['ok'], 'closed clients cannot log in');
    }

    public function testLoginIsThrottledEvenWithTheRightPassword(): void
    {
        $this->db = $this->freshDb();
        $id = $this->client();
        $a = $this->auth();
        $a->markVerified($id);
        $a->setPassword($id, 'correct horse battery', 'correct horse battery', '', false, 'x');
        for ($i = 0; $i < CustomerAuth::MAX_PER_EMAIL; $i++) {
            $a->attempt('ada@example.com', 'nope nope nope', '3.3.3.3');
        }
        $r = $a->attempt('ada@example.com', 'correct horse battery', '3.3.3.3');
        $this->assertTrue(!$r['ok'] && str_contains((string) $r['error'], 'Too many'));
    }

    public function testChangingAPasswordNeedsTheOldOneUnlessJustSignedInByEmailLink(): void
    {
        $this->db = $this->freshDb();
        $id = $this->client();
        $a = $this->auth();
        $a->markVerified($id);
        $a->setPassword($id, 'first long password', 'first long password', '', false, 'x');
        $this->assertTrue(str_contains($a->setPassword($id, 'second long password', 'second long password', 'wrong', false, 'x'), 'current password'));
        $this->assertSame('', $a->setPassword($id, 'second long password', 'second long password', 'first long password', false, 'x'));
        $this->assertSame('', $a->setPassword($id, 'third long password', 'third long password', '', true, 'x'), 'forgot password: fresh email link is enough');
        $this->assertTrue($a->attempt('ada@example.com', 'third long password', 'z')['ok']);
        $this->assertTrue(str_contains($a->setPassword($id, 'fourth long password', 'different one here', '', true, 'x'), 'do not match'));
    }

    public function testPasswordRules(): void
    {
        $this->assertTrue(CustomerAuth::passwordProblems('short') !== []);
        $this->assertTrue(CustomerAuth::passwordProblems('aaaaaaaaaaaa') !== [], 'repetitive');
        $this->assertTrue(CustomerAuth::passwordProblems('ada@example.com', 'ADA@example.com') !== [], 'not the email');
        $this->assertTrue(CustomerAuth::passwordProblems(str_repeat('ab1', 60)) !== [], 'too long');
        $this->assertSame([], CustomerAuth::passwordProblems('river-lamp-orange-42'));
    }

    public function testRegisterCreatesOnlyNewClientsAndLeavesExistingOnesAlone(): void
    {
        $this->db = $this->freshDb();
        $a = $this->auth();
        $this->assertTrue($a->register('  Bola   Ade ', 'BOLA@example.com'));
        $this->assertSame('Bola Ade', $this->db->value("SELECT name FROM clients WHERE email = 'bola@example.com'"));
        $a->register('Someone Else', 'bola@example.com');
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM clients'));
        $this->assertSame('Bola Ade', $this->db->value("SELECT name FROM clients WHERE email = 'bola@example.com'"), 'existing name untouched');
        $this->assertTrue(!$a->register('', 'x@example.com') && !$a->register('X', 'not-an-email'));
    }

    public function testPayLinkIsSignedPerInvoice(): void
    {
        $p = new PayLink('secret-one');
        $sig = $p->sign(7);
        $this->assertTrue($p->valid(7, $sig));
        $this->assertTrue(!$p->valid(8, $sig), 'another invoice');
        $this->assertTrue(!(new PayLink('secret-two'))->valid(7, $sig), 'another site');
        $this->assertTrue(!$p->valid(7, strtoupper($sig)) && !$p->valid(7, '') && !$p->valid(0, $sig));
        $this->assertSame('https://x.test/billing/pay/7/' . $sig, $p->url('https://x.test/billing/', 7));
    }

    private function processor(FakeGateway $gw): PaymentProcessor
    {
        $whm = new WhmClient('h.example.com', 'r', 'T', new PretendWhm());
        return new PaymentProcessor($this->db, new Invoicing($this->db), new Provisioner($this->db, fn() => $whm, 'Africa/Lagos', fn() => null, fn() => null), fn(string $n) => $gw, new Audit($this->db));
    }

    private function invoice(int $clientId, int $kobo, string $due = '2027-01-15', string $kind = 'manual'): int
    {
        return (new Invoicing($this->db))->create(['client_id' => $clientId, 'kind' => $kind, 'status' => 'sent', 'due_date' => $due, 'items' => [['description' => 'Hosting', 'qty' => 1, 'unit_kobo' => $kobo]]]);
    }

    public function testPayAllSettlesEveryUnpaidInvoiceFromOnePayment(): void
    {
        $this->db = $this->freshDb();
        $c = $this->client();
        $other = $this->client('other@example.com');
        $i1 = $this->invoice($c, 100000);
        $i2 = $this->invoice($c, 250000);
        $theirs = $this->invoice($other, 999900);
        $gw = new FakeGateway();
        $pay = $this->processor($gw);
        $ref = basename($pay->startBundleCheckout('paystack', $c, 'https://x/pay/return'));
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM payment_attempt_items'), 'only this client\'s invoices');
        $this->assertSame(350000, (int) $this->db->value('SELECT amount_kobo FROM payment_attempts'));
        $gw->amount = 350000;
        $this->assertSame('paid', $pay->confirm('paystack', $ref));
        $this->assertSame(['paid', 'paid', 'sent'], array_map(fn($id) => $this->db->value('SELECT status FROM invoices WHERE id = ?', [$id]), [$i1, $i2, $theirs]));
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM payments'));
        $this->assertSame('already_paid', $pay->confirm('paystack', $ref), 'confirming again changes nothing');
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM payments'));
    }

    public function testPayAllWithTheWrongAmountSettlesNothing(): void
    {
        $this->db = $this->freshDb();
        $c = $this->client();
        $i1 = $this->invoice($c, 100000);
        $i2 = $this->invoice($c, 250000);
        $gw = new FakeGateway();
        $pay = $this->processor($gw);
        $ref = basename($pay->startBundleCheckout('paystack', $c, 'https://x/pay/return'));
        $gw->amount = 100000; // paid only one invoice's worth
        $this->assertSame('amount_mismatch', $pay->confirm('paystack', $ref));
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM payments'));
        $this->expectException(\InvalidArgumentException::class, fn() => $pay->startBundleCheckout('paystack', $this->client('nobody@example.com'), 'https://x'), 'nothing to pay');
    }

    public function testPayAllFlagsAnInvoiceThatWasPaidAnotherWayMeanwhile(): void
    {
        $this->db = $this->freshDb();
        $c = $this->client();
        $i1 = $this->invoice($c, 100000);
        $i2 = $this->invoice($c, 250000);
        $gw = new FakeGateway();
        $pay = $this->processor($gw);
        $ref = basename($pay->startBundleCheckout('paystack', $c, 'https://x/pay/return'));
        (new Invoicing($this->db))->markPaid($i1, 'manual', 'bank-1');
        $gw->amount = 350000;
        $this->assertSame('paid', $pay->confirm('paystack', $ref));
        $this->assertSame('paid', $this->db->value('SELECT status FROM invoices WHERE id = ?', [$i2]));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'payment.paid_twice'"), 'the double payment is flagged for the admin');
    }

    public function testLateFeeIsAddedOnceToRenewalAndManualInvoicesOnly(): void
    {
        $this->db = $this->freshDb();
        $c = $this->client();
        $manual = $this->invoice($c, 1000000, '2027-01-01', 'manual');
        $order = $this->invoice($c, 1000000, '2027-01-01', 'order');
        $dun = new Dunning($this->db, fn() => null, null, fn() => '5');
        $dun->markOverdue('2027-02-01');
        $m = $this->db->one('SELECT status, total_kobo, late_fee_kobo FROM invoices WHERE id = ?', [$manual]);
        $this->assertSame(['overdue', 1050000, 50000], [$m['status'], (int) $m['total_kobo'], (int) $m['late_fee_kobo']]);
        $this->assertSame('Late fee (5%)', $this->db->value("SELECT description FROM invoice_items WHERE invoice_id = ? AND unit_kobo = 50000", [$manual]));
        $this->assertSame(1000000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$order]), 'first order invoice gets no fee');
        $dun->markOverdue('2027-02-02');
        $this->assertSame(1050000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$manual]), 'never twice');
    }

    public function testNoLateFeeWhenTheSettingIsEmptyOrZero(): void
    {
        $this->db = $this->freshDb();
        $c = $this->client();
        $a = $this->invoice($c, 1000000, '2027-01-01');
        (new Dunning($this->db, fn() => null, null, fn() => ''))->markOverdue('2027-02-01');
        $this->assertSame(1000000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$a]));
        $b = $this->invoice($c, 1000000, '2027-01-01');
        (new Dunning($this->db, fn() => null, null, fn() => '0'))->markOverdue('2027-02-01');
        $this->assertSame(1000000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$b]));
    }

    public function testPayingTheOldAmountJustBeforeTheFeeLandsStillSettlesTheInvoice(): void
    {
        $this->db = $this->freshDb();
        $c = $this->client();
        $i = $this->invoice($c, 1000000, '2027-01-01');
        $gw = new FakeGateway();
        $pay = $this->processor($gw);
        $ref = basename($pay->startCheckout('paystack', $i, 'https://x/pay/return')); // checkout opened at the old amount
        (new Dunning($this->db, fn() => null, null, fn() => '5'))->markOverdue('2027-02-01'); // fee lands
        $gw->amount = 1000000; // customer pays what the checkout asked for
        $this->assertSame('paid', $pay->confirm('paystack', $ref));
        $row = $this->db->one('SELECT status, total_kobo, late_fee_kobo FROM invoices WHERE id = ?', [$i]);
        $this->assertSame(['paid', 1000000, 0], [$row['status'], (int) $row['total_kobo'], (int) $row['late_fee_kobo']], 'fee waived, paid in full');
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM invoice_items WHERE description LIKE 'Late fee%'"));
    }
}
