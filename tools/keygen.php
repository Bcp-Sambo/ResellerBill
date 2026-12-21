<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);
/**
 * Makes the key pair that signs your releases. Run it ONCE.
 * Usage: php tools/keygen.php
 *
 * The secret key is saved outside the project (never commit it, never upload it, never share it).
 * The public key is printed: paste it into PUBLIC_KEY in app/Services/Updater.php.
 */
if (!function_exists('sodium_crypto_sign_keypair')) {
    fwrite(STDERR, "The PHP sodium extension is needed.\n");
    exit(1);
}
$path = getenv('RB_SIGNING_KEY_FILE') ?: ((getenv('USERPROFILE') ?: getenv('HOME') ?: '.') . '/.resellerbill/release-signing.key');
if (is_file($path)) {
    fwrite(STDERR, "A signing key already exists at $path. Not overwriting it.\n");
    exit(1);
}
@mkdir(dirname($path), 0700, true);
$pair = sodium_crypto_sign_keypair();
file_put_contents($path, sodium_bin2hex(sodium_crypto_sign_secretkey($pair)) . "\n");
@chmod($path, 0600);
echo "Secret key saved to: $path\n";
echo "Back it up somewhere private. If you lose it, installs cannot trust new releases.\n\n";
echo "Public key (paste into app/Services/Updater.php, PUBLIC_KEY):\n";
echo sodium_bin2hex(sodium_crypto_sign_publickey($pair)) . "\n";
