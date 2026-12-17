<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Crypto;
use ResellerBill\Models\Settings;
use ResellerBill\Services\Branding;
use ResellerBill\Tests\DbTestCase;

final class BrandingTest extends DbTestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function make(): array
    {
        $root = sys_get_temp_dir() . '/rb_brand_' . bin2hex(random_bytes(4));
        mkdir($root . '/public', 0777, true);
        $db = $this->freshDb();
        return [new Branding(new Settings($db, new Crypto(Crypto::generateKey())), $root), $root];
    }

    private function tmp(string $bytes): string
    {
        $p = tempnam(sys_get_temp_dir(), 'rbl');
        file_put_contents($p, $bytes);
        return $p;
    }

    public function testRealPngIsSavedUnderAGeneratedNameAndCanBeRemoved(): void
    {
        [$b, $root] = $this->make();
        $p = $this->tmp(base64_decode(self::PNG));
        $this->assertSame('', $b->saveFromPath($p, filesize($p)));
        $f = $b->file();
        $this->assertTrue((bool) preg_match('/^logo-[a-f0-9]{10}\.png$/', $f));
        $this->assertTrue(is_file("$root/public/uploads/$f"));
        $this->assertTrue(is_file("$root/public/uploads/.htaccess"));
        $b->remove();
        $this->assertSame('', $b->file());
        $this->assertTrue(!is_file("$root/public/uploads/$f"));
    }

    public function testNonImagesSvgAndOversizedFilesAreRejected(): void
    {
        [$b] = $this->make();
        $php = $this->tmp('<?php echo 1;');
        $this->assertSame('The logo must be a PNG, JPG or WebP image.', $b->saveFromPath($php, filesize($php)));
        $svg = $this->tmp('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->assertSame('The logo must be a PNG, JPG or WebP image.', $b->saveFromPath($svg, filesize($svg)));
        $png = $this->tmp(base64_decode(self::PNG));
        $this->assertSame('The logo must be smaller than 500 KB.', $b->saveFromPath($png, 600000));
        $this->assertSame('', $b->file());
    }

    public function testReplacingTheLogoDeletesTheOldFile(): void
    {
        [$b, $root] = $this->make();
        $p = $this->tmp(base64_decode(self::PNG));
        $b->saveFromPath($p, filesize($p));
        $first = $b->file();
        $b->saveFromPath($p, filesize($p));
        $this->assertTrue($b->file() !== $first);
        $this->assertTrue(!is_file("$root/public/uploads/$first"));
    }

    public function testDarkLogoAndFaviconAreSeparateSlotsWithTheirOwnRules(): void
    {
        [$b, $root] = $this->make();
        $png = $this->tmp(base64_decode(self::PNG));
        $this->assertSame('', $b->saveFromPath($png, filesize($png), 'logo'));
        $this->assertSame('', $b->saveFromPath($png, filesize($png), 'logo_dark'));
        $this->assertSame('', $b->saveFromPath($png, filesize($png), 'favicon'));
        $this->assertTrue((bool) preg_match('/^logodark-[a-f0-9]{10}\.png$/', $b->file('logo_dark')));
        $this->assertTrue((bool) preg_match('/^favicon-[a-f0-9]{10}\.png$/', $b->file('favicon')));
        $b->remove('logo_dark');
        $this->assertSame('', $b->file('logo_dark'));
        $this->assertTrue($b->file('logo') !== '' && $b->file('favicon') !== '', 'removing one slot leaves the others');
        $php = $this->tmp('<?php echo 1;');
        $this->assertSame('The favicon must be a PNG, ICO, JPG or WebP image.', $b->saveFromPath($php, filesize($php), 'favicon'));
    }
}
