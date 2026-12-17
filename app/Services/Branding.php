<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Models\Settings;

/** The owner's logo. PNG, JPG or WebP only (never SVG, which can carry scripts); the file name is always generated here. */
final class Branding
{
    public const MAX_BYTES = 524288;
    private const TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];

    public function __construct(private Settings $settings, private string $root) {}

    public function file(): string
    {
        $f = (string) $this->settings->get('logo_file', '');
        return $f !== '' && is_file($this->dir() . '/' . $f) ? $f : '';
    }

    /** @return string an error in plain words, or '' when the logo was saved */
    public function saveFromPath(string $tmpPath, int $size): string
    {
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return 'The logo must be smaller than 500 KB.';
        }
        $info = @getimagesize($tmpPath);
        if ($info === false || !isset(self::TYPES[$info[2]])) {
            return 'The logo must be a PNG, JPG or WebP image.';
        }
        if ($info[0] > 3000 || $info[1] > 3000) {
            return 'The logo is too large. Use an image up to 3000 pixels wide.';
        }
        $dir = $this->dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return 'Could not create the uploads folder. Check that the public folder is writable.';
        }
        @file_put_contents($dir . '/.htaccess', "<FilesMatch \"\\.(php|phtml|phar|html?)$\">\n  Require all denied\n</FilesMatch>\n");
        $name = 'logo-' . bin2hex(random_bytes(5)) . '.' . self::TYPES[$info[2]];
        if (!@copy($tmpPath, $dir . '/' . $name)) {
            return 'Could not save the logo. Check that the uploads folder is writable.';
        }
        $this->remove();
        $this->settings->set('logo_file', $name);
        return '';
    }

    public function remove(): void
    {
        $old = (string) $this->settings->get('logo_file', '');
        if ($old !== '' && preg_match('/^logo-[a-f0-9]+\.(png|jpg|webp)$/', $old)) {
            @unlink($this->dir() . '/' . $old);
        }
        $this->settings->set('logo_file', '');
    }

    private function dir(): string
    {
        return $this->root . '/public/uploads';
    }
}
