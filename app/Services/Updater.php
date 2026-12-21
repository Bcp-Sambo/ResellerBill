<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Models\Settings;

/**
 * Checks for a newer ResellerBill and installs it from the admin area.
 *
 * Safety, in the order it is applied:
 *  1. Only a release that is newer than the installed version is accepted (no downgrades).
 *  2. The zip must carry a valid signature from the publisher's key (PUBLIC_KEY). A zip that is
 *     altered, or signed by anyone else, is refused, even if it comes from the right web address.
 *  3. The zip is unpacked to a staging folder first. Unsafe paths (.., absolute, symlinks) are refused.
 *  4. A copy of the current code is kept in storage/backups before anything is replaced.
 *  5. Files are swapped one by one with the site paused (maintenance flag). If anything fails, the
 *     backup is put back, so a failed update never leaves a half-updated site.
 *
 * Never touched: config.php, your database, public/uploads, and anything in storage/ except .htaccess.
 * An .htaccess that already exists is never overwritten, because cPanel writes its own lines into it.
 */
final class Updater
{
    public const REPO = 'Bcp-Sambo/ResellerBill';
    /** Public half of the release signing key (hex). The secret half never leaves the publisher's computer. */
    public const PUBLIC_KEY = 'ee18a18b932eb0090b1e6794780fb653690dd8601595f535e87fcbc2af9e1e3b';

    public const MAX_DOWNLOAD = 25 * 1024 * 1024;
    private const MAX_UNPACKED = 80 * 1024 * 1024;
    private const MAX_FILE = 8 * 1024 * 1024;
    private const MAX_ENTRIES = 4000;
    private const KEEP_BACKUPS = 2;
    private const MAINTENANCE_SECONDS = 300;

    /** Code folders replaced by an update (a newer release may add more; they are picked up from the zip). */
    private const CODE_DIRS = ['app', 'views', 'migrations', 'vendor-lite', 'public', 'tools'];
    /** Folders in the zip that are never installed. */
    private const NEVER_DIRS = ['docs', 'tests', 'storage', '.git', '.github'];
    private const ROOT_FILES = ['.htaccess', 'VERSION', 'LICENSE', 'README.md', 'CHANGELOG.md', 'CONTRIBUTING.md'];
    /** Inside public/ only these folders are fully ours; anything else there (for example .well-known) is left alone. */
    private const PUBLIC_OWNED = ['public/assets', 'public/install'];
    /** Swapped first: if a host will not let these be replaced, the update stops before anything else has changed. */
    private const ENTRY_FILES = ['public/index.php', 'public/cron.php'];

    /** .htaccess files left as they were because they already exist and differ from the new ones. */
    private array $keptHtaccess = [];

    /** @param ?\Closure(string):void $onFile called after each file is installed (used by tests to simulate a crash) */
    public function __construct(
        private string $root,
        private Settings $settings,
        private ReleaseSource $source,
        private string $publicKey = self::PUBLIC_KEY,
        private ?\Closure $onFile = null,
    ) {}

    public static function isVersion(string $v): bool
    {
        return (bool) preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}$/', $v);
    }

    public function currentVersion(): string
    {
        $v = is_file($this->root . '/VERSION') ? trim((string) file_get_contents($this->root . '/VERSION')) : '';
        return self::isVersion($v) ? $v : '0.0.0';
    }

    // ---------------------------------------------------------------- checking

    /**
     * Asks the release source for the newest version and remembers the answer.
     * @return array{version:string, notes:string, zip_url:string, sig_url:string, page_url:string, checked_at:string}
     */
    public function check(): array
    {
        $rel = $this->source->latest();
        if (!self::isVersion((string) ($rel['version'] ?? ''))) {
            throw new UpdateException('The newest release has a version number this app does not understand.');
        }
        $info = [
            'version' => (string) $rel['version'],
            'notes' => mb_substr((string) $rel['notes'], 0, 6000),
            'zip_url' => (string) $rel['zip_url'],
            'sig_url' => (string) $rel['sig_url'],
            'page_url' => (string) $rel['page_url'],
            'checked_at' => gmdate('Y-m-d H:i:s'),
        ];
        $this->settings->set('update_info', (string) json_encode($info, JSON_UNESCAPED_SLASHES));
        $this->settings->set('update_checked_at', $info['checked_at']);
        return $info;
    }

    /** For the scheduler: checks at most twice a day, and never throws. */
    public function checkIfDue(int $everySeconds = 43200): string
    {
        $last = (string) $this->settings->get('update_checked_at', '');
        if ($last !== '' && (time() - (int) strtotime($last . ' UTC')) < $everySeconds) {
            return 'skipped (checked recently)';
        }
        // Record the attempt first, so a broken network is not retried every five minutes.
        $this->settings->set('update_checked_at', gmdate('Y-m-d H:i:s'));
        try {
            return 'latest release is ' . $this->check()['version'];
        } catch (\Throwable $e) {
            return 'could not check: ' . $e->getMessage();
        }
    }

    /** What the last check found, or null if it has never run. */
    public function cached(): ?array
    {
        $d = json_decode((string) $this->settings->get('update_info', ''), true);
        return (is_array($d) && self::isVersion((string) ($d['version'] ?? ''))) ? $d : null;
    }

    /** The cached release, only if it is newer than what is installed. */
    public function available(): ?array
    {
        $c = $this->cached();
        return ($c !== null && version_compare($c['version'], $this->currentVersion(), '>')) ? $c : null;
    }

    /**
     * What must be true on this server for an update to work.
     * @return list<array{label:string, ok:bool, hint:string}>
     */
    public function preflight(): array
    {
        $dirs = array_filter(self::CODE_DIRS, fn(string $d) => is_dir($this->root . '/' . $d));
        $unwritable = [];
        foreach ($dirs as $d) {
            if (!is_writable($this->root . '/' . $d)) {
                $unwritable[] = $d;
            }
        }
        if (!is_writable($this->root)) {
            $unwritable[] = '(main folder)';
        }
        $free = @disk_free_space($this->root . '/storage');
        return [
            ['label' => 'PHP zip support', 'ok' => class_exists(\ZipArchive::class), 'hint' => 'Ask your host to enable the PHP "zip" extension, or update by uploading the zip in cPanel.'],
            ['label' => 'PHP signature check (sodium)', 'ok' => function_exists('sodium_crypto_sign_verify_detached'), 'hint' => 'Ask your host to enable the PHP "sodium" extension. Without it a download cannot be verified, so updates are blocked.'],
            ['label' => 'Can download from GitHub (cURL)', 'ok' => function_exists('curl_init'), 'hint' => 'Ask your host to enable the PHP "curl" extension.'],
            ['label' => 'App files are writable', 'ok' => !$unwritable, 'hint' => $unwritable ? 'The web server cannot write to: ' . implode(', ', $unwritable) . '. In cPanel File Manager set those folders to 755.' : ''],
            ['label' => 'Storage folder is writable', 'ok' => is_dir($this->root . '/storage') && is_writable($this->root . '/storage'), 'hint' => 'Set the storage folder to 755 in cPanel File Manager.'],
            ['label' => 'Enough free disk space', 'ok' => $free === false || $free > 60 * 1024 * 1024, 'hint' => 'Free up some space in your hosting account (at least 60 MB).'],
        ];
    }

    /** @return string[] the hints of the failing checks */
    public function blockers(): array
    {
        $out = [];
        foreach ($this->preflight() as $c) {
            if (!$c['ok']) {
                $out[] = $c['label'] . ': ' . $c['hint'];
            }
        }
        return $out;
    }

    // ---------------------------------------------------------------- installing

    /**
     * Downloads, verifies and installs the cached newer release.
     * After this returns, new files are on disk: only classes already loaded may still be used in this request.
     * @return array{from:string, to:string, backup:string, kept:string[]}
     */
    public function apply(): array
    {
        $info = $this->available();
        if ($info === null) {
            throw new UpdateException('There is no newer version to install. Check for updates first.');
        }
        if ($info['zip_url'] === '' || $info['sig_url'] === '') {
            throw new UpdateException('This release has no signed update file, so it cannot be installed automatically. Download it from ' . $info['page_url'] . ' and upload it by hand.');
        }
        if ($blockers = $this->blockers()) {
            throw new UpdateException('This server is not ready for automatic updates. ' . $blockers[0]);
        }

        $lockFile = $this->root . '/storage/update.lock';
        $lock = @fopen($lockFile, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new UpdateException('Another update is already running. Wait a minute and try again.');
        }
        ignore_user_abort(true);
        @set_time_limit(300);
        // Load what this method needs later, before any file changes, so nothing is autoloaded from half-new code.
        class_exists(UpdateException::class);

        $from = $this->currentVersion();
        $work = $this->root . '/storage/update-work-' . bin2hex(random_bytes(4));
        $flag = $this->root . '/storage/maintenance.flag';
        $backup = '';
        $swapping = false;
        try {
            if (!@mkdir($work, 0755, true) && !is_dir($work)) {
                throw new UpdateException('Could not create a working folder in storage.');
            }
            $zipPath = $work . '/release.zip';
            $this->source->download($info['zip_url'], $zipPath, self::MAX_DOWNLOAD);
            $sigPath = $work . '/release.zip.sig';
            $this->source->download($info['sig_url'], $sigPath, 4096);
            $this->verifySignature($zipPath, $sigPath);

            $stage = $work . '/stage';
            $this->extract($zipPath, $stage);
            $this->checkStage($stage, $info['version']);

            $dirs = $this->dirsFor($stage);
            $backup = $this->makeBackup($from, $dirs);

            file_put_contents($flag, (string) time());
            $swapping = true;
            $this->sync($stage, $this->root, $dirs);
            $swapping = false;
        } catch (\Throwable $e) {
            if ($swapping && $backup !== '') {
                $stuck = [];
                try {
                    $stuck = $this->sync($backup, $this->root, $dirs, false);
                } catch (\Throwable) {
                    $stuck = ['(unknown)'];
                }
                if ($stuck) {
                    throw new UpdateException('The update failed and the automatic restore could not put back: ' . implode(', ', array_slice($stuck, 0, 5)) . '. Your previous files are all in storage/backups/' . basename($backup) . ' (copy them back over the site). Reason: ' . $e->getMessage());
                }
                throw new UpdateException('The update failed, so your previous version was put back. Nothing was lost. Reason: ' . $e->getMessage());
            }
            throw $e instanceof UpdateException ? $e : new UpdateException('The update failed before anything was changed. Reason: ' . $e->getMessage());
        } finally {
            @unlink($flag);
            $this->removeTree($work);
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $this->pruneBackups();
        if (!defined('RB_RESTART_REQUIRED')) {
            define('RB_RESTART_REQUIRED', true); // tells index.php not to run more code from the old/new mix in this request
        }
        return ['from' => $from, 'to' => $info['version'], 'backup' => basename($backup), 'kept' => array_values(array_unique($this->keptHtaccess))];
    }

    private function verifySignature(string $zipPath, string $sigPath): void
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            throw new UpdateException('This server cannot verify update signatures (PHP sodium is missing), so the update was not installed.');
        }
        $sigHex = trim((string) file_get_contents($sigPath));
        if (!preg_match('/^[0-9a-f]{128}$/', $sigHex) || !preg_match('/^[0-9a-f]{64}$/', $this->publicKey)) {
            throw new UpdateException('The signature file is not valid. The update was not installed.');
        }
        $ok = sodium_crypto_sign_verify_detached(sodium_hex2bin($sigHex), (string) file_get_contents($zipPath), sodium_hex2bin($this->publicKey));
        if (!$ok) {
            throw new UpdateException('The update file failed its security check (the signature does not match). Nothing was installed.');
        }
    }

    private function extract(string $zipPath, string $stage): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::RDONLY) !== true) {
            throw new UpdateException('The update file could not be opened.');
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
                throw new UpdateException('The update file does not look right (wrong number of files).');
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $name = (string) ($st['name'] ?? '');
                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === \ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000)) {
                    throw new UpdateException('The update file contains a link, so it was refused.');
                }
                if (!str_starts_with($name, 'resellerbill/') || !self::safePath(substr($name, 13))) {
                    throw new UpdateException('The update file contains an unsafe path, so it was refused.');
                }
                $rel = substr($name, 13);
                if (!$this->wanted($rel)) {
                    continue;
                }
                $size = (int) ($st['size'] ?? 0);
                $total += $size;
                if ($size > self::MAX_FILE || $total > self::MAX_UNPACKED) {
                    throw new UpdateException('The update file is larger than expected, so it was refused.');
                }
                $bytes = $zip->getFromIndex($i);
                if ($bytes === false) {
                    throw new UpdateException('Could not read a file inside the update.');
                }
                $dst = $stage . '/' . $rel;
                if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0755, true) && !is_dir(dirname($dst))) {
                    throw new UpdateException('Could not create a working folder in storage.');
                }
                file_put_contents($dst, $bytes);
            }
        } finally {
            $zip->close();
        }
    }

    /** No "..", no absolute or drive paths, no backslashes, no control characters. */
    public static function safePath(string $rel): bool
    {
        if ($rel === '' || strlen($rel) > 240 || preg_match('/[\x00-\x1f\\\\]/', $rel) || $rel[0] === '/') {
            return false;
        }
        foreach (explode('/', $rel) as $i => $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..' || ($i === 0 && str_contains($seg, ':'))) {
                return false;
            }
        }
        return true;
    }

    /** Which files from the zip get installed. */
    private function wanted(string $rel): bool
    {
        if (!str_contains($rel, '/')) {
            return in_array($rel, self::ROOT_FILES, true);
        }
        $top = explode('/', $rel)[0];
        if ($top === 'storage') {
            return basename($rel) === '.htaccess';
        }
        if (in_array($top, self::NEVER_DIRS, true) || str_starts_with($rel, 'public/uploads/')) {
            return false;
        }
        return true;
    }

    private function checkStage(string $stage, string $expected): void
    {
        $v = is_file($stage . '/VERSION') ? trim((string) file_get_contents($stage . '/VERSION')) : '';
        if ($v !== $expected) {
            throw new UpdateException('The update file is not the version it claims to be, so it was refused.');
        }
        if (version_compare($v, $this->currentVersion(), '<=')) {
            throw new UpdateException('The update file is not newer than your installed version, so it was refused.');
        }
        foreach (['app/bootstrap.php', 'app/routes.php', 'public/index.php', 'views/layouts/app.php'] as $must) {
            if (!is_file($stage . '/' . $must)) {
                throw new UpdateException('The update file is incomplete (missing ' . $must . '), so it was refused.');
            }
        }
        if (!is_dir($stage . '/migrations')) {
            throw new UpdateException('The update file is incomplete (missing migrations), so it was refused.');
        }
    }

    /** @return string[] top-level folders to manage: the usual ones plus any new ones the release brings */
    private function dirsFor(string $stage): array
    {
        $dirs = self::CODE_DIRS;
        foreach (scandir($stage) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_dir($stage . '/' . $entry) && !in_array($entry, self::NEVER_DIRS, true)) {
                $dirs[] = $entry;
            }
        }
        return array_values(array_unique($dirs));
    }

    private function makeBackup(string $version, array $dirs): string
    {
        $dir = $this->root . '/storage/backups/v' . $version . '-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(2));
        foreach ($this->listFiles($this->root, $dirs) as $rel) {
            $this->copyFile($this->root . '/' . $rel, $dir . '/' . $rel);
        }
        if (!is_dir($dir)) {
            throw new UpdateException('Could not make a backup of the current version, so nothing was changed.');
        }
        return $dir;
    }

    private function pruneBackups(): void
    {
        $base = $this->root . '/storage/backups';
        $dirs = glob($base . '/v*', GLOB_ONLYDIR) ?: [];
        usort($dirs, fn($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($dirs, self::KEEP_BACKUPS) as $old) {
            $this->removeTree($old);
        }
    }

    /**
     * Makes $to match $from for the managed files: copies every changed file across (one atomic rename each),
     * then removes files that no longer exist in $from, inside folders this app fully owns.
     * With $strict = false (used when putting the old version back) it carries on past a stuck file.
     * @return string[] files that could not be copied (always empty when strict)
     */
    private function sync(string $from, string $to, array $dirs, bool $strict = true): array
    {
        $new = $this->listFiles($from, $dirs);
        usort($new, fn(string $a, string $b) => (int) !in_array($a, self::ENTRY_FILES, true) <=> (int) !in_array($b, self::ENTRY_FILES, true));
        $failed = [];
        foreach ($new as $rel) {
            $dst = $to . '/' . $rel;
            if (basename($rel) === '.htaccess' && is_file($dst)) {
                if (@md5_file($dst) !== @md5_file($from . '/' . $rel)) {
                    $this->keptHtaccess[] = $rel;
                }
                continue;
            }
            try {
                $this->copyFile($from . '/' . $rel, $dst);
                if ($this->onFile !== null) {
                    ($this->onFile)($rel);
                }
            } catch (\RuntimeException $e) {
                if ($strict) {
                    throw $e;
                }
                $failed[] = $rel;
            }
        }
        $keep = array_flip($new);
        foreach ($this->listFiles($to, $dirs) as $rel) {
            if (!isset($keep[$rel]) && basename($rel) !== '.htaccess' && $this->owned($rel)) {
                @unlink($to . '/' . $rel);
            }
        }
        foreach ($dirs as $d) {
            if (is_dir($to . '/' . $d)) {
                $this->pruneEmptyDirs($to . '/' . $d);
            }
        }
        return $failed;
    }

    private function owned(string $rel): bool
    {
        if (!str_contains($rel, '/')) {
            return false;
        }
        if (str_starts_with($rel, 'public/')) {
            foreach (self::PUBLIC_OWNED as $p) {
                if (str_starts_with($rel, $p . '/')) {
                    return true;
                }
            }
            return false;
        }
        return explode('/', $rel)[0] !== 'storage';
    }

    private function copyFile(string $src, string $dst): void
    {
        if (is_file($dst) && filesize($dst) === filesize($src) && md5_file($dst) === md5_file($src)) {
            return; // already the same, leave it alone
        }
        $dir = dirname($dst);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('could not create a folder');
        }
        $tmp = $dst . '.rbnew';
        if (!@copy($src, $tmp)) {
            throw new \RuntimeException('could not write ' . basename($dst));
        }
        if (!@rename($tmp, $dst)) {
            // Windows will not swap out a script that is running at this moment, but it does let us write into it.
            $ok = @copy($tmp, $dst);
            @unlink($tmp);
            if (!$ok) {
                throw new \RuntimeException('could not replace ' . basename($dst));
            }
        }
    }

    /** @return string[] relative paths of the managed files that exist under $tree */
    private function listFiles(string $tree, array $dirs): array
    {
        $out = [];
        foreach ($dirs as $d) {
            if (!is_dir($tree . '/' . $d)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($tree . '/' . $d, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (!$f->isFile() || $f->isLink()) {
                    continue;
                }
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($tree) + 1));
                if (str_starts_with($rel, 'public/uploads/') || $f->getFilename() === 'error_log' || str_ends_with($rel, '.rbnew')) {
                    continue;
                }
                $out[] = $rel;
            }
        }
        foreach ([...self::ROOT_FILES, 'storage/.htaccess', 'storage/logs/.htaccess'] as $f) {
            if (is_file($tree . '/' . $f) && !is_link($tree . '/' . $f)) {
                $out[] = $f;
            }
        }
        sort($out);
        return $out;
    }

    private function pruneEmptyDirs(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $e) {
            if ($e !== '.' && $e !== '..' && is_dir($dir . '/' . $e) && !is_link($dir . '/' . $e)) {
                $this->pruneEmptyDirs($dir . '/' . $e);
                @rmdir($dir . '/' . $e); // only succeeds when empty
            }
        }
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $e) {
            if ($e === '.' || $e === '..') {
                continue;
            }
            $p = $dir . '/' . $e;
            (is_dir($p) && !is_link($p)) ? $this->removeTree($p) : @unlink($p);
        }
        @rmdir($dir);
    }
}
