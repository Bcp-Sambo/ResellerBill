<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Services\Installer;
use ResellerBill\Tests\TestCase;
use ResellerBill\Whm\Http;

final class StubHttp implements Http
{
    public function __construct(private array $responses) {}
    public function get(string $url, array $headers): array
    {
        foreach ($this->responses as $suffix => $res) {
            if (str_ends_with($url, $suffix)) { return $res; }
        }
        return ['status' => 404, 'body' => ''];
    }
}

final class InstallerTest extends TestCase
{
    private function tmp(): string
    {
        $d = sys_get_temp_dir() . '/rb_inst_' . bin2hex(random_bytes(4));
        mkdir($d . '/storage', 0777, true);
        return $d;
    }

    public function testRefusesSecondRunWhenConfigOrLockExists(): void
    {
        $root = $this->tmp();
        $this->assertTrue(!Installer::isInstalled($root));
        file_put_contents($root . '/storage/installed.lock', 'x');
        $this->assertTrue(Installer::isInstalled($root));
        $this->expectException(\RuntimeException::class, fn() => Installer::install([], $root), 'already installed');
        unlink($root . '/storage/installed.lock');
        Installer::writeConfig($root, ['db_name' => 'x']);
        $this->assertTrue(Installer::isInstalled($root));
        $this->expectException(\RuntimeException::class, fn() => Installer::install([], $root), 'already installed');
    }

    public function testWrittenConfigIsLoadablePhpArray(): void
    {
        $root = $this->tmp();
        Installer::writeConfig($root, ['db_pass' => "pa'ss\"word", 'secret_key' => 'k']);
        $cfg = require $root . '/config.php';
        $this->assertSame("pa'ss\"word", $cfg['db_pass']);
    }

    public function testCleanHostStripsSchemePortAndPath(): void
    {
        $this->assertSame('s1.example.com', Installer::cleanHost(' https://S1.Example.com:2087/cpsess123/x '));
        $this->assertSame('s1.example.com', Installer::cleanHost('s1.example.com'));
    }

    public function testWhmErrorsAreExplainedInPlainLanguage(): void
    {
        $this->assertTrue(str_contains(Installer::explainWhmError('Connection failed: Connection timed out after 10001 ms'), 'port 2087'));
        $this->assertTrue(str_contains(Installer::explainWhmError('WHM HTTP 401 for listaccts'), 'username or API token'));
        $this->assertTrue(str_contains(Installer::explainWhmError('WHM HTTP 403 for listaccts'), 'refused'));
        $this->assertTrue(str_contains(Installer::explainWhmError('Invalid JSON from WHM for listaccts'), 'not a WHM server'));
    }

    public function testExposedFilesDetectsDownloadableSecrets(): void
    {
        $safe = new StubHttp(['/config.php' => ['status' => 200, 'body' => ''], '/001_core.sql' => ['status' => 403, 'body' => 'Forbidden']]);
        $this->assertSame([], Installer::exposedFiles('https://x.test', $safe));
        $leaky = new StubHttp(['/config.php' => ['status' => 200, 'body' => "<?php return ['secret_key'=>'a'];"]]);
        $this->assertSame(['config.php'], Installer::exposedFiles('https://x.test', $leaky));
    }
}
