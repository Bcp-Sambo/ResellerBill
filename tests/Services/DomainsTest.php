<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Crypto;
use ResellerBill\Core\Db;
use ResellerBill\Core\RateLimiter;
use ResellerBill\Domains\DomainBilling;
use ResellerBill\Domains\DomainName;
use ResellerBill\Domains\DomainReminders;
use ResellerBill\Domains\Domains;
use ResellerBill\Domains\ExpiryLookup;
use ResellerBill\Domains\Transport;
use ResellerBill\Models\Settings;
use ResellerBill\Services\Audit;
use ResellerBill\Services\CpanelPassword;
use ResellerBill\Services\Invoicing;
use ResellerBill\Tests\DbTestCase;
use ResellerBill\Whm\PostingHttp;
use ResellerBill\Whm\WhmClient;

/** Canned registry answers: no test touches the network. */
final class FakeRegistry implements Transport
{
    /** @var array<string,array{status:int,body:string}|\Throwable> domain => answer */
    public array $rdap = [];
    public string $whoisText = '';
    public bool $whoisDown = false;
    public array $asked = [];

    public function get(string $url): array
    {
        if ($url === ExpiryLookup::BOOTSTRAP_URL) {
            return ['status' => 200, 'body' => json_encode(['services' => [[['ng', 'com'], ['https://rdap.example/']]]])];
        }
        $name = substr($url, strrpos($url, '/') + 1);
        $this->asked[] = $name;
        $a = $this->rdap[$name] ?? ['status' => 404, 'body' => ''];
        if ($a instanceof \Throwable) {
            throw $a;
        }
        return $a;
    }

    public function whois(string $server, string $query): string
    {
        if ($this->whoisDown) {
            throw new \RuntimeException('port 43 blocked');
        }
        return $this->whoisText;
    }

    public static function record(string $expires, string $registrar = 'Test Registrar'): array
    {
        return ['status' => 200, 'body' => json_encode([
            'events' => [['eventAction' => 'registration', 'eventDate' => '2020-01-01T00:00:00Z'], ['eventAction' => 'expiration', 'eventDate' => $expires . 'T00:00:00Z']],
            'entities' => [['roles' => ['registrar'], 'vcardArray' => ['vcard', [['version', (object) [], 'text', '4.0'], ['fn', (object) [], 'text', $registrar]]]]],
        ])];
    }
}

final class PasswordHttp implements PostingHttp
{
    public array $posts = [];

    public function get(string $url, array $headers): array
    {
        return ['status' => 500, 'body' => ''];
    }

    public function post(string $url, array $headers, string $body): array
    {
        $this->posts[] = [$url, $body];
        return ['status' => 200, 'body' => json_encode(['metadata' => ['result' => 1]])];
    }
}

final class DomainsTest extends DbTestCase
{
    private Db $db;
    private Settings $settings;
    private FakeRegistry $net;
    private Domains $domains;
    private int $cid = 0;
    private int $pid = 0;

    private function setUpDomains(): void
    {
        $this->db = $this->freshDb();
        $this->settings = new Settings($this->db, new Crypto(Crypto::generateKey()));
        $this->net = new FakeRegistry();
        $cache = sys_get_temp_dir() . '/rb-rdap-' . bin2hex(random_bytes(4)) . '.json';
        $this->domains = new Domains($this->db, $this->settings, new ExpiryLookup($this->net, $cache, ['zz' => 'whois.zz'], 0.0));
        $this->cid = $this->db->insert('INSERT INTO clients (email, name) VALUES (?, ?)', ['ada@example.com', 'Ada']);
        $this->pid = $this->db->insert('INSERT INTO packages (whm_plan, name) VALUES (?, ?)', ['starter', 'Starter']);
    }

    private function service(string $domain, string $due = '2027-03-01', string $user = 'ada'): int
    {
        return $this->db->insert(
            "INSERT INTO services (client_id, package_id, domain, cpanel_user, cycle, price_kobo, status, next_due_date, source) VALUES (?, ?, ?, ?, 'yearly', 2400000, 'active', ?, 'imported')",
            [$this->cid, $this->pid, $domain, $user, $due]
        );
    }

    private function row(string $domain): ?array
    {
        return $this->db->one('SELECT * FROM domains WHERE domain = ?', [$domain]);
    }

    private function tracked(string $domain, string $expires, ?int $serviceId = null): int
    {
        return $this->db->insert("INSERT INTO domains (domain, client_id, service_id, expires_at, status) VALUES (?, ?, ?, ?, 'active')", [$domain, $this->cid, $serviceId, $expires]);
    }

    public function testNamesAreNormalised(): void
    {
        $this->assertSame('example.com', DomainName::normalise('https://WWW.Example.com/path'));
        $this->assertSame('xn--bcher-kva.de', DomainName::normalise('bücher.de'));
        foreach (['not a domain', 'localhost', '1.2.3.4', 'a@b.com', '-bad.com'] as $bad) {
            $this->assertSame(null, DomainName::normalise($bad), $bad);
        }
    }

    public function testRdapDateAndRegistrarAreRead(): void
    {
        $this->setUpDomains();
        $this->net->rdap['adaezestyle.ng'] = FakeRegistry::record('2027-02-03', 'Truehost Cloud');
        $r = $this->domains->lookup('adaezestyle.ng');
        $this->assertSame('registered', $r->status);
        $this->assertSame('2027-02-03', $r->expiresAt);
        $this->assertSame('Truehost Cloud', $r->registrar);
        $this->assertSame('unregistered', $this->domains->lookup('free-name.ng')->status);
    }

    public function testATimeoutNeverChangesAStoredDate(): void
    {
        $this->setUpDomains();
        $id = $this->tracked('slow.ng', '2027-05-05');
        $this->net->rdap['slow.ng'] = new \RuntimeException('timed out');
        $this->assertSame('unknown', $this->domains->refresh($id)->status);
        $d = $this->row('slow.ng');
        $this->assertSame('2027-05-05', $d['expires_at']);
        $this->assertSame('active', $d['status']);
        $this->assertSame(1, (int) $d['check_fail_count']);
        $this->net->rdap['slow.ng'] = ['status' => 503, 'body' => ''];
        $this->domains->refresh($id);
        $this->assertSame('2027-05-05', $this->row('slow.ng')['expires_at'], 'a server error is not "free"');
    }

    public function testWhoisParsingAndBlockedPort(): void
    {
        $this->setUpDomains();
        $this->assertSame('2027-02-03', ExpiryLookup::parseWhois('a.zz', "Domain Name: A.ZZ\nRegistry Expiry Date: 2027-02-03T00:00:00Z\n")->expiresAt);
        $this->assertSame('unknown', ExpiryLookup::parseWhois('a.zz', 'rubbish')->status);
        $this->net->whoisDown = true;
        $this->assertSame('unknown', $this->domains->lookup('a.zz')->status);
        $this->assertSame('1', $this->settings->get('whois_blocked'));
    }

    public function testWhoisIsTriedWhenRdapFails(): void
    {
        $this->setUpDomains();
        $net = new FakeRegistry();
        $net->rdap['down.ng'] = ['status' => 502, 'body' => ''];
        $net->whoisText = "Registry Expiry Date: 2027-06-01T00:00:00Z\n";
        $l = new ExpiryLookup($net, sys_get_temp_dir() . '/rb-rdap-' . bin2hex(random_bytes(4)) . '.json', ['ng' => 'whois.nic.net.ng'], 0.0);
        $this->assertSame('2027-06-01', $l->lookup('down.ng')->expiresAt);
    }

    public function testHostingAccountsAreTrackedOnce(): void
    {
        $this->setUpDomains();
        $this->service('WWW.Adaeze.ng');
        $this->assertSame(1, $this->domains->syncServices());
        $this->assertSame(0, $this->domains->syncServices());
        $this->assertSame('import', $this->row('adaeze.ng')['source']);
        $this->assertSame('adaeze.ng is already tracked.', $this->domains->track('adaeze.ng'));
    }

    public function testPriceUsesOwnThenLongestExtension(): void
    {
        $prices = ['ng' => 2800000, 'com.ng' => 850000];
        $this->assertSame(850000, Domains::priceFor(['domain' => 'x.com.ng', 'renewal_price_kobo' => null], $prices));
        $this->assertSame(100, Domains::priceFor(['domain' => 'x.ng', 'renewal_price_kobo' => 100], $prices));
        $this->assertSame(null, Domains::priceFor(['domain' => 'x.org', 'renewal_price_kobo' => null], $prices));
    }

    public function testRenewalInvoiceCarriesTheDomainOnce(): void
    {
        $this->setUpDomains();
        $sid = $this->service('adaeze.ng', '2027-03-01');
        $this->tracked('adaeze.ng', '2027-03-10', $sid);
        $this->domains->setExtensionPrice('ng', 2800000, false, null);
        $invoicing = new Invoicing($this->db);
        $svc = $this->db->one("SELECT s.*, 'Starter' AS package_name FROM services s WHERE id = ?", [$sid]);
        $inv = $invoicing->createRenewal($svc);
        $this->assertSame(5200000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$inv]));
        // A later month within 30 days of the same expiry must not bill the domain again.
        $this->db->run("UPDATE services SET next_due_date = '2027-04-01' WHERE id = ?", [$sid]);
        $second = $invoicing->createRenewal($this->db->one('SELECT * FROM services WHERE id = ?', [$sid]));
        $this->assertSame(2400000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$second]));
        // Changing the price later leaves the invoice alone.
        $this->domains->setExtensionPrice('ng', 9900000, false, null);
        $this->assertSame(5200000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$inv]));
    }

    public function testClientManagedAndUnpricedDomainsAreNotBilled(): void
    {
        $this->setUpDomains();
        $sid = $this->service('own.ng');
        $id = $this->tracked('own.ng', '2027-03-05', $sid);
        $billing = new DomainBilling($this->db);
        $this->assertSame([], $billing->linesForRenewal($sid, '2027-03-01'), 'no price');
        $this->assertSame(['own.ng'], $this->db->all('SELECT domain FROM domains WHERE renewal_price_kobo IS NULL') ? ['own.ng'] : []);
        $this->db->run("UPDATE domains SET renewal_price_kobo = 500000, managed_by = 'client' WHERE id = ?", [$id]);
        $this->assertSame([], $billing->linesForRenewal($sid, '2027-03-01'), 'client manages it');
        $svc = $this->db->one('SELECT * FROM services WHERE id = ?', [$sid]);
        $this->assertSame(2400000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [(new Invoicing($this->db))->createRenewal($svc)]), 'hosting is still invoiced');
    }

    public function testDomainBringsTheHostingForwardSoBothAreOnOneInvoice(): void
    {
        $this->setUpDomains();
        $sid = $this->service('far.ng', '2027-11-01');
        $this->tracked('far.ng', '2027-02-01', $sid);
        $this->domains->setExtensionPrice('ng', 2800000, false, null);
        $billing = new DomainBilling($this->db);
        $sent = [];
        $notify = function (int $id) use (&$sent): void { $sent[] = $id; };
        $this->assertSame('domain invoices created: 0', $billing->run('2026-11-01', new Invoicing($this->db), $notify), 'more than 60 days away');
        $this->assertSame('domain invoices created: 1', $billing->run('2026-12-20', new Invoicing($this->db), $notify));
        $this->assertSame('domain invoices created: 0', $billing->run('2026-12-21', new Invoicing($this->db), $notify));
        $inv = $this->db->one('SELECT * FROM invoices WHERE id = ?', [$sent[0]]);
        $this->assertSame('renewal', $inv['kind']);
        $this->assertSame(5200000, (int) $inv['total_kobo']);
        $this->assertSame('2027-02-01', $inv['due_date'], 'payable before the domain expires');
        $this->assertSame('2027-11-01', $inv['renewal_for']);
        $periods = $this->db->all('SELECT period_start, period_end FROM invoice_items WHERE invoice_id = ? ORDER BY id', [$inv['id']]);
        $this->assertSame(['period_start' => '2027-11-01', 'period_end' => '2028-10-31'], $periods[0]);
        $this->assertSame(['period_start' => '2027-02-01', 'period_end' => '2028-01-31'], $periods[1]);
    }

    public function testDomainWithNoHostingToBillGoesAlone(): void
    {
        $this->setUpDomains();
        $sid = $this->service('free.ng', '2027-11-01');
        $this->db->run('UPDATE services SET price_kobo = 0 WHERE id = ?', [$sid]);
        $this->tracked('free.ng', '2027-02-01', $sid);
        $this->domains->setExtensionPrice('ng', 2800000, false, null);
        (new DomainBilling($this->db))->run('2026-12-20', new Invoicing($this->db), function (int $id): void {});
        $inv = $this->db->one('SELECT * FROM invoices');
        $this->assertSame('domain', $inv['kind']);
        $this->assertSame(null, $inv['service_id'], 'an unpaid domain never suspends hosting');
    }

    public function testASecondDomainCanBeAddedToAnAccountAndMoved(): void
    {
        $this->setUpDomains();
        $sid = $this->service('main.ng');
        $this->assertSame('', $this->domains->attach('Extra.com.ng', $sid)['error']);
        $this->domains->syncServices();
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM domains WHERE service_id = ?', [$sid]));
        $other = $this->service('second.ng', '2027-03-01', 'second');
        $this->domains->attach('extra.com.ng', $other);
        $this->assertSame($other, (int) $this->row('extra.com.ng')['service_id']);
    }

    public function testACancelledInvoiceCanBeRaisedAgain(): void
    {
        $this->setUpDomains();
        $sid = $this->service('again.ng', '2027-03-01');
        $this->tracked('again.ng', '2027-03-05', $sid);
        $this->domains->setExtensionPrice('ng', 2800000, false, null);
        $invoicing = new Invoicing($this->db);
        $svc = $this->db->one('SELECT * FROM services WHERE id = ?', [$sid]);
        $first = $invoicing->createRenewal($svc);
        $this->assertSame(true, $invoicing->cancel($first));
        $this->assertSame(null, $this->row('again.ng')['billed_for_expiry']);
        $second = $invoicing->createRenewal($svc);
        $this->assertSame(5200000, (int) $this->db->value('SELECT total_kobo FROM invoices WHERE id = ?', [$second]));
        $invoicing->markPaid($second, 'manual', 'ref-1');
        $this->assertSame(false, $invoicing->cancel($second), 'a paid invoice stays');
    }

    public function testReminderGoesOncePerStepAndAgainAfterRenewal(): void
    {
        $this->setUpDomains();
        $id = $this->tracked('rem.ng', '2027-01-20');
        $client = [];
        $admin = [];
        $reminders = new DomainReminders($this->db, $this->settings, function (array $d, int $left) use (&$client): void { $client[] = $left; }, function (array $list, int $step) use (&$admin): void { $admin[] = $step; });
        $reminders->run('2026-12-21'); // 30 days
        $reminders->run('2026-12-21');
        $this->assertSame([30], $client);
        $this->assertSame([30], $admin);
        $reminders->run('2026-12-22');
        $this->assertSame([30], $client, 'no second 30-day email');
        $this->db->run("UPDATE domains SET expires_at = '2028-01-20' WHERE id = ?", [$id]);
        $reminders->run('2027-12-21');
        $this->assertSame([30, 30], $client, 'a new term starts again');
    }

    public function testMarkRenewedKeepsAnUnchangedDate(): void
    {
        $this->setUpDomains();
        $id = $this->tracked('same.ng', '2027-01-01');
        $this->net->rdap['same.ng'] = FakeRegistry::record('2027-01-01');
        $this->assertSame(false, $this->domains->markRenewed($id)['moved']);
        $this->assertSame('2027-01-01', $this->row('same.ng')['expires_at']);
        $this->net->rdap['same.ng'] = FakeRegistry::record('2028-01-01');
        $this->assertSame(true, $this->domains->markRenewed($id)['moved']);
        $this->assertSame('2028-01-01', $this->row('same.ng')['expires_at']);
    }

    public function testCsvCellsCannotBecomeFormulas(): void
    {
        $this->assertSame("'=1+1", Domains::csvCell('=1+1'));
        $this->assertSame("'@x", Domains::csvCell('@x'));
        $this->assertSame('example.com', Domains::csvCell('example.com'));
    }

    public function testCustomerPasswordGoesInTheBodyOnlyAndIsRateLimited(): void
    {
        $this->setUpDomains();
        $sid = $this->service('pw.ng', '2027-03-01', 'pwuser');
        $http = new PasswordHttp();
        $change = new CpanelPassword($this->db, new RateLimiter($this->db), new Audit($this->db), new WhmClient('h.example', 'u', 't', $http));
        $secret = 'Very-Long-Secret-91';
        $this->assertSame('Service not found.', $change->change($this->cid + 999, $sid, $secret, $secret, '1.1.1.1'));
        $this->assertSame('Use at least 12 characters.', $change->change($this->cid, $sid, 'Short-pw-11', 'Short-pw-11', '1.1.1.1'));
        $this->assertSame([], $http->posts);
        $this->assertSame('', $change->change($this->cid, $sid, $secret, $secret, '1.1.1.1'));
        $this->assertTrue(str_contains($http->posts[0][1], 'password=' . $secret), 'in the body');
        $this->assertTrue(!str_contains($http->posts[0][0], 'Secret') && !str_contains($http->posts[0][0], '?'), 'not in the address');
        $log = implode("\n", array_map('json_encode', $this->db->all('SELECT * FROM audit_log')));
        $this->assertTrue(!str_contains($log, $secret), 'not in the audit log');
        for ($i = 0; $i < 3; $i++) {
            $change->change($this->cid, $sid, $secret, $secret, '1.1.1.1');
        }
        $this->assertSame('Too many attempts. Please wait an hour.', $change->change($this->cid, $sid, $secret, $secret, '1.1.1.1'), 'sixth in an hour');
    }
}
