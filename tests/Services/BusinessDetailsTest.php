<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Services\Invoicing;
use ResellerBill\Services\SettingsValidator;
use ResellerBill\Tests\TestCase;

final class BusinessDetailsTest extends TestCase
{
    public function testVatInsideAnInclusiveTotalIsWholeKoboAndNeverChangesTheTotal(): void
    {
        $this->assertSame(0, Invoicing::vatIncluded(2400000, ''));
        $this->assertSame(0, Invoicing::vatIncluded(2400000, '0'));
        $this->assertSame(167442, Invoicing::vatIncluded(2400000, '7.5')); // 2,400,000 - 2,232,558
        $this->assertSame(7, Invoicing::vatIncluded(100, '7.5'));
    }

    public function testVatRateMustBeAPercentageOrEmpty(): void
    {
        $base = ['company_name' => 'A', 'support_email' => 'a@b.co', 'timezone' => 'Africa/Lagos', 'grace_days' => '3', 'reminder_days' => '7,3,1'];
        $this->assertSame([], array_diff_key(SettingsValidator::validate($base + ['vat_rate' => '7.5'])['errors'], []));
        $this->assertSame([], SettingsValidator::validate($base + ['vat_rate' => ''])['errors']);
        foreach (['abc', '-5', '101', '7,5'] as $bad) {
            $this->assertTrue(isset(SettingsValidator::validate($base + ['vat_rate' => $bad])['errors']['vat_rate']), $bad);
        }
    }

    public function testInvoiceEmailsShowTheCustomerAddressOnlyWhenThereIsOne(): void
    {
        $view = new \ResellerBill\Core\View(dirname(__DIR__, 2) . '/views');
        $base = [
            'inv' => ['number' => 'INV-0001', 'client_name' => 'Ada Obi', 'due_date' => '2027-01-15', 'total_kobo' => 100000, 'kind' => 'renewal'],
            'items' => [['description' => 'Hosting', 'qty' => 1, 'unit_kobo' => 100000]],
            'company' => 'TestCo', 'bank' => '', 'link' => 'https://x.test/i/1', 'kind' => 'invoice', 'suspendOn' => null, 'vatRate' => '', 'vat' => 0, 'hasPdf' => false,
        ];
        $with = $base + ['billTo' => "5 Marina Road\nLagos, Lagos\nNigeria"];
        foreach (['emails/invoice', 'emails/invoice_text'] as $tpl) {
            $out = $view->render($tpl, $with);
            $this->assertTrue(str_contains($out, '5 Marina Road') && str_contains($out, 'Nigeria') && str_contains($out, 'Billed to'), $tpl . ' shows the address');
            $none = $view->render($tpl, $base + ['billTo' => '']);
            $this->assertTrue(!str_contains($none, 'Billed to'), $tpl . ' hides the block when empty');
        }
        $html = $view->render('emails/invoice', $base + ['billTo' => '<script>x</script>']);
        $this->assertTrue(!str_contains($html, '<script>'), 'address is escaped');
    }
}
