<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\Money;
use ResellerBill\Services\Importer;
use ResellerBill\Tests\DbTestCase;
use ResellerBill\Whm\Http;
use ResellerBill\Whm\WhmClient;

/** Fake WHM that answers listaccts/listpkgs and records every function called. */
final class FakeWhm implements Http
{
    /** @var string[] */
    public array $functions = [];

    public function __construct(private array $accts, private array $pkgs) {}

    public function get(string $url, array $headers): array
    {
        preg_match('#/json-api/(\w+)\?#', $url, $m);
        $this->functions[] = $m[1];
        $data = match ($m[1]) {
            'listaccts' => ['acct' => $this->accts],
            'listpkgs' => ['pkg' => $this->pkgs],
            default => null,
        };
        if ($data === null) {
            return ['status' => 200, 'body' => json_encode(['metadata' => ['result' => 0, 'reason' => 'unexpected call ' . $m[1]]])];
        }
        return ['status' => 200, 'body' => json_encode(['metadata' => ['result' => 1], 'data' => $data])];
    }
}

final class ImporterTest extends DbTestCase
{
    private function setup2(): array
    {
        $db = $this->freshDb();
        $http = new FakeWhm([
            ['user' => 'alice', 'domain' => 'alice.com', 'email' => 'Alice@X.com', 'plan' => 'Starter', 'suspended' => 0],
            ['user' => 'alice2', 'domain' => 'alice-shop.com', 'email' => 'alice@x.com', 'plan' => 'Starter', 'suspended' => 0],
            ['user' => 'bob', 'domain' => 'bob.ng', 'email' => '*unknown*', 'plan' => 'Pro', 'suspended' => 1],
            ['user' => 'carol', 'domain' => 'carol.ng', 'email' => 'carol@x.com', 'plan' => 'Legacy', 'suspended' => 1],
        ], [
            ['name' => 'Starter', 'QUOTA' => '10240', 'BWLIMIT' => 'unlimited', 'MAXPOP' => '5', 'MAXADDON' => '1'],
            ['name' => 'Pro', 'QUOTA' => '51200', 'BWLIMIT' => 'unlimited', 'MAXPOP' => 'unlimited', 'MAXADDON' => '5'],
            ['name' => 'Legacy', 'QUOTA' => '1000', 'BWLIMIT' => '0', 'MAXPOP' => '2', 'MAXADDON' => '0'],
        ]);
        return [$db, $http, new Importer($db, new WhmClient('h.example.com', 'r', 'T', $http))];
    }

    public function testMoneyParsingAndFormattingUseIntegerKobo(): void
    {
        $this->assertSame(250000, Money::parseNaira('2,500'));
        $this->assertSame(4850050, Money::parseNaira('₦48,500.50'));
        $this->assertSame(1050, Money::parseNaira('10.5'));
        $this->assertSame(null, Money::parseNaira('abc'));
        $this->assertSame(null, Money::parseNaira('-5'));
        $this->assertSame('₦48,500', Money::format(4850000));
        $this->assertSame('₦2.50', Money::format(250));
        $this->assertSame('2500', Money::plain(250000));
    }

    public function testSavePackagesStoresKoboAndHidesUnpricedFromOrdering(): void
    {
        [$db, , $imp] = $this->setup2();
        $r = $imp->savePackages(['Starter', 'Pro', 'Fake'], ['Starter' => '2,500', 'Pro' => ''], ['Starter' => '24,000'], ['Starter', 'Pro']);
        $this->assertSame(2, $r['saved'], 'invented package ignored');
        $s = $db->one("SELECT * FROM packages WHERE whm_plan = 'Starter'");
        $this->assertSame(250000, (int) $s['price_monthly_kobo']);
        $this->assertSame(2400000, (int) $s['price_yearly_kobo']);
        $this->assertSame(1, (int) $s['orderable']);
        $p = $db->one("SELECT * FROM packages WHERE whm_plan = 'Pro'");
        $this->assertSame(0, (int) $p['orderable'], 'no price means not orderable');
        $this->assertSame(null, $p['email_accounts'], 'unlimited stays NULL');
    }

    public function testSavePackagesSavesNothingWhenAPriceIsInvalid(): void
    {
        [$db, , $imp] = $this->setup2();
        $r = $imp->savePackages(['Starter', 'Pro'], ['Starter' => '2,500', 'Pro' => 'lots'], [], []);
        $this->assertSame(0, $r['saved']);
        $this->assertSame(1, count($r['errors']));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM packages'));
    }

    public function testImportingTwiceCreatesNoDuplicates(): void
    {
        [$db, , $imp] = $this->setup2();
        $first = $this->import($imp, 'monthly', '2027-01-15', ['alice', 'alice2', 'carol'], []);
        $this->assertSame(3, $first['imported']);
        $second = $this->import($imp, 'monthly', '2027-01-15', ['alice', 'alice2', 'carol'], []);
        $this->assertSame(0, $second['imported']);
        $this->assertSame(3, $second['already']);
        $this->assertSame(3, (int) $db->value('SELECT COUNT(*) FROM services'));
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM clients'), 'alice and alice2 share one client (email case-insensitive)');
    }

    public function testImportNeverCallsAWhmWriteFunction(): void
    {
        [$db, $http, $imp] = $this->setup2();
        $imp->preview();
        $imp->savePackages(['Starter'], ['Starter' => '1'], [], []);
        $this->import($imp, 'yearly', '2027-01-15', ['alice', 'bob', 'carol'], ['bob' => 'bob@x.com']);
        $this->import($imp, 'yearly', '2027-01-15', ['alice', 'bob', 'carol'], []);
        $this->assertTrue($http->functions !== [], 'WHM was read');
        foreach ($http->functions as $fn) {
            $this->assertTrue(in_array($fn, ['listaccts', 'listpkgs'], true), "unexpected WHM call: $fn");
        }
    }

    public function testAccountWithoutEmailIsSkippedUntilAnEmailIsTyped(): void
    {
        [$db, , $imp] = $this->setup2();
        $r = $this->import($imp, 'monthly', '2027-01-15', ['bob'], []);
        $this->assertSame(1, $r['missing_email']);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM services'));
        $bad = $this->import($imp, 'monthly', '2027-01-15', ['bob'], ['bob' => 'not-an-email']);
        $this->assertSame(1, $bad['missing_email']);
        $ok = $this->import($imp, 'monthly', '2027-01-15', ['bob'], ['bob' => 'Bob@Example.com']);
        $this->assertSame(1, $ok['imported']);
        $this->assertSame('bob@example.com', $db->value('SELECT email FROM clients'));
    }

    public function testSuspendedStateDomainAndPriceComeFromWhmAndPackage(): void
    {
        [$db, , $imp] = $this->setup2();
        $imp->savePackages(['Legacy'], ['Legacy' => '3,500'], ['Legacy' => '35,000'], ['Legacy']);
        $this->import($imp, 'yearly', '2027-03-01', ['carol'], []);
        $s = $db->one("SELECT * FROM services WHERE cpanel_user = 'carol'");
        $this->assertSame('suspended', $s['status']);
        $this->assertSame('carol.ng', $s['domain']);
        $this->assertSame('imported', $s['source']);
        $this->assertSame(3500000, (int) $s['price_kobo'], 'yearly price from package');
        $this->assertSame('2027-03-01', $s['next_due_date']);
        $this->assertSame(1, (int) $s['auto_suspend']);
    }

    public function testUnmatchedPackageIsAddedHiddenAndUnpriced(): void
    {
        [$db, , $imp] = $this->setup2();
        $this->import($imp, 'monthly', '2027-01-15', ['alice'], []);
        $p = $db->one("SELECT * FROM packages WHERE whm_plan = 'Starter'");
        $this->assertSame(0, (int) $p['orderable']);
        $this->assertSame(null, $p['price_monthly_kobo']);
        $this->assertSame(10240, (int) $p['disk_mb']);
        $this->assertSame(0, (int) $db->value("SELECT price_kobo FROM services WHERE cpanel_user = 'alice'"));
    }

    public function testBrowserCannotImportAnAccountThatIsNotOnWhm(): void
    {
        [$db, , $imp] = $this->setup2();
        $r = $this->import($imp, 'monthly', '2027-01-15', ['root', 'alice'], []);
        $this->assertSame(1, $r['not_found']);
        $this->assertSame(1, $r['imported']);
    }

    public function testPreviewShowsOnlyNotYetImportedAccountsWithMatchChips(): void
    {
        [$db, , $imp] = $this->setup2();
        $this->import($imp, 'monthly', '2027-01-15', ['alice'], []);
        $p = $imp->preview();
        $this->assertSame(4, $p['total_accounts']);
        $this->assertSame(1, $p['imported_accounts']);
        $users = array_column($p['accounts'], 'user');
        $this->assertSame(['alice2', 'bob', 'carol'], $users);
        $byUser = array_column($p['accounts'], null, 'user');
        $this->assertTrue($byUser['alice2']['client_id'] !== null, 'existing client');
        $this->assertTrue($byUser['bob']['needs_email']);
        $this->assertTrue($byUser['carol']['client_id'] === null, 'new client');
        $this->assertSame(2, array_column($p['packages'], 'used', 'name')['Starter']);
    }

    public function testInvalidCycleOrDateIsRejected(): void
    {
        [, , $imp] = $this->setup2();
        $this->expectException(\InvalidArgumentException::class, fn() => $this->import($imp, 'weekly', '2027-01-15', ['alice'], []));
        $this->expectException(\InvalidArgumentException::class, fn() => $this->import($imp, 'monthly', '15/01/2027', ['alice'], []));
        $this->expectException(\InvalidArgumentException::class, fn() => $this->import($imp, 'monthly', '2027-02-30', ['alice'], []));
    }

    /** Imports with one cycle and one due date for every selected account (the old bulk behaviour), through the per-account API. */
    private function import(Importer $imp, string $cycle, string $due, array $selected, array $emails): array
    {
        $cycles = array_fill_keys($selected, $cycle);
        $dues = array_fill_keys($selected, $due);
        return $imp->importAccounts($selected, $cycles, $dues, $emails);
    }

    public function testEachAccountKeepsItsOwnCycleDateAndPriceAndBadRowsImportNothing(): void
    {
        [$db, , $imp] = $this->setup2();
        $imp->savePackages(['Starter'], ['Starter' => '2,500'], ['Starter' => '27,000'], []);
        $res = $imp->importAccounts(['alice', 'alice2'], ['alice' => 'yearly', 'alice2' => 'monthly'], ['alice' => '2027-03-10', 'alice2' => '2027-02-01'], []);
        $this->assertSame(2, $res['imported']);
        $a = $db->one("SELECT cycle, next_due_date, price_kobo FROM services WHERE cpanel_user = 'alice'");
        $b = $db->one("SELECT cycle, next_due_date, price_kobo FROM services WHERE cpanel_user = 'alice2'");
        $this->assertSame(['yearly', '2027-03-10'], [$a['cycle'], $a['next_due_date']]);
        $this->assertSame(['monthly', '2027-02-01'], [$b['cycle'], $b['next_due_date']]);
        $this->assertTrue((int) $a['price_kobo'] !== (int) $b['price_kobo'], 'price follows each row\'s cycle');
    }

    public function testMissingDateOnAnySelectedRowStopsTheWholeImport(): void
    {
        [$db, , $imp] = $this->setup2();
        $this->expectException(\InvalidArgumentException::class, fn() => $imp->importAccounts(['alice', 'alice2'], ['alice' => 'yearly', 'alice2' => 'yearly'], ['alice' => '2027-03-10'], []));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM services'), 'nothing imported');
    }

    public function testYearlyPriceDefaultsToTwelveMonthsButATypedPriceWins(): void
    {
        [$db, , $imp] = $this->setup2();
        $imp->savePackages(['Starter'], ['Starter' => '2,500'], ['Starter' => ''], ['Starter']);
        $p = $db->one("SELECT price_monthly_kobo, price_yearly_kobo, orderable FROM packages WHERE whm_plan = 'Starter'");
        $this->assertSame([250000, 3000000, 1], [(int) $p['price_monthly_kobo'], (int) $p['price_yearly_kobo'], (int) $p['orderable']]);
        $imp->savePackages(['Starter'], ['Starter' => '2,500'], ['Starter' => '27,000'], ['Starter']);
        $this->assertSame(2700000, (int) $db->value("SELECT price_yearly_kobo FROM packages WHERE whm_plan = 'Starter'"));
    }

    public function testSuggestedDueDateIsTheNextAnniversary(): void
    {
        $created = strtotime('2025-01-20 10:00:00 UTC');
        $this->assertSame('2027-01-20', Importer::suggestDue($created, 'yearly', '2026-12-17'));
        $this->assertSame('2027-01-20', Importer::suggestDue($created, 'yearly', '2027-01-20')); // today counts
        $this->assertSame('2028-01-20', Importer::suggestDue($created, 'yearly', '2027-01-21'));
        $this->assertSame('2026-12-20', Importer::suggestDue($created, 'monthly', '2026-12-17'));
        $this->assertSame('2027-01-20', Importer::suggestDue($created, 'monthly', '2026-12-21'));
        $this->assertSame('2027-02-28', Importer::suggestDue(strtotime('2025-01-31 10:00:00 UTC'), 'monthly', '2027-02-01'), 'day 31 clamps to month end');
        $this->assertSame(null, Importer::suggestDue(0, 'yearly', '2026-12-17'));
    }
}
