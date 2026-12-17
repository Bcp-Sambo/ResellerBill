<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;
use ResellerBill\Core\RateLimiter;
use ResellerBill\Services\ClientServices;
use ResellerBill\Services\MagicLink;
use ResellerBill\Tests\DbTestCase;

final class PortalTest extends DbTestCase
{
    /** @return array{0:Db,1:MagicLink,2:\ArrayObject} */
    private function world(): array
    {
        $db = $this->freshDb();
        $db->run("INSERT INTO clients (email, name) VALUES ('a@x.com', 'Client A'), ('b@x.com', 'Client B')");
        $db->run("INSERT INTO clients (email, name, status) VALUES ('gone@x.com', 'Closed', 'closed')");
        $sent = new \ArrayObject();
        $link = new MagicLink($db, new RateLimiter($db), function (string $email, string $name, string $url) use ($sent): void {
            $sent[] = ['email' => $email, 'name' => $name, 'url' => $url];
        });
        return [$db, $link, $sent];
    }

    private function tokenFrom(\ArrayObject $sent): string
    {
        $m = [];
        preg_match('#token=([a-f0-9]{64})#', (string) $sent[count($sent) - 1]['url'], $m);
        return $m[1];
    }

    public function testMagicLinkWorksOnceAndOnlyTheHashIsStored(): void
    {
        [$db, $link, $sent] = $this->world();
        $link->request('A@X.com', '1.1.1.1', 'https://billing.test');
        $this->assertSame(1, count($sent));
        $this->assertTrue(str_starts_with($sent[0]['url'], 'https://billing.test/login/verify?token='));
        $token = $this->tokenFrom($sent);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM login_tokens WHERE token_hash = ?', [$token]), 'raw token not stored');
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM login_tokens WHERE token_hash = ?', [hash('sha256', $token)]));

        $this->assertTrue($link->isValid($token));
        $this->assertTrue($link->isValid($token), 'checking validity (GET) does not use it up');
        $id = $link->consume($token);
        $this->assertSame((int) $db->value("SELECT id FROM clients WHERE email = 'a@x.com'"), $id);
        $this->assertSame(null, $link->consume($token), 'second use fails');
        $this->assertTrue(!$link->isValid($token));
    }

    public function testMagicLinkExpiresAfterFifteenMinutes(): void
    {
        [$db, $link, $sent] = $this->world();
        $link->request('a@x.com', '1.1.1.1', 'https://billing.test');
        $token = $this->tokenFrom($sent);
        $row = $db->one('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), expires_at) AS s FROM login_tokens');
        $this->assertTrue((int) $row['s'] > 890 && (int) $row['s'] <= 900, 'expires in about 15 minutes');
        $db->run('UPDATE login_tokens SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND');
        $this->assertTrue(!$link->isValid($token));
        $this->assertSame(null, $link->consume($token));
    }

    public function testUnknownOrClosedEmailsGetNoTokenAndNoError(): void
    {
        [$db, $link, $sent] = $this->world();
        $link->request('nobody@x.com', '1.1.1.1', 'https://billing.test');
        $link->request('gone@x.com', '1.1.1.1', 'https://billing.test');
        $link->request('not-an-email', '1.1.1.1', 'https://billing.test');
        $this->assertSame(0, count($sent));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM login_tokens'));
    }

    public function testLinkRequestsAreRateLimitedPerEmailAndPerIp(): void
    {
        [$db, $link, $sent] = $this->world();
        for ($i = 0; $i < 8; $i++) {
            $link->request('a@x.com', '2.2.2.' . $i, 'https://billing.test');
        }
        $this->assertSame(MagicLink::MAX_PER_EMAIL, count($sent), 'per-email limit');
        $sent->exchangeArray([]);
        for ($i = 0; $i < 30; $i++) {
            $link->request($i % 2 ? 'b@x.com' : "u$i@x.com", '3.3.3.3', 'https://billing.test');
        }
        $this->assertTrue(count($sent) <= MagicLink::MAX_PER_IP, 'per-IP limit');
    }

    public function testMailFailureDoesNotBreakOrLeak(): void
    {
        $db = $this->freshDb();
        $db->run("INSERT INTO clients (email, name) VALUES ('a@x.com', 'A')");
        $link = new MagicLink($db, new RateLimiter($db), function (): void { throw new \RuntimeException('smtp down'); });
        $link->request('a@x.com', '1.1.1.1', 'https://billing.test');
        $this->assertTrue(true);
    }

    public function testClientCannotSeeOrOpenAnotherClientsService(): void
    {
        [$db] = $this->world();
        $a = (int) $db->value("SELECT id FROM clients WHERE email = 'a@x.com'");
        $b = (int) $db->value("SELECT id FROM clients WHERE email = 'b@x.com'");
        $pkg = $db->insert("INSERT INTO packages (whm_plan, name, disk_mb) VALUES ('Starter', 'Starter', 10240)");
        $ins = fn(int $client, string $dom, string $user, string $status) => $db->insert(
            'INSERT INTO services (client_id, package_id, domain, cpanel_user, status, next_due_date) VALUES (?, ?, ?, ?, ?, ?)',
            [$client, $pkg, $dom, $user, $status, '2027-01-01']
        );
        $sa = $ins($a, 'a.com', 'acct_a', 'active');
        $sb = $ins($b, 'b.com', 'acct_b', 'active');
        $sbSusp = $ins($b, 'b2.com', 'acct_b2', 'suspended');

        $svc = new ClientServices($db);
        $this->assertSame(['a.com'], array_column($svc->listFor($a), 'domain'));
        $this->assertSame(['b.com', 'b2.com'], array_column($svc->listFor($b), 'domain'));
        $this->assertSame(null, $svc->findFor($a, $sb), 'A cannot read B service by changing the id');
        $this->assertSame(null, $svc->openable($a, $sb), 'A cannot open B cPanel');
        $this->assertSame(null, $svc->openable($b, $sbSusp), 'suspended services cannot be opened');
        $this->assertSame('acct_a', $svc->openable($a, $sa)['cpanel_user']);
        $this->assertSame(null, $svc->openable($a, 999999), 'unknown id');
    }

    public function testServiceCardLabelsAndFilterGroups(): void
    {
        $today = '2026-12-17';
        $d = fn(array $s) => ClientServices::describe($s + ['next_due_date' => '2027-06-01'], $today);
        $this->assertSame(['Active', 'ok', 'active'], array_values($d(['status' => 'active'])));
        $this->assertSame('Due in 3 days', $d(['status' => 'active', 'next_due_date' => '2026-12-20'])['label']);
        $this->assertSame('Due today', $d(['status' => 'active', 'next_due_date' => '2026-12-17'])['label']);
        $this->assertSame('Overdue', $d(['status' => 'active', 'next_due_date' => '2026-12-10'])['label']);
        $this->assertSame('due', $d(['status' => 'active', 'next_due_date' => '2026-12-20'])['group']);
        $this->assertSame('Suspended', $d(['status' => 'suspended'])['label']);
        $this->assertSame(['Setting up', 'info', 'setup'], array_values($d(['status' => 'provisioning_failed'])), 'customers never see failure detail');
        $this->assertSame('setup', $d(['status' => 'pending'])['group']);
    }

    public function testDateHelpers(): void
    {
        $this->assertSame('20 Dec 2026', Format::date('2026-12-20'));
        $this->assertSame('', Format::date(null));
        $this->assertSame(3, Format::daysBetween('2026-12-17', '2026-12-20'));
        $this->assertSame(-7, Format::daysBetween('2026-12-17', '2026-12-10'));
    }
}
