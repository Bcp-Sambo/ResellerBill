<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Whm;

use ResellerBill\Tests\TestCase;
use ResellerBill\Whm\Http;
use ResellerBill\Whm\WhmClient;
use ResellerBill\Whm\WhmException;

final class FakeHttp implements Http
{
    public array $calls = [];
    public function __construct(private int $status, private string $body) {}
    public function get(string $url, array $headers): array
    {
        $this->calls[] = ['url' => $url, 'headers' => $headers];
        return ['status' => $this->status, 'body' => $this->body];
    }
}

final class WhmClientTest extends TestCase
{
    private function client(FakeHttp $http): WhmClient
    {
        return new WhmClient('host.example.com', 'reseller1', 'TOKEN123', $http);
    }

    public function testListAccountsReturnsUserDomainEmailPlanSuspended(): void
    {
        $json = json_encode(['metadata' => ['result' => 1], 'data' => ['acct' => [
            ['user' => 'alice', 'domain' => 'alice.com', 'email' => 'a@x.com', 'plan' => 'Starter', 'suspended' => 0, 'unix_startdate' => 1700000000],
            ['user' => 'bob', 'domain' => 'bob.ng', 'email' => '*unknown*', 'plan' => 'Pro', 'suspended' => 1],
        ]]]);
        $http = new FakeHttp(200, $json);
        $rows = $this->client($http)->listAccounts();
        $this->assertSame([
            ['user' => 'alice', 'domain' => 'alice.com', 'email' => 'a@x.com', 'plan' => 'Starter', 'suspended' => false, 'created' => 1700000000],
            ['user' => 'bob', 'domain' => 'bob.ng', 'email' => '', 'plan' => 'Pro', 'suspended' => true, 'created' => 0],
        ], $rows);
        $this->assertTrue(str_starts_with($http->calls[0]['url'], 'https://host.example.com:2087/json-api/listaccts?api.version=1'));
        $this->assertTrue(in_array('Authorization: whm reseller1:TOKEN123', $http->calls[0]['headers'], true));
    }

    public function testSuspendCallsSuspendacctWithUserAndReason(): void
    {
        $http = new FakeHttp(200, json_encode(['metadata' => ['result' => 1]]));
        $this->client($http)->suspend('alice', 'Overdue invoice');
        $url = $http->calls[0]['url'];
        $this->assertTrue(str_contains($url, '/json-api/suspendacct?'));
        $this->assertTrue(str_contains($url, 'user=alice'));
        $this->assertTrue(str_contains($url, 'reason=Overdue%20invoice'));
    }

    public function testUnsuspendCallsUnsuspendacct(): void
    {
        $http = new FakeHttp(200, json_encode(['metadata' => ['result' => 1]]));
        $this->client($http)->unsuspend('alice');
        $this->assertTrue(str_contains($http->calls[0]['url'], '/json-api/unsuspendacct?'));
    }

    public function testCreateUserSessionReturnsUrl(): void
    {
        $http = new FakeHttp(200, json_encode(['metadata' => ['result' => 1], 'data' => ['url' => 'https://host.example.com:2083/cpsess1/login/?session=abc']]));
        $url = $this->client($http)->createUserSession('alice');
        $this->assertSame('https://host.example.com:2083/cpsess1/login/?session=abc', $url);
        $this->assertTrue(str_contains($http->calls[0]['url'], 'service=cpaneld'));
    }

    public function testListPackagesNormalisesLimitsAndUnlimited(): void
    {
        $json = json_encode(['metadata' => ['result' => 1], 'data' => ['pkg' => [
            ['name' => 'Starter', 'QUOTA' => '1000', 'BWLIMIT' => 'unlimited', 'MAXPOP' => '10', 'MAXADDON' => 'unlimited'],
        ]]]);
        $http = new FakeHttp(200, $json);
        $this->assertSame([
            ['name' => 'Starter', 'disk_mb' => 1000, 'bandwidth_mb' => null, 'email_accounts' => 10, 'domains' => null],
        ], $this->client($http)->listPackages());
        $this->assertTrue(str_contains($http->calls[0]['url'], '/json-api/listpkgs?'));
    }

    public function testAccountSummaryReturnsAccountOrNull(): void
    {
        $found = new FakeHttp(200, json_encode(['metadata' => ['result' => 1], 'data' => ['acct' => [
            ['user' => 'alice', 'domain' => 'alice.com', 'plan' => 'Starter', 'suspended' => 0],
        ]]]));
        $this->assertSame(
            ['user' => 'alice', 'domain' => 'alice.com', 'plan' => 'Starter', 'suspended' => false],
            $this->client($found)->accountSummary('alice')
        );
        $this->assertTrue(str_contains($found->calls[0]['url'], '/json-api/accountsummary?'));
        $this->assertTrue(str_contains($found->calls[0]['url'], 'user=alice'));

        $none = new FakeHttp(200, json_encode(['metadata' => ['result' => 1], 'data' => ['acct' => []]]));
        $this->assertSame(null, $this->client($none)->accountSummary('ghost'));
    }

    public function testAccountSummaryTreatsDoesNotExistErrorAsNull(): void
    {
        $gone = new FakeHttp(200, json_encode(['metadata' => ['result' => 0, 'reason' => 'Account does not exist']]));
        $this->assertSame(null, $this->client($gone)->accountSummary('ghost'));

        $denied = new FakeHttp(200, json_encode(['metadata' => ['result' => 0, 'reason' => 'Access denied']]));
        $this->expectException(WhmException::class, fn() => $this->client($denied)->accountSummary('x'), 'Access denied');
    }

    public function testCreateAccountSendsRequiredParameters(): void
    {
        $http = new FakeHttp(200, json_encode(['metadata' => ['result' => 1]]));
        $this->client($http)->createAccount('alice', 'alice.com', 'p@ss word', 'Starter', 'a@x.com');
        $url = $http->calls[0]['url'];
        $this->assertTrue(str_contains($url, '/json-api/createacct?'));
        foreach (['username=alice', 'domain=alice.com', 'password=p%40ss%20word', 'plan=Starter', 'contactemail=a%40x.com'] as $part) {
            $this->assertTrue(str_contains($url, $part), $part);
        }
    }

    public function testCreateAccountFailureThrowsWithReason(): void
    {
        $http = new FakeHttp(200, json_encode(['metadata' => ['result' => 0, 'reason' => 'Sorry, that username already exists']]));
        $this->expectException(WhmException::class, fn() => $this->client($http)->createAccount('a', 'a.com', 'x', 'P', 'e@x.com'), 'already exists');
    }

    public function testNon200ThrowsWhmException(): void
    {
        $this->expectException(WhmException::class, fn() => $this->client(new FakeHttp(403, 'Forbidden'))->listAccounts(), '403');
    }

    public function testResultZeroThrowsWhmExceptionWithReason(): void
    {
        $http = new FakeHttp(200, json_encode(['metadata' => ['result' => 0, 'reason' => 'Access denied']]));
        $this->expectException(WhmException::class, fn() => $this->client($http)->suspend('alice', 'x'), 'Access denied');
    }

    public function testMalformedJsonThrowsWhmException(): void
    {
        $this->expectException(WhmException::class, fn() => $this->client(new FakeHttp(200, '<html>nope'))->listAccounts(), 'Invalid JSON');
    }

    public function testFirewallChallengePageIsRecognisedNotCalledInvalidJson(): void
    {
        $page = '<!DOCTYPE html><html><head><title>One moment, please...</title></head><body>Please wait while your request is being verified...</body></html>';
        $this->expectException(WhmException::class, fn() => $this->client(new FakeHttp(200, $page))->listAccounts(), 'security challenge');
        $this->assertTrue(str_contains(\ResellerBill\Services\Installer::explainWhmError('Blocked by a security challenge page for listaccts'), 'whitelist'));
    }
}
