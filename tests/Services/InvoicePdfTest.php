<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Services\InvoicePdf;
use ResellerBill\Services\Invoicing;
use ResellerBill\Tests\TestCase;

final class InvoicePdfTest extends TestCase
{
    private function make(string $status = 'sent', string $vat = '7.5'): string
    {
        $inv = ['number' => 'INV-0042', 'status' => $status, 'issued_at' => '2027-04-01 09:00:00', 'due_date' => '2027-04-15', 'paid_at' => '2027-04-10 10:00:00', 'total_kobo' => 2500000, 'domain' => 'adaezestyle.ng'];
        $items = [['description' => 'Business hosting (adaezestyle.ng) with a rather long description that has to wrap onto a second line of the table', 'qty' => 1, 'unit_kobo' => 2500000, 'period_start' => '2027-04-15', 'period_end' => '2028-04-14']];
        $brand = ['name' => 'Greenfield (Hosting) \\ Ltd', 'address' => "12 Allen Avenue\nIkeja, Lagos", 'email' => 'help@example.com', 'phone' => '+234 800 000 0000', 'website' => 'https://example.com', 'tax_id' => 'RC 123456', 'vat_rate' => $vat, 'terms' => 'Payment is due by the due date. Unpaid services may be suspended.'];
        return (new InvoicePdf())->render($inv, $items, $brand, ['name' => 'Adaeze Okonkwo', 'email' => 'ada@example.com'], "GTBank 0123456789\nGreenfield Hosting", 'https://example.com/portal/invoices/42');
    }

    public function testPdfIsStructurallyValidWithCorrectXrefOffsets(): void
    {
        $pdf = $this->make();
        $this->assertSame('%PDF-1.4', substr($pdf, 0, 8));
        $this->assertTrue(str_ends_with($pdf, "%%EOF\n"));
        preg_match('/startxref\n(\d+)\n/', $pdf, $m);
        $this->assertSame('xref', substr($pdf, (int) $m[1], 4));
        preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $offs);
        foreach ($offs[1] as $i => $off) {
            $this->assertSame(($i + 1) . ' 0 obj', substr($pdf, (int) $off, strlen(($i + 1) . ' 0 obj')));
        }
    }

    public function testContentHasNumberPeriodVatAndEscapesBrackets(): void
    {
        $pdf = $this->make();
        foreach (['INV-0042', 'TAX INVOICE', '1-year term \\(15 Apr 2027 - 14 Apr 2028\\)', 'VAT 7.5% \\(included\\)', 'NGN 25,000', 'Greenfield \\(Hosting\\) \\\\ Ltd', 'Unpaid', '/URI (https://example.com/portal/invoices/42)'] as $needle) {
            $this->assertTrue(str_contains($pdf, $needle), $needle);
        }
        $this->assertTrue(!str_contains($pdf, '₦'));
    }

    public function testPaidInvoiceIsAReceiptWithoutBankDetailsAndNoVatMeansPlainInvoice(): void
    {
        $paid = $this->make('paid');
        $this->assertTrue(str_contains($paid, 'RECEIPT') && str_contains($paid, 'Paid') && !str_contains($paid, 'GTBank'));
        $plain = $this->make('sent', '');
        $this->assertTrue(str_contains($plain, '(INVOICE)') && !str_contains($plain, 'VAT'));
    }

    public function testWidthTableCoversAllPrintableAscii(): void
    {
        $this->assertSame(95, count(InvoicePdf::WIDTHS));
    }

    public function testTermTextRecognisesMonthsAndYears(): void
    {
        $this->assertSame('1-month term (14 Dec 2026 - 13 Jan 2027)', Invoicing::termText('2026-12-14', '2027-01-13'));
        $this->assertSame('1-year term (31 Jan 2027 - 30 Jan 2028)', Invoicing::termText('2027-01-31', '2028-01-30'));
        $this->assertSame('1 Jan 2027 - 20 Jan 2027', Invoicing::termText('2027-01-01', '2027-01-20'));
        $this->assertSame('', Invoicing::termText(null, null));
    }

    public function testLogoIsEmbeddedAsAnImageAndTheFileStaysValid(): void
    {
        $png = sys_get_temp_dir() . '/rb-logo-' . bin2hex(random_bytes(4)) . '.png';
        $im = imagecreatetruecolor(400, 120);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127)); // transparent
        imagefilledrectangle($im, 10, 10, 200, 100, imagecolorallocate($im, 51, 68, 221));
        imagepng($im, $png);
        $inv = ['number' => 'INV-0001', 'status' => 'sent', 'issued_at' => '2027-04-01 09:00:00', 'due_date' => '2027-04-15', 'paid_at' => null, 'total_kobo' => 100000];
        $items = [['description' => 'Hosting', 'qty' => 1, 'unit_kobo' => 100000]];
        $brand = ['name' => 'UniqueCoName', 'address' => '', 'email' => '', 'phone' => '', 'website' => '', 'tax_id' => '', 'vat_rate' => '', 'terms' => ''];
        $bill = ['name' => 'Ada', 'email' => 'ada@example.com'];
        $with = (new InvoicePdf())->render($inv, $items, $brand, $bill, '', 'https://x.test/i', $png);
        $without = (new InvoicePdf())->render($inv, $items, $brand, $bill, '', 'https://x.test/i');
        unlink($png);
        $this->assertTrue(str_contains($with, '/Subtype /Image') && str_contains($with, '/DCTDecode') && str_contains($with, '/Im1 Do'), 'image embedded');
        $this->assertTrue(!str_contains($with, '(UniqueCoName) Tj'), 'logo replaces the company name');
        $this->assertTrue(str_contains($without, '(UniqueCoName) Tj') && !str_contains($without, '/Subtype /Image'), 'no logo: name text, no image');
        // Every xref entry must point at its object, image bytes included.
        preg_match('/startxref\n(\d+)/', $with, $m);
        $xref = substr($with, (int) $m[1]);
        preg_match_all('/(\d{10}) 00000 n/', $xref, $offs);
        foreach ($offs[1] as $i => $off) {
            $this->assertSame(($i + 1) . ' 0 obj', substr($with, (int) $off, strlen(($i + 1) . ' 0 obj')));
        }
        $bad = (new InvoicePdf())->render($inv, $items, $brand, $bill, '', 'https://x.test/i', __FILE__);
        $this->assertTrue(!str_contains($bad, '/Subtype /Image'), 'a file that is not an image is ignored');
    }
}
