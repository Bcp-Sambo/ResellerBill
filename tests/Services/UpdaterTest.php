<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Crypto;
use ResellerBill\Models\Settings;
use ResellerBill\Services\GithubReleases;
use ResellerBill\Services\ReleaseSource;
use ResellerBill\Services\UpdateException;
use ResellerBill\Services\Updater;
use ResellerBill\Tests\DbTestCase;
use ResellerBill\Tests\SkipException;

/** Serves releases from a local folder so the updater can be tried end to end without the internet. */
final class FakeReleases implements ReleaseSource
{
    public array $release;
    public function __construct(array $release) { $this->release = $release; }
    public function latest(): array { return $this->release; }
    public function download(string $url, string $dest, int $maxBytes): void
    {
        if (!is_file($url)) { throw new UpdateException('fake: no such file'); }
        copy($url, $dest);
    }
}

final class UpdaterTest extends DbTestCase
{
    private string $tmp = '';
    private string $secret = '';
    private string $public = '';

    private function needTools(): void
    {
        if (!class_exists(\ZipArchive::class) || !function_exists('sodium_crypto_sign_keypair')) {
            throw new SkipException('needs the zip and sodium extensions');
        }
    }

    private function tmp(): string
    {
        $d = sys_get_temp_dir() . '/rb-upd-' . bin2hex(random_bytes(4));
        mkdir($d, 0777, true);
        return $this->tmp = $d;
    }

    private function rm(string $d): void
    {
        if (!is_dir($d)) { return; }
        foreach (scandir($d) as $e) {
            if ($e === '.' || $e === '..') { continue; }
            is_dir("$d/$e") ? $this->rm("$d/$e") : @unlink("$d/$e");
        }
        @rmdir($d);
    }

    private function put(string $path, string $body): void
    {
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $body);
    }

    /** An installed site at version 1.0.0 with the files an update must leave alone. */
    private function site(): string
    {
        $r = $this->tmp() . '/site';
        $this->put("$r/VERSION", "1.0.0\n");
        $this->put("$r/config.php", "<?php return ['secret' => 'keep-me'];");
        $this->put("$r/app/bootstrap.php", 'old bootstrap');
        $this->put("$r/app/routes.php", 'old routes');
        $this->put("$r/app/OldOnly.php", 'removed by the update');
        $this->put("$r/app/error_log", 'host log');
        $this->put("$r/views/layouts/app.php", 'old layout');
        $this->put("$r/migrations/001.sql", 'sql1');
        $this->put("$r/public/index.php", 'old index');
        $this->put("$r/public/assets/old.css", 'old css');
        $this->put("$r/public/uploads/logo.png", 'owner logo');
        $this->put("$r/public/.well-known/acme", 'ssl proof');
        $this->put("$r/.htaccess", "# my host's PHP handler lines\n");
        $this->put("$r/storage/logs/app.log", 'a log');
        $this->put("$r/storage/installed.lock", 'x');
        return $r;
    }

    /** Builds a release zip for $version and signs it. Returns the release array the source will report. */
    private function release(string $version = '1.1.0', ?array $extra = null, ?string $signWith = null): array
    {
        $zipPath = $this->tmp . "/resellerbill-$version.zip";
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $files = [
            'VERSION' => "$version\n",
            'app/bootstrap.php' => 'new bootstrap',
            'app/routes.php' => 'new routes',
            'app/NewThing.php' => 'brand new',
            'views/layouts/app.php' => 'new layout',
            'migrations/001.sql' => 'sql1',
            'migrations/002.sql' => 'sql2',
            'public/index.php' => 'new index',
            'public/assets/new.css' => 'new css',
            'public/uploads/logo.png' => 'MUST NOT overwrite owner logo',
            '.htaccess' => "# shipped htaccess\n",
            'tests/ignored.php' => 'never installed',
            'storage/secret.txt' => 'never installed',
            'config.php' => 'MUST NOT overwrite config',
        ];
        foreach (($extra ?? []) as $name => $body) {
            $files[$name] = $body;
        }
        foreach ($files as $name => $body) {
            $zip->addFromString("resellerbill/$name", $body);
        }
        $zip->close();
        $key = $signWith ?? $this->secret;
        $sig = sodium_bin2hex(sodium_crypto_sign_detached((string) file_get_contents($zipPath), sodium_hex2bin($key)));
        file_put_contents("$zipPath.sig", $sig);
        return ['version' => $version, 'notes' => 'Test notes', 'zip_url' => $zipPath, 'sig_url' => "$zipPath.sig", 'page_url' => 'https://github.com/x/y/releases'];
    }

    private function updater(string $root, array $release, ?\Closure $onFile = null): Updater
    {
        $pair = sodium_crypto_sign_keypair();
        // Reuse one key pair per test: the release() helper signs with $this->secret.
        if ($this->secret === '') {
            $this->secret = sodium_bin2hex(sodium_crypto_sign_secretkey($pair));
            $this->public = sodium_bin2hex(sodium_crypto_sign_publickey($pair));
        }
        $db = $this->freshDb();
        $settings = new Settings($db, new Crypto(Crypto::generateKey()));
        return new Updater($root, $settings, new FakeReleases($release), $this->public, $onFile);
    }

    /** Makes the key pair, the site and the updater, then checks for the new release. */
    private function setUpUpdate(string $version = '1.1.0', ?array $extra = null, ?string $signWith = null, ?\Closure $onFile = null): array
    {
        $this->needTools();
        $this->secret = '';
        $root = $this->site();
        $u0 = $this->updater($root, []);          // creates the key pair
        $rel = $this->release($version, $extra, $signWith);
        $u = $this->updater($root, $rel, $onFile);
        $u->check();
        return [$root, $u];
    }

    private function snapshot(string $root): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
            if (!str_starts_with($rel, 'storage/backups') && !str_starts_with($rel, 'storage/update-work') && $rel !== 'storage/update.lock') {
                $out[$rel] = md5_file($f->getPathname());
            }
        }
        ksort($out);
        return $out;
    }

    public function testNewerVersionIsOfferedAndSameOrOlderIsNot(): void
    {
        [$root, $u] = $this->setUpUpdate('1.1.0');
        $this->assertSame('1.0.0', $u->currentVersion());
        $this->assertSame('1.1.0', $u->available()['version']);
        $this->put("$root/VERSION", "1.1.0\n");
        $this->assertSame(null, $u->available(), 'same version is not an update');
        $this->put("$root/VERSION", "2.0.0\n");
        $this->assertSame(null, $u->available(), 'an older release is not an update');
        $this->rm(dirname($root));
    }

    public function testInstallReplacesCodeAndKeepsEverythingThatIsTheOwners(): void
    {
        [$root, $u] = $this->setUpUpdate();
        $res = $u->apply();
        $this->assertSame('1.0.0', $res['from']);
        $this->assertSame('1.1.0', $res['to']);
        $this->assertSame("1.1.0\n", file_get_contents("$root/VERSION"));
        $this->assertSame('new routes', file_get_contents("$root/app/routes.php"));
        $this->assertSame('brand new', file_get_contents("$root/app/NewThing.php"));
        $this->assertSame('sql2', file_get_contents("$root/migrations/002.sql"));
        $this->assertSame('new css', file_get_contents("$root/public/assets/new.css"));
        $this->assertTrue(!is_file("$root/app/OldOnly.php"), 'a file the new release dropped is removed');
        $this->assertTrue(!is_file("$root/public/assets/old.css"), 'stale asset removed');
        // Never touched:
        $this->assertSame("<?php return ['secret' => 'keep-me'];", file_get_contents("$root/config.php"));
        $this->assertSame('owner logo', file_get_contents("$root/public/uploads/logo.png"));
        $this->assertSame('ssl proof', file_get_contents("$root/public/.well-known/acme"));
        $this->assertSame('host log', file_get_contents("$root/app/error_log"));
        $this->assertSame('a log', file_get_contents("$root/storage/logs/app.log"));
        $this->assertSame("# my host's PHP handler lines\n", file_get_contents("$root/.htaccess"));
        $this->assertSame(['.htaccess'], $res['kept'], 'the admin is told the shipped .htaccess differs');
        // Never installed:
        $this->assertTrue(!is_dir("$root/tests"), 'tests folder is not installed');
        $this->assertTrue(!is_file("$root/storage/secret.txt"), 'storage files from the zip are ignored');
        // Housekeeping:
        $this->assertTrue(!is_file("$root/storage/maintenance.flag"), 'site is unpaused');
        $this->assertSame([], glob("$root/storage/update-work-*") ?: [], 'working folder cleaned up');
        $this->assertSame('old routes', file_get_contents("$root/storage/backups/" . $res['backup'] . '/app/routes.php'), 'the old code is kept');
        $this->assertSame(null, $u->available(), 'nothing further to install');
        $this->rm(dirname($root));
    }

    public function testASignatureFromAnotherKeyIsRefusedAndNothingChanges(): void
    {
        $this->needTools();
        $other = sodium_bin2hex(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        [$root, $u] = $this->setUpUpdate('1.1.0', null, $other);
        $before = $this->snapshot($root);
        $this->expectException(UpdateException::class, fn() => $u->apply(), 'security check');
        $this->assertSame($before, $this->snapshot($root), 'site untouched');
        $this->rm(dirname($root));
    }

    public function testAZipChangedAfterSigningIsRefused(): void
    {
        [$root, $u] = $this->setUpUpdate();
        $zip = $this->tmp . '/resellerbill-1.1.0.zip';
        file_put_contents($zip, file_get_contents($zip) . 'tampered');
        $before = $this->snapshot($root);
        $this->expectException(UpdateException::class, fn() => $u->apply(), 'security check');
        $this->assertSame($before, $this->snapshot($root));
        $this->rm(dirname($root));
    }

    public function testAnUnsafePathInsideTheZipIsRefused(): void
    {
        [$root, $u] = $this->setUpUpdate('1.1.0', ['../evil.php' => 'x']);
        $before = $this->snapshot($root);
        $this->expectException(UpdateException::class, fn() => $u->apply(), 'unsafe path');
        $this->assertSame($before, $this->snapshot($root));
        $this->assertTrue(!is_file(dirname($root) . '/evil.php') && !is_file("$root/evil.php"));
        $this->rm(dirname($root));
    }

    public function testAZipThatIsNotTheVersionItClaimsIsRefused(): void
    {
        // Release says 1.1.0 but the VERSION file inside says 1.0.0 (a replayed old release).
        [$root, $u] = $this->setUpUpdate('1.1.0', ['VERSION' => "1.0.0\n"]);
        $before = $this->snapshot($root);
        $this->expectException(UpdateException::class, fn() => $u->apply(), 'not the version it claims');
        $this->assertSame($before, $this->snapshot($root));
        $this->rm(dirname($root));
    }

    public function testAnIncompleteReleaseIsRefused(): void
    {
        [$root, $u] = $this->setUpUpdate('1.1.0', ['app/bootstrap.php' => 'x']); // still has it; remove another essential file instead
        $zipPath = $this->tmp . '/resellerbill-1.1.0.zip';
        $zip = new \ZipArchive();
        $zip->open($zipPath);
        $zip->deleteName('resellerbill/public/index.php');
        $zip->close();
        file_put_contents("$zipPath.sig", sodium_bin2hex(sodium_crypto_sign_detached((string) file_get_contents($zipPath), sodium_hex2bin($this->secret))));
        $this->expectException(UpdateException::class, fn() => $u->apply(), 'incomplete');
        $this->rm(dirname($root));
    }

    public function testAFailureHalfwayPutsTheOldVersionBack(): void
    {
        $count = 0;
        [$root, $u] = $this->setUpUpdate('1.1.0', null, null, function (string $rel) use (&$count): void {
            if (++$count === 4) { throw new \RuntimeException('disk full (simulated)'); }
        });
        $before = $this->snapshot($root);
        $this->expectException(UpdateException::class, fn() => $u->apply(), 'previous version was put back');
        $this->assertSame($before, $this->snapshot($root), 'every file is exactly as before');
        $this->assertTrue(!is_file("$root/storage/maintenance.flag"), 'site is unpaused after a failure');
        $this->assertSame('1.0.0', $u->currentVersion());
        $this->rm(dirname($root));
    }

    public function testAReleaseWithoutASignedFileCannotBeInstalledAutomatically(): void
    {
        $this->needTools();
        $this->secret = '';
        $root = $this->site();
        $this->updater($root, []);
        $rel = $this->release();
        $rel['zip_url'] = '';
        $rel['sig_url'] = '';
        $u = $this->updater($root, $rel);
        $u->check();
        $this->expectException(UpdateException::class, fn() => $u->apply(), 'no signed update file');
        $this->rm(dirname($root));
    }

    public function testNothingToInstallBeforeACheck(): void
    {
        $this->needTools();
        $this->secret = '';
        $root = $this->site();
        $u = $this->updater($root, []);
        $this->expectException(UpdateException::class, fn() => $u->apply(), 'no newer version');
        $this->rm(dirname($root));
    }

    public function testPathSafety(): void
    {
        foreach (['app/x.php', 'public/assets/a-b.woff2', 'VERSION'] as $ok) {
            $this->assertTrue(Updater::safePath($ok), $ok);
        }
        foreach (['', '../x', 'a/../b', '/etc/passwd', 'a\\b', 'C:/x', 'a//b', "a\0b", './a', 'a/.'] as $bad) {
            $this->assertTrue(!Updater::safePath($bad), 'should refuse ' . json_encode($bad));
        }
    }

    public function testGithubAnswerIsReadAndOnlyOfficialFilesAreAccepted(): void
    {
        $repo = 'Bcp-Sambo/ResellerBill';
        $base = "https://github.com/$repo/releases/download/v1.2.0/";
        $json = ['tag_name' => 'v1.2.0', 'body' => 'Notes', 'html_url' => "https://github.com/$repo/releases/tag/v1.2.0", 'assets' => [
            ['name' => 'resellerbill-1.2.0.zip', 'browser_download_url' => $base . 'resellerbill-1.2.0.zip'],
            ['name' => 'resellerbill-1.2.0.zip.sig', 'browser_download_url' => $base . 'resellerbill-1.2.0.zip.sig'],
        ]];
        $r = GithubReleases::parse($json, $repo);
        $this->assertSame('1.2.0', $r['version']);
        $this->assertSame($base . 'resellerbill-1.2.0.zip', $r['zip_url']);
        $this->assertSame($base . 'resellerbill-1.2.0.zip.sig', $r['sig_url']);

        // A file hosted anywhere else is ignored.
        $evil = $json;
        $evil['assets'][0]['browser_download_url'] = 'https://evil.example/resellerbill-1.2.0.zip';
        $this->assertSame('', GithubReleases::parse($evil, $repo)['zip_url']);

        // No signature file: not installable automatically.
        $noSig = $json;
        array_pop($noSig['assets']);
        $r = GithubReleases::parse($noSig, $repo);
        $this->assertSame('', $r['zip_url']);
        $this->assertSame('', $r['sig_url']);

        // A page link outside the repository is replaced with the releases page.
        $odd = $json;
        $odd['html_url'] = 'https://evil.example/';
        $this->assertSame("https://github.com/$repo/releases", GithubReleases::parse($odd, $repo)['page_url']);

        $draft = $json;
        $draft['draft'] = true;
        $this->expectException(UpdateException::class, fn() => GithubReleases::parse($draft, $repo));
    }

    public function testIfTheRestoreIsAlsoStuckTheAdminIsToldWhereTheBackupIs(): void
    {
        $count = 0;
        [$root, $u] = $this->setUpUpdate('1.1.0', null, null, function (string $rel) use (&$count): void {
            $count++;
            if ($count === 4 || $count === 6) { throw new \RuntimeException('locked (simulated)'); }
        });
        $this->expectException(UpdateException::class, fn() => $u->apply(), 'could not put back');
        $this->assertTrue(count(glob("$root/storage/backups/v1.0.0-*") ?: []) === 1, 'the backup is still there to copy back from');
        $this->assertTrue(!is_file("$root/storage/maintenance.flag"), 'site is unpaused even then');
        $this->rm(dirname($root));
    }

    public function testEntryScriptsAreSwappedFirst(): void
    {
        $order = [];
        [$root, $u] = $this->setUpUpdate('1.1.0', null, null, function (string $rel) use (&$order): void { $order[] = $rel; });
        $u->apply();
        $this->assertSame('public/index.php', $order[0], 'the front door is replaced first, so a lock problem stops the update early');
        $this->rm(dirname($root));
    }
    public function testSchedulerCheckRunsAtMostTwiceADayAndNeverThrows(): void
    {
        $this->needTools();
        $this->secret = '';
        $root = $this->site();
        $this->updater($root, []);
        $u = $this->updater($root, $this->release());
        $this->assertTrue(str_contains($u->checkIfDue(), '1.1.0'));
        $this->assertTrue(str_contains($u->checkIfDue(), 'skipped'));
        $this->rm(dirname($root));
    }
}
