<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);
/**
 * Builds resellerbill-<version>.zip, the file you upload to cPanel.
 * Usage: php tools/build.php
 * Only files that git tracks are packed, so config.php, logs and local files can never leak in.
 */
if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "Cannot build: the PHP zip extension is not loaded (try: php -d extension=zip tools/build.php).\n");
    exit(1);
}
$root = dirname(__DIR__);
$version = trim((string) file_get_contents($root . '/VERSION'));
foreach (['LICENSE', 'README.md', 'CHANGELOG.md'] as $must) {
    if (!is_file("$root/$must")) {
        fwrite(STDERR, "Cannot build: $must is missing.\n");
        exit(1);
    }
}
$list = [];
exec('git -C ' . escapeshellarg($root) . ' ls-files', $list, $code);
if ($code !== 0 || !$list) {
    fwrite(STDERR, "Cannot build: this must run inside the git repository.\n");
    exit(1);
}
// Safety net: every code file on disk must be tracked, or the zip would be missing it (this once hid a class behind a .gitignore rule).
$tracked = array_flip($list);
foreach (['app', 'public', 'views', 'migrations', 'vendor-lite'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        if (str_starts_with($rel, 'public/uploads/')) {
            continue; // the owner's own logo and favicon; never packed
        }
        if (!isset($tracked[$rel])) {
            fwrite(STDERR, "Cannot build: $rel exists but git does not track it. Run: git add $rel\n");
            exit(1);
        }
    }
}
$skip = '#^(tests/|docs/|tools/m0-probe\.php$|\.gitignore$|\.git)#';
$zipPath = "$root/resellerbill-$version.zip";
@unlink($zipPath);
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "Cannot create $zipPath\n");
    exit(1);
}
$n = 0;
foreach ($list as $rel) {
    if (preg_match($skip, $rel) || !is_file("$root/$rel")) {
        continue;
    }
    $zip->addFile("$root/$rel", "resellerbill/$rel");
    $n++;
}
$zip->addEmptyDir('resellerbill/storage/logs');
$zip->addFromString('resellerbill/storage/logs/.htaccess', "Require all denied\n");
$zip->close();
printf("Built %s with %d files (%.1f KB)\n", basename($zipPath), $n, filesize($zipPath) / 1024);
echo "Next: php tools/sign.php " . basename($zipPath) . "  (then upload the .zip and the .zip.sig to the release)\n";
