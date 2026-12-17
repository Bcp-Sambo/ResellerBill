<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Db;
use ResellerBill\Gateways\Gateway;
use ResellerBill\Gateways\GatewayException;
use ResellerBill\Gateways\GatewayHttp;
use ResellerBill\Gateways\Paystack;
use ResellerBill\Services\Audit;
use ResellerBill\Services\Invoicing;
use ResellerBill\Services\Orders;
use ResellerBill\Services\PaymentProcessor;
use ResellerBill\Services\Provisioner;
use ResellerBill\Services\SettingsValidator;
use ResellerBill\Tests\DbTestCase;
use ResellerBill\Whm\Http;
use ResellerBill\Whm\WhmClient;
use ResellerBill\Whm\WhmException;

/** A pretend WHM server: remembers accounts, can fail or time out on createacct. */
final class PretendWhm implements Http
{
    public array $accounts = [];
    public int $createCalls = 0;
    public int $failNext = 0;
    public bool $timeoutAfterCreate = false;

    public function get(string $url, array $headers): array
    {
        preg_match('#/json-api/(\w+)\?(.*)$#', $url, $m);
        parse_str($m[2] ?? '', $q);
        $ok = fn(array $data = []) => ['status' => 200, 'body' => json_encode(['metadata' => ['result' => 1], 'data' => $data])];
        switch ($m[1] ?? '') {
            case 'accountsummary':
                $a = $this->accounts[$q['user']] ?? null;
                if ($a === null) {
                    return ['status' => 200, 'body' => json_encode(['metadata' => ['result' => 0, 'reason' => 'Account does not exist']])];
                }
                return $ok(['acct' => [['user' => $q['user'], 'domain' => $a, 'plan' => 'Starter', 'suspended' => 0]]]);
            case 'createacct':
                $this->createCalls++;
                if ($this->failNext > 0) {
                    $this->failNext--;
                    return ['status' => 200, 'body' => json_encode(['metadata' => ['result' => 0, 'reason' => 'Disk quota exceeded on server']])];
                }
                $this->accounts[$q['username']] = $q['domain'];
                if ($this->timeoutAfterCreate) {
                    $this->timeoutAfterCreate = false;
                    throw new WhmException('Connection failed: timed out');
                }
                return $ok();
        }
        return ['status' => 404, 'body' => '{}'];
    }
}

final class FakeGateway implements Gateway
{
    public bool $paid = true;
    public int $amount = 0;
    public string $currency = 'NGN';
    public bool $unreachable = false;
    public int $verifyCalls = 0;
    public function name(): string { return 'paystack'; }
    public function initialize(string $reference, int $amountKobo, string $email, string $callbackUrl): string { return 'https://checkout.example/' . $reference; }
    public function verify(string $reference): array
    {
        $this->verifyCalls++;
        if ($this->unreachable) {
            throw new GatewayException('network down');
        }
        return ['paid' => $this->paid, 'amount_kobo' => $this->amount, 'currency' => $this->currency, 'reference' => $reference, 'raw' => '{"fake":true}'];
    }
    public function validSignature(string $rawBody, string $signature): bool { return $signature === 'good'; }
    public function parseWebhook(string $rawBody): ?array
    {
        $j = json_decode($rawBody, true);
        return isset($j['event'], $j['data']['reference']) ? ['event' => $j['event'], 'reference' => $j['data']['reference']] : null;
    }
}

final class ScriptedGatewayHttp implements GatewayHttp
{
    public array $calls = [];
    public function __construct(private array $responses) {}
    public function request(string $method, string $url, array $headers, ?string $body = null): array
    {
        $this->calls[] = compact('method', 'url', 'headers', 'body');
        return array_shift($this->responses) ?? ['status' => 500, 'body' => '{}'];
    }
}

final class PaymentsTest extends DbTestCase
{
    private Db $db;
    private PretendWhm $whmHttp;
    private FakeGateway $gw;
    private PaymentProcessor $pay;
    private Provisioner $prov;
    private array $completed = [];
    private array $failed = [];
    private int $cid = 0;
    private int $pid = 0;
    private int $hid = 0;

    private function setUpAll(): void
    {
        $this->db = $this->freshDb();
        $this->whmHttp = new PretendWhm();
        $this->gw = new FakeGateway();
        $this->completed = $this->failed = [];
        $whm = new WhmClient('h.example.com', 'r', 'TOKEN', $this->whmHttp);
        $this->prov = new Provisioner($this->db, fn() => $whm, 'Africa/Lagos', function (int $id): void { $this->completed[] = $id; }, function (int $id): void { $this->failed[] = $id; });
        $this->pay = new PaymentProcessor($this->db, new Invoicing($this->db), $this->prov, fn(string $n) => $n === 'paystack' ? $this->gw : null, new Audit($this->db));
        $this->cid = $this->db->insert("INSERT INTO clients (email, name) VALUES ('ada@example.com', 'Ada')");
        $this->pid = $this->db->insert("INSERT INTO packages (whm_plan, name, price_monthly_kobo, price_yearly_kobo, orderable) VALUES ('Starter', 'Starter', 250000, 2400000, 1)");
        $this->hid = $this->db->insert("INSERT INTO packages (whm_plan, name, price_monthly_kobo, price_yearly_kobo, orderable) VALUES ('Hidden', 'Hidden', 100, 1200, 0)");
    }

    /** @return array{order:int, invoice:int, ref:string} an unpaid order with a checkout already started */
    private function orderWithCheckout(string $domain = 'adaezestyle.ng'): array
    {
        $made = (new Orders($this->db, new Invoicing($this->db)))->create($this->cid, $this->pid, $domain, 'monthly');
        $url = $this->pay->startCheckout('paystack', $made['invoice_id'], 'https://x/pay/return');
        $ref = basename($url);
        $this->gw->amount = 250000;
        return ['order' => $made['order_id'], 'invoice' => $made['invoice_id'], 'ref' => $ref];
    }

    private function hook(string $ref, string $sig = 'good'): array
    {
        return $this->pay->handleWebhook('paystack', json_encode(['event' => 'charge.success', 'data' => ['reference' => $ref]]), $sig);
    }

    public function testReplayingTheSameWebhookFiveTimesCreatesOneAccount(): void
    {
        $this->setUpAll();
        $o = $this->orderWithCheckout();
        $results = [];
        for ($i = 0; $i < 5; $i++) {
            $results[] = $this->hook($o['ref']);
        }
        $this->assertSame(['paid', 'duplicate', 'duplicate', 'duplicate', 'duplicate'], array_column($results, 'result'));
        $this->assertSame([200], array_values(array_unique(array_column($results, 'http'))));
        $this->assertSame(1, $this->whmHttp->createCalls, 'WHM createacct called once');
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM services'));
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM payments'));
        $this->assertSame('complete', $this->db->value('SELECT status FROM orders'));
        $this->assertSame('paid', $this->db->value('SELECT status FROM invoices'));
        $svc = $this->db->one('SELECT * FROM services');
        $this->assertSame('adaezest', $svc['cpanel_user']);
        $this->assertSame('ordered', $svc['source']);
        $this->assertSame('active', $svc['status']);
        $this->assertSame(250000, (int) $svc['price_kobo']);
        $this->assertSame([$o['order']], $this->completed);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM webhook_events'));
    }

    public function testEvenWithoutTheWebhookGuardTheProvisionerNeverMakesTwoAccounts(): void
    {
        $this->setUpAll();
        $o = $this->orderWithCheckout();
        $this->pay->confirm('paystack', $o['ref']);
        $this->assertSame('skipped', $this->prov->run($o['order']));
        $this->assertSame('skipped', $this->prov->run($o['order']));
        $this->assertSame(1, $this->whmHttp->createCalls);
    }

    public function testAmountMismatchDoesNotProvisionAndIsFlagged(): void
    {
        $this->setUpAll();
        $o = $this->orderWithCheckout();
        $this->gw->amount = 100; // customer somehow paid less
        $res = $this->hook($o['ref']);
        $this->assertSame('amount_mismatch', $res['result']);
        $this->assertSame(0, $this->whmHttp->createCalls);
        $this->assertSame('sent', $this->db->value('SELECT status FROM invoices'));
        $this->assertSame('pending_payment', $this->db->value('SELECT status FROM orders'));
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM payments'));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'payment.amount_mismatch'"));
        $this->gw->amount = 250000;
        $this->gw->currency = 'USD';
        $this->assertSame('amount_mismatch', $this->pay->confirm('paystack', $o['ref']), 'wrong currency is a mismatch too');
    }

    public function testBadSignatureIsRejectedAndNothingIsRecorded(): void
    {
        $this->setUpAll();
        $o = $this->orderWithCheckout();
        $this->assertSame(401, $this->hook($o['ref'], 'forged')['http']);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM webhook_events'));
        $this->assertSame(0, $this->gw->verifyCalls);
        $this->assertSame(404, $this->pay->handleWebhook('flutterwave', '{}', 'good')['http'], 'gateway not set up');
    }

    public function testUnknownReferenceAndOtherEventsAreIgnoredSafely(): void
    {
        $this->setUpAll();
        $this->assertSame('unknown_reference', $this->hook('RB-999-nothing')['result']);
        $other = $this->pay->handleWebhook('paystack', json_encode(['event' => 'transfer.success', 'data' => ['reference' => 'x']]), 'good');
        $this->assertSame('ignored', $other['result']);
        $this->assertSame(0, $this->whmHttp->createCalls);
    }

    public function testProviderOutageMakesTheWebhookRetryableNotLost(): void
    {
        $this->setUpAll();
        $o = $this->orderWithCheckout();
        $this->gw->unreachable = true;
        $this->assertSame(500, $this->hook($o['ref'])['http'], 'provider retries later');
        $this->assertSame(0, $this->whmHttp->createCalls);
        $this->gw->unreachable = false;
        $this->assertSame('paid', $this->hook($o['ref'])['result'], 'the retry is processed');
        $this->assertSame(1, $this->whmHttp->createCalls);
    }

    public function testFailedCreateAcctIsShownAndSucceedsOnRetry(): void
    {
        $this->setUpAll();
        $o = $this->orderWithCheckout();
        $this->whmHttp->failNext = 1;
        $this->assertSame('paid', $this->hook($o['ref'])['result'], 'the payment itself is recorded');
        $order = $this->db->one('SELECT * FROM orders');
        $this->assertSame('failed', $order['status']);
        $this->assertSame(1, (int) $order['provision_attempts']);
        $this->assertTrue(str_contains((string) $order['last_error'], 'Disk quota'));
        $this->assertTrue($order['next_retry_at'] !== null, 'automatic retry scheduled');
        $this->assertSame('paid', $this->db->value('SELECT status FROM invoices'));
        $this->assertSame([$o['order']], $this->failed);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM services'));

        $this->assertSame(0, $this->prov->runDue(), 'not due yet, backoff respected');
        $this->db->run("UPDATE orders SET next_retry_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE");
        $this->assertSame(1, $this->prov->runDue());
        $this->assertSame('complete', $this->db->value('SELECT status FROM orders'));
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM services'));
        $this->assertSame(2, $this->whmHttp->createCalls);
    }

    public function testAdminRetryWorksAfterAutomaticRetriesAreUsedUp(): void
    {
        $this->setUpAll();
        $o = $this->orderWithCheckout();
        $this->whmHttp->failNext = 99;
        $this->hook($o['ref']);
        for ($i = 0; $i < 3; $i++) {
            $this->db->run("UPDATE orders SET next_retry_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE status = 'failed'");
            $this->prov->runDue();
        }
        $order = $this->db->one('SELECT * FROM orders');
        $this->assertSame('failed', $order['status']);
        $this->assertSame(Provisioner::MAX_AUTO_ATTEMPTS, (int) $order['provision_attempts'], 'automatic tries stop at the limit');
        $this->assertSame(null, $order['next_retry_at']);
        $this->whmHttp->failNext = 0;
        $this->assertSame('complete', $this->prov->run($o['order']), 'the admin Retry button still works');
    }

    public function testRetryAdoptsAnAccountCreatedBeforeATimeout(): void
    {
        $this->setUpAll();
        $o = $this->orderWithCheckout('shopzone.com');
        $this->whmHttp->timeoutAfterCreate = true;
        $this->hook($o['ref']);
        $this->assertSame('failed', $this->db->value('SELECT status FROM orders'));
        $this->assertSame(1, $this->whmHttp->createCalls);
        $this->assertSame('complete', $this->prov->run($o['order']));
        $this->assertSame(1, $this->whmHttp->createCalls, 'adopted, createacct not called again');
        $this->assertSame('shopzone', $this->db->value('SELECT cpanel_user FROM services'));
    }

    public function testExistingUsernameOwnedByAnotherDomainGetsADifferentName(): void
    {
        $this->setUpAll();
        $this->whmHttp->accounts['adaezest'] = 'someone-else.com';
        $o = $this->orderWithCheckout();
        $this->hook($o['ref']);
        $this->assertSame('adaezes1', $this->db->value('SELECT cpanel_user FROM services'));
    }

    public function testWhmNotConfiguredFailsCleanlyForTheAdminToFix(): void
    {
        $this->setUpAll();
        $prov = new Provisioner($this->db, fn() => null, 'Africa/Lagos', null, function (int $id): void { $this->failed[] = $id; });
        $made = (new Orders($this->db, new Invoicing($this->db)))->create($this->cid, $this->pid, 'nowhm.com', 'monthly');
        (new Invoicing($this->db))->markPaid($made['invoice_id'], 'manual', 'MAN-1');
        $this->assertSame('failed', $prov->run($made['order_id']));
        $this->assertTrue(str_contains((string) $this->db->value('SELECT last_error FROM orders'), 'WHM is not set up'));
    }

    public function testPaidTwiceIsFlaggedAndDoesNotProvisionAgain(): void
    {
        $this->setUpAll();
        $o = $this->orderWithCheckout();
        $this->pay->settle($o['invoice'], 'manual', 'MAN-1'); // admin marked it paid after a bank transfer
        $this->assertSame(1, $this->whmHttp->createCalls);
        $this->assertSame('already_paid', $this->pay->confirm('paystack', $o['ref']));
        $this->assertSame(1, $this->whmHttp->createCalls);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'payment.paid_twice'"));
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM services'));
    }

    public function testManualMarkPaidOnAnOrderInvoiceProvisionsLikeAGatewayPayment(): void
    {
        $this->setUpAll();
        $made = (new Orders($this->db, new Invoicing($this->db)))->create($this->cid, $this->pid, 'bank.ng', 'yearly');
        $this->assertSame('pending_payment', $this->db->value('SELECT status FROM orders'));
        $res = $this->pay->settle($made['invoice_id'], 'manual', 'MAN-INV-1');
        $this->assertSame('paid', $res['reason']);
        $svc = $this->db->one('SELECT * FROM services');
        $this->assertSame('yearly', $svc['cycle']);
        $this->assertSame(2400000, (int) $svc['price_kobo']);
        $this->assertSame((int) $svc['id'], (int) $this->db->value('SELECT service_id FROM invoices'));
        $this->assertSame('complete', $this->db->value('SELECT status FROM orders'));
    }

    public function testOrderPriceComesFromTheDatabaseAndBadInputIsRejected(): void
    {
        $this->setUpAll();
        $orders = new Orders($this->db, new Invoicing($this->db));
        $made = $orders->create($this->cid, $this->pid, 'https://WWW.Example.COM/path', 'yearly');
        $this->assertSame(2400000, (int) $this->db->value('SELECT amount_kobo FROM orders WHERE id = ?', [$made['order_id']]));
        $this->assertSame('example.com', $this->db->value('SELECT domain FROM orders WHERE id = ?', [$made['order_id']]));
        $this->assertSame(2400000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$made['invoice_id']]));
        $this->assertSame('order', $this->db->value('SELECT kind FROM invoices WHERE id = ?', [$made['invoice_id']]));
        $this->expectException(\InvalidArgumentException::class, fn() => $orders->create($this->cid, $this->hid, 'a.com', 'monthly'), 'not available'); // not orderable
        $this->expectException(\InvalidArgumentException::class, fn() => $orders->create($this->cid, $this->pid, 'not a domain', 'monthly'), 'valid domain');
        $this->expectException(\InvalidArgumentException::class, fn() => $orders->create($this->cid, $this->pid, 'a.com', 'weekly'), 'monthly or yearly');
        $this->expectException(\InvalidArgumentException::class, fn() => $orders->create($this->cid, 999999, 'a.com', 'monthly'), 'not available');
        $this->db->run("INSERT INTO services (client_id, package_id, domain, cpanel_user, status) VALUES ({$this->cid}, {$this->pid}, 'taken.com', 'taken', 'active')");
        $this->expectException(\InvalidArgumentException::class, fn() => $orders->create($this->cid, $this->pid, 'taken.com', 'monthly'), 'already has hosting');
    }

    public function testDomainAndUsernameRules(): void
    {
        $this->assertSame('shop.co.uk', Orders::cleanDomain(' Shop.CO.uk '));
        $this->assertSame(null, Orders::cleanDomain('nodot'));
        $this->assertSame(null, Orders::cleanDomain('bad_domain.com'));
        $this->assertSame(null, Orders::cleanDomain('-bad.com'));
        $this->assertSame(null, Orders::cleanDomain("evil.com\nBcc: x"));
        $first = iterator_to_array((function () { foreach (Provisioner::usernameCandidates('123-my-long-business.com') as $c) { yield $c; } })(), false);
        $this->assertSame('mylongbu', $first[0], 'letters/digits only, starts with a letter, 8 chars');
        $this->assertSame('mylongb1', $first[1]);
        $this->assertSame('site', iterator_to_array(Provisioner::usernameCandidates('1234.com'), false)[0] === 'com' ? 'site' : 'x', 'digits stripped from the front');
        foreach ($first as $c) {
            $this->assertTrue(strlen($c) <= 8 && preg_match('/^[a-z][a-z0-9]*$/', $c) === 1, "valid username: $c");
        }
    }

    public function testPaystackSignatureInitializeAndVerify(): void
    {
        $http = new ScriptedGatewayHttp([
            ['status' => 200, 'body' => json_encode(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc']])],
            ['status' => 200, 'body' => json_encode(['status' => true, 'data' => ['status' => 'success', 'amount' => 250000, 'currency' => 'NGN', 'reference' => 'R1']])],
            ['status' => 200, 'body' => json_encode(['status' => true, 'data' => ['status' => 'abandoned', 'amount' => 250000, 'currency' => 'NGN', 'reference' => 'R2']])],
            ['status' => 401, 'body' => json_encode(['status' => false, 'message' => 'Invalid key'])],
        ]);
        $ps = new Paystack('sk_test_abcdef123456', $http);
        $this->assertSame('https://checkout.paystack.com/abc', $ps->initialize('R1', 250000, 'a@x.com', 'https://x/pay/return'));
        $sent = json_decode($http->calls[0]['body'], true);
        $this->assertSame(250000, $sent['amount']);
        $this->assertSame('NGN', $sent['currency']);
        $this->assertSame('R1', $sent['reference']);
        $this->assertTrue(in_array('Authorization: Bearer sk_test_abcdef123456', $http->calls[0]['headers'], true));
        $this->assertTrue($ps->verify('R1')['paid']);
        $this->assertSame(250000, $ps->verify('R2')['amount_kobo'] ?? 0);
        $this->expectException(GatewayException::class, fn() => $ps->ping(), 'rejected the secret key');

        $body = '{"event":"charge.success","data":{"reference":"R1"}}';
        $sig = hash_hmac('sha512', $body, 'sk_test_abcdef123456');
        $this->assertTrue($ps->validSignature($body, $sig));
        $this->assertTrue(!$ps->validSignature($body . ' ', $sig), 'body changed by one byte');
        $this->assertTrue(!$ps->validSignature($body, ''));
        $this->assertTrue(!$ps->validSignature($body, 'x'));
        $this->assertSame(['event' => 'charge.success', 'reference' => 'R1'], $ps->parseWebhook($body));
        $this->assertSame(null, $ps->parseWebhook('not json'));
    }

    public function testPaystackKeyFormatIsValidated(): void
    {
        $base = ['company_name' => 'Co', 'support_email' => 'a@b.com', 'timezone' => 'Africa/Lagos', 'grace_days' => '3', 'reminder_days' => '7,3,1'];
        $this->assertSame([], SettingsValidator::validate($base + ['paystack_secret_key' => 'sk_test_abcdef123456'])['errors']);
        $this->assertTrue(isset(SettingsValidator::validate($base + ['paystack_secret_key' => 'pk_test_abcdef123456'])['errors']['paystack_secret_key']));
        $this->assertSame([], SettingsValidator::validate($base + ['paystack_secret_key' => ''])['errors'], 'blank keeps the saved key');
    }
}
