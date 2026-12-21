<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);
/**
 * Signs a release zip so installs will accept it as an automatic update.
 * Usage: php tools/sign.php resellerbill-1.1.0.zip
 * Writes resellerbill-1.1.0.zip.sig next to it. Upload BOTH files to the GitHub release.
 */
if (!function_exists('sodium_crypto_sign_detached')) {
    fwrite(STDERR, "The PHP sodium extension is needed.\n");
    exit(1);
}
$zip = $argv[1] ?? '';
if ($zip === '' || !is_file($zip)) {
    fwrite(STDERR, "Usage: php tools/sign.php <release.zip>\n");
    exit(1);
}
$keyFile = getenv('RB_SIGNING_KEY_FILE') ?: ((getenv('USERPROFILE') ?: getenv('HOME') ?: '.') . '/.resellerbill/release-signing.key');
$hex = is_file($keyFile) ? trim((string) file_get_contents($keyFile)) : '';
if (!preg_match('/^[0-9a-f]{128}$/', $hex)) {
    fwrite(STDERR, "No usable signing key at $keyFile. Run: php tools/keygen.php\n");
    exit(1);
}
$sig = sodium_crypto_sign_detached((string) file_get_contents($zip), sodium_hex2bin($hex));
file_put_contents($zip . '.sig', sodium_bin2hex($sig) . "\n");
echo "Signed: $zip.sig\n";
