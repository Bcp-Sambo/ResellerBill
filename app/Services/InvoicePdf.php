<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/**
 * Draws a one-page A4 invoice as a PDF with no library: built-in Helvetica, text and rectangles only.
 * Characters outside Windows-1252 are replaced; the Naira sign is written as "NGN".
 */
final class InvoicePdf
{
    /** Helvetica widths (1/1000 em) for ASCII 32 to 126. */
    public const WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];
    private const W = 595.0;
    private const H = 842.0;
    private const MARGIN = 48.0;

    private string $ops = '';
    /** @var array{data:string,w:int,h:int}|null */
    private ?array $image = null;
    /** @var array<int, string> annotation objects for clickable links */
    private array $links = [];
    private float $y = 0;

    /**
     * @param array<string,mixed> $inv   invoice row (number, status, issued_at, due_date, paid_at, total_kobo, domain)
     * @param array<int,array<string,mixed>> $items
     * @param array<string,string> $brand from Invoicing::brand()
     * @param array{name:string,email:string,phone?:string,address?:string} $billTo
     */
    public function render(array $inv, array $items, array $brand, array $billTo, string $bank, string $payLink, string $logoPath = ''): string
    {
        $this->ops = '';
        $this->image = self::loadLogo($logoPath);
        $this->links = [];
        $paid = $inv['status'] === 'paid';
        $total = (int) $inv['total_kobo'];
        $vi = Invoicing::vatInfo($inv, $brand['vat_rate'] ?? '');
        $vat = $vi['vat'];
        $m = self::MARGIN;
        $right = self::W - $m;

        $this->rect(0, self::H - 8, self::W, 8, [0.2, 0.27, 0.87]); // accent bar
        $this->y = self::H - 56;
        if ($this->image !== null) {
            // The logo stands in for the company name, like on the invoice page and in emails. Fits a 170 x 46 pt box.
            $scale = min(170 / $this->image['w'], 46 / $this->image['h']);
            $dw = $this->image['w'] * $scale;
            $dh = $this->image['h'] * $scale;
            $this->ops .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q\n", $dw, $dh, $m, self::H - 28 - $dh);
            $logoBottom = self::H - 28 - $dh;
        } else {
            $this->text($m, $this->y, $brand['name'], 'B', 18);
        }
        $word = $paid ? 'RECEIPT' : ($vat > 0 ? 'TAX INVOICE' : 'INVOICE');
        $this->textRight($right, $this->y, $word, 'B', 20);
        $this->y -= 18;
        $this->textRight($right, $this->y, '#' . $inv['number'], 'R', 12, [0.35, 0.39, 0.47]);

        if (isset($logoBottom)) {
            $this->y = min($this->y, $logoBottom - 4);
        }
        $left = [];
        foreach (self::wrap((string) ($brand['address'] ?? ''), 'R', 10, 240) as $l) {
            $left[] = $l;
        }
        foreach (['email', 'phone', 'website'] as $k) {
            if (($brand[$k] ?? '') !== '') {
                $left[] = $brand[$k];
            }
        }
        if (($brand['tax_id'] ?? '') !== '') {
            $left[] = 'Tax ID / RC: ' . $brand['tax_id'];
        }
        foreach ($left as $l) {
            $this->y -= 13;
            $this->text($m, $this->y, $l, 'R', 10, [0.35, 0.39, 0.47]);
        }

        $by = self::H - 126;
        $this->text(330, $by, 'Billed to', 'R', 10, [0.35, 0.39, 0.47]);
        $this->text(330, $by - 15, $billTo['name'], 'B', 11);
        $this->text(330, $by - 29, $billTo['email'], 'R', 10);
        $billLines = array_merge(
            ($billTo['phone'] ?? '') !== '' ? [$billTo['phone']] : [],
            array_slice(self::wrap((string) ($billTo['address'] ?? ''), 'R', 10, 205), 0, 5)
        );
        $by2 = $by - 29;
        foreach ($billLines as $l) {
            $by2 -= 13;
            $this->text(330, $by2, $l, 'R', 10, [0.35, 0.39, 0.47]);
        }
        $this->textRight($right, $by, 'Issued', 'R', 10, [0.35, 0.39, 0.47]);
        $this->textRight($right, $by - 15, $inv['issued_at'] ? Format::date((string) $inv['issued_at']) : '-', 'R', 11);

        $this->y = min($this->y, $by2) - 30;
        $headline = $paid
            ? self::money($total) . ' paid on ' . Format::date((string) $inv['paid_at'])
            : self::money($total) . ' due ' . Format::date((string) $inv['due_date']);
        $this->text($m, $this->y, $headline, 'B', 14);
        $this->y -= 16;
        $this->text($m, $this->y, $paid ? 'Paid' : 'Unpaid', 'B', 11, $paid ? [0.08, 0.5, 0.24] : [0.72, 0.11, 0.11]);
        if (!empty($inv['domain'])) {
            $this->textRight($right, $this->y, 'Service: ' . $inv['domain'], 'R', 10, [0.35, 0.39, 0.47]);
        }

        // Table header
        $this->y -= 26;
        $this->rect($m, $this->y - 6, $right - $m, 22, [0.07, 0.09, 0.15]);
        $white = [1, 1, 1];
        $this->text($m + 8, $this->y, 'Description', 'R', 10, $white);
        $this->textRight($right - 150, $this->y, 'Price', 'R', 10, $white);
        $this->textRight($right - 100, $this->y, 'Qty', 'R', 10, $white);
        $this->textRight($right - 8, $this->y, 'Total', 'R', 10, $white);
        $this->y -= 24;

        foreach (array_slice($items, 0, 14) as $it) {
            $qty = (int) $it['qty'];
            $unit = (int) $it['unit_kobo'];
            $lines = self::wrap((string) $it['description'], 'R', 10.5, 270);
            $first = true;
            foreach ($lines as $l) {
                $this->text($m + 8, $this->y, $l, 'R', 10.5);
                if ($first) {
                    $this->textRight($right - 150, $this->y, self::money($unit), 'R', 10);
                    $this->textRight($right - 100, $this->y, (string) $qty, 'R', 10);
                    $this->textRight($right - 8, $this->y, self::money($qty * $unit), 'R', 10);
                    $first = false;
                }
                $this->y -= 14;
            }
            $term = Invoicing::termText($it['period_start'] ?? null, $it['period_end'] ?? null);
            if ($term !== '') {
                $this->text($m + 8, $this->y, $term, 'I', 9.5, [0.35, 0.39, 0.47]);
                $this->y -= 14;
            }
            $this->y -= 4;
        }
        $this->line($m, $this->y + 6, $right, $this->y + 6);

        // Totals
        $this->y -= 14;
        $tx = 360.0;
        if ($vat > 0) {
            $this->text($tx, $this->y, 'Subtotal', 'R', 10.5);
            $this->textRight($right - 8, $this->y, self::money($total - $vat), 'R', 10.5);
            $this->y -= 16;
            $this->text($tx, $this->y, 'VAT ' . rtrim(rtrim($vi['percent'], '0'), '.') . ($vi['added'] ? '%' : '% (included)'), 'R', 10.5);
            $this->textRight($right - 8, $this->y, self::money($vat), 'R', 10.5);
            $this->y -= 16;
        }
        $this->text($tx, $this->y, 'Total', 'B', 12);
        $this->textRight($right - 8, $this->y, self::money($total), 'B', 12);
        $this->y -= 34;

        // How to pay
        if (!$paid) {
            if ($payLink !== '') {
                $this->text($m, $this->y, 'Pay online', 'B', 11);
                $this->y -= 14;
                $this->text($m, $this->y, $payLink, 'R', 10, [0.2, 0.27, 0.87]);
                $this->link($m, $this->y - 2, min($right, $m + self::width($payLink, 'R', 10)), $this->y + 11, $payLink);
                $this->y -= 22;
            }
            if ($bank !== '') {
                $this->text($m, $this->y, 'Pay by bank transfer (use ' . $inv['number'] . ' as the reference)', 'B', 11);
                $this->y -= 14;
                foreach (array_slice(self::wrap($bank, 'R', 10, 480), 0, 6) as $l) {
                    $this->text($m, $this->y, $l, 'R', 10);
                    $this->y -= 13;
                }
                $this->y -= 8;
            }
        }
        // Terms
        if (($brand['terms'] ?? '') !== '' && $this->y > 90) {
            $this->text($m, $this->y, 'Terms and conditions', 'B', 10);
            $this->y -= 13;
            foreach (self::wrap((string) $brand['terms'], 'R', 8.5, 500) as $l) {
                if ($this->y < 60) {
                    break;
                }
                $this->text($m, $this->y, $l, 'R', 8.5, [0.35, 0.39, 0.47]);
                $this->y -= 11;
            }
        }
        if (($brand['footer'] ?? '') !== '') {
            $this->textRight((self::W + 0) / 2 + self::width((string) $brand['footer'], 'R', 9) / 2, 28, (string) $brand['footer'], 'R', 9, [0.35, 0.39, 0.47]);
        }
        return $this->build();
    }

    private static function money(int $kobo): string
    {
        return str_replace('₦', 'NGN ', Money::format($kobo));
    }

    /** UTF-8 to Windows-1252, as the PDF base fonts expect. */
    private static function enc(string $s): string
    {
        $s = str_replace(['₦', "\r"], ['NGN ', ''], $s);
        mb_substitute_character(63); // unsupported characters become ?
        return mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    }

    private static function width(string $s, string $font, float $size): float
    {
        $w = 0;
        foreach (str_split(self::enc($s)) as $c) {
            $o = ord($c);
            $w += ($o >= 32 && $o <= 126) ? self::WIDTHS[$o - 32] : 556;
        }
        return $w * $size / 1000 * ($font === 'B' ? 1.07 : 1.0);
    }

    /** @return array<int,string> */
    private static function wrap(string $text, string $font, float $size, float $max): array
    {
        $lines = [];
        foreach (explode("\n", str_replace("\r", '', trim($text))) as $para) {
            if (trim($para) === '') {
                if ($text !== '') {
                    $lines[] = '';
                }
                continue;
            }
            $cur = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                $try = $cur === '' ? $word : "$cur $word";
                if ($cur !== '' && self::width($try, $font, $size) > $max) {
                    $lines[] = $cur;
                    $cur = $word;
                } else {
                    $cur = $try;
                }
            }
            $lines[] = $cur;
        }
        return $lines;
    }

    private function fontName(string $f): string
    {
        return ['R' => '/F1', 'B' => '/F2', 'I' => '/F3'][$f] ?? '/F1';
    }

    private static function esc(string $s): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::enc($s));
    }

    /** @param array<int,float|int> $rgb */
    private function text(float $x, float $y, string $s, string $font, float $size, array $rgb = [0.06, 0.09, 0.16]): void
    {
        $this->ops .= sprintf("BT %s %.3F %.3F %.3F rg %s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", '', $rgb[0], $rgb[1], $rgb[2], $this->fontName($font), $size, $x, $y, self::esc($s));
    }

    /** @param array<int,float|int> $rgb */
    private function textRight(float $xRight, float $y, string $s, string $font, float $size, array $rgb = [0.06, 0.09, 0.16]): void
    {
        $this->text($xRight - self::width($s, $font, $size), $y, $s, $font, $size, $rgb);
    }

    /** @param array<int,float|int> $rgb */
    private function rect(float $x, float $y, float $w, float $h, array $rgb): void
    {
        $this->ops .= sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $rgb[0], $rgb[1], $rgb[2], $x, $y, $w, $h);
    }

    private function line(float $x1, float $y, float $x2, float $y2): void
    {
        $this->ops .= sprintf("0.8 0.82 0.9 RG 0.7 w %.2F %.2F m %.2F %.2F l S\n", $x1, $y, $x2, $y2);
    }

    private function link(float $x1, float $y1, float $x2, float $y2, string $url): void
    {
        if (preg_match('#^https?://#i', $url)) {
            $this->links[] = sprintf('<< /Type /Annot /Subtype /Link /Rect [%.2F %.2F %.2F %.2F] /Border [0 0 0] /A << /S /URI /URI (%s) >> >>', $x1, $y1, $x2, $y2, self::esc($url));
        }
    }

    /**
     * Reads the logo and returns it as a JPEG (flattened on white) the PDF can embed, or null to fall back to the company name.
     * PDFs cannot embed PNG or WebP directly without decoding them, so GD does that; without GD there is no logo.
     * @return array{data:string,w:int,h:int}|null
     */
    private static function loadLogo(string $path): ?array
    {
        if ($path === '' || !is_file($path) || !function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return null;
        }
        $src = @imagecreatefromstring((string) file_get_contents($path));
        if ($src === false) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        if ($w < 1 || $h < 1) {
            return null;
        }
        $k = min(1.0, 600 / $w, 160 / $h); // plenty for a 170 x 46 pt box, keeps the PDF small
        $tw = max(1, (int) round($w * $k));
        $th = max(1, (int) round($h * $k));
        $dst = imagecreatetruecolor($tw, $th);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        ob_start();
        imagejpeg($dst, null, 90);
        $data = (string) ob_get_clean();
        return $data === '' ? null : ['data' => $data, 'w' => $tw, 'h' => $th];
    }

    private function build(): string
    {
        $objs = [];
        $n = 7;
        $annotRefs = [];
        foreach ($this->links as $a) {
            $objs[++$n] = $a;
            $annotRefs[] = "$n 0 R";
        }
        $xobject = '';
        if ($this->image !== null) {
            $imgId = ++$n;
            $objs[$imgId] = sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n", $this->image['w'], $this->image['h'], strlen($this->image['data'])) . $this->image['data'] . "\nendstream";
            $xobject = " /XObject << /Im1 $imgId 0 R >>";
        }
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objs[3] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << /F1 4 0 R /F2 5 0 R /F3 6 0 R >>' . $xobject . ' >> /Contents 7 0 R%s >>', self::W, self::H, $annotRefs ? ' /Annots [' . implode(' ', $annotRefs) . ']' : '');
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objs[6] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>';
        $objs[7] = '<< /Length ' . strlen($this->ops) . " >>\nstream\n" . $this->ops . 'endstream';
        ksort($objs);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = max(array_keys($objs)) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        return $pdf . "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
