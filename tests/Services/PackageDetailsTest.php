<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Services\PackageDetails;
use ResellerBill\Tests\TestCase;

final class PackageDetailsTest extends TestCase
{
    public function testFeatureLinesAreTidiedAndLimited(): void
    {
        $r = PackageDetails::validate(['name' => '  Starter   Plus ', 'features' => "10 GB SSD\r\n\r\n  5  email accounts \nFree SSL"]);
        $this->assertSame([], $r['errors']);
        $this->assertSame('Starter Plus', $r['values']['name']);
        $this->assertSame("10 GB SSD\n5 email accounts\nFree SSL", $r['values']['features']);
        $this->assertSame(['name'], array_keys(PackageDetails::validate(['name' => '', 'features' => ''])['errors']));
        $this->assertSame(['features'], array_keys(PackageDetails::validate(['name' => 'A', 'features' => implode("\n", array_fill(0, 11, 'x'))])['errors']));
        $this->assertSame(['features'], array_keys(PackageDetails::validate(['name' => 'A', 'features' => str_repeat('x', 81)])['errors']));
    }

    public function testOwnTextWinsAndEmptyFallsBackToWhmNumbers(): void
    {
        $this->assertSame(['Fast', 'Free SSL'], PackageDetails::lines(['features' => "Fast\nFree SSL", 'disk_mb' => 1000]));
        $this->assertSame(['1000 MB disk', '1 email account', '1 domain'], PackageDetails::lines(['disk_mb' => 1000, 'email_accounts' => 1, 'domains' => 1]));
        $this->assertSame(['1000 MB disk', '5 email accounts', 'Unlimited domains'], PackageDetails::lines(['features' => null, 'disk_mb' => 1000, 'email_accounts' => 5, 'domains' => null]));
    }
}