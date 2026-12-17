<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Models\Settings;

/**
 * The owner's images: logo, dark-mode logo and favicon. PNG, JPG or WebP (the favicon may also be ICO).
 * Never SVG, which can carry scripts. File names are always generated here.
 */
final class Branding
{
    public const MAX_BYTES = 524288;
    /** slot => [setting key, file name prefix, max pixels] */
    public const SLOTS = [
        'logo' => ['logo_file', 'logo', 3000],
        'logo_dark' => ['logo_dark_file', 'logodark', 3000],
        'favicon' => ['favicon_file', 'favicon', 512],
    ];
    private const TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];

    public function __construct(private Settings $settings, private string $root) {}

    public function file(string $slot = 'logo'): string
    {
        $f = (string) $this->settings->get(self::SLOTS[$slot][0], '');
        return $f !== '' && is_file($this->dir() . '/' . $f) ? $f : '';
    }

    /** Full path of the stored image for a slot, or '' when none is set. */
    public function path(string $slot = 'logo'): string
    {
        $f = $this->file($slot);
        return $f === '' ? '' : $this->dir() . '/' . $f;
    }

    /** @return string an error in plain words, or '' when the image was saved */
    public function saveFromPath(string $tmpPath, int $size, string $slot = 'logo'): string
    {
        [$key, $prefix, $maxPx] = self::SLOTS[$slot];
        $what = $slot === 'favicon' ? 'favicon' : 'logo';
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return "The $what must be smaller than 500 KB.";
        }
        $info = @getimagesize($tmpPath);
        $types = self::TYPES + ($slot === 'favicon' ? [IMAGETYPE_ICO => 'ico'] : []);
        if ($info === false || !isset($types[$info[2]])) {
            return $slot === 'favicon' ? 'The favicon must be a PNG, ICO, JPG or WebP image.' : 'The logo must be a PNG, JPG or WebP image.';
        }
        if ($info[0] > $maxPx || $info[1] > $maxPx) {
            return "The $what is too large. Use an image up to $maxPx pixels wide.";
        }
        $dir = $this->dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return 'Could not create the uploads folder. Check that the public folder is writable.';
        }
        @file_put_contents($dir . '/.htaccess', "<FilesMatch \"\\.(php|phtml|phar|html?)$\">\n  Require all denied\n</FilesMatch>\n");
        $name = $prefix . '-' . bin2hex(random_bytes(5)) . '.' . $types[$info[2]];
        if (!@copy($tmpPath, $dir . '/' . $name)) {
            return "Could not save the $what. Check that the uploads folder is writable.";
        }
        $this->remove($slot);
        $this->settings->set($key, $name);
        return '';
    }

    public function remove(string $slot = 'logo'): void
    {
        [$key] = self::SLOTS[$slot];
        $old = (string) $this->settings->get($key, '');
        if ($old !== '' && preg_match('/^(logo|logodark|favicon)-[a-f0-9]+\.(png|jpg|webp|ico)$/', $old)) {
            @unlink($this->dir() . '/' . $old);
        }
        $this->settings->set($key, '');
    }

    private function dir(): string
    {
        return $this->root . '/public/uploads';
    }
}
