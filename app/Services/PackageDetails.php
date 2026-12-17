<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Format;

/** What the owner can edit about a package, and the feature lines customers see on the order page. */
final class PackageDetails
{
    public const MAX_FEATURES = 10;

    /**
     * @param array<string,mixed> $in
     * @return array{values:array{name:string,features:string}, errors:array<string,string>}
     */
    public static function validate(array $in): array
    {
        $name = isset($in['name']) && is_string($in['name']) ? trim(preg_replace('/\s+/', ' ', $in['name'])) : '';
        $lines = [];
        $raw = isset($in['features']) && is_string($in['features']) ? $in['features'] : '';
        foreach (preg_split('/\R/', $raw) ?: [] as $l) {
            $l = trim(preg_replace('/\s+/', ' ', $l));
            if ($l !== '') {
                $lines[] = $l;
            }
        }
        $err = [];
        if ($name === '' || mb_strlen($name) > 60) {
            $err['name'] = 'Enter a package name of up to 60 characters.';
        }
        if (count($lines) > self::MAX_FEATURES) {
            $err['features'] = 'Use at most ' . self::MAX_FEATURES . ' lines.';
        }
        foreach ($lines as $l) {
            if (mb_strlen($l) > 80) {
                $err['features'] = 'Each line can be up to 80 characters.';
                break;
            }
        }
        return ['values' => ['name' => $name, 'features' => implode("\n", $lines)], 'errors' => $err];
    }

    /**
     * Monthly and yearly price text from the form. A yearly price left empty becomes 12 x monthly.
     * @param array<string,mixed> $in
     * @return array{monthly:?int, yearly:?int, errors:array<string,string>}
     */
    public static function validatePrices(array $in): array
    {
        $err = [];
        $parse = function (string $field) use ($in, &$err): ?int {
            $raw = trim((string) ($in[$field] ?? ''));
            if ($raw === '') {
                return null;
            }
            $k = \ResellerBill\Core\Money::parseNaira($raw);
            if ($k === null) {
                $err[$field] = 'Enter an amount in naira, for example 25,000.';
            }
            return $k;
        };
        $m = $parse('monthly');
        $y = $parse('yearly');
        if ($y === null && $m !== null && $m > 0 && !isset($err['yearly'])) {
            $y = $m * 12;
        }
        return ['monthly' => $m, 'yearly' => $y, 'errors' => $err];
    }

    /**
     * The lines shown on a package card: the owner's own text, or the numbers WHM reported.
     * @param array<string,mixed> $p a packages row
     * @return string[]
     */
    public static function lines(array $p): array
    {
        $own = trim((string) ($p['features'] ?? ''));
        if ($own !== '') {
            return preg_split('/\R/', $own) ?: [];
        }
        return [
            !empty($p['disk_mb']) ? Format::size((int) $p['disk_mb']) . ' disk' : 'Unlimited disk',
            !empty($p['email_accounts']) ? (int) $p['email_accounts'] . ((int) $p['email_accounts'] === 1 ? ' email account' : ' email accounts') : 'Unlimited email accounts',
            !empty($p['domains']) ? (int) $p['domains'] . ((int) $p['domains'] === 1 ? ' domain' : ' domains') : 'Unlimited domains',
        ];
    }
}
