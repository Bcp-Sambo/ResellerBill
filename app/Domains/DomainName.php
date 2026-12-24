<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Domains;

/** Cleans what people paste into a plain registrable domain name. */
final class DomainName
{
    /** "https://WWW.Example.com/path" -> "example.com". Null when it is not a domain name. */
    public static function normalise(string $input): ?string
    {
        $s = mb_strtolower(trim($input), 'UTF-8');
        $s = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $s);
        $s = (string) preg_replace('#[/?\#].*$#s', '', $s);
        $s = (string) preg_replace('#:\d+$#', '', $s);
        $s = rtrim($s, '.');
        if (str_starts_with($s, 'www.') && substr_count($s, '.') > 1) {
            $s = substr($s, 4);
        }
        if ($s === '' || str_contains($s, '@') || preg_match('/\s/u', $s)) {
            return null;
        }
        $labels = [];
        foreach (explode('.', $s) as $label) {
            if (preg_match('/[^\x00-\x7F]/', $label)) {
                if (!preg_match('/^[\p{L}\p{M}\p{N}-]+$/u', $label)) {
                    return null;
                }
                $label = 'xn--' . self::punycode($label);
            }
            if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $label)) {
                return null;
            }
            $labels[] = $label;
        }
        $last = end($labels);
        if (count($labels) < 2 || strlen($last) < 2 || ctype_digit($last)) {
            return null;
        }
        $out = implode('.', $labels);
        return strlen($out) <= 253 ? $out : null;
    }

    /** Every extension of a name, longest first: "a.com.ng" -> ["com.ng", "ng"]. @return string[] */
    public static function extensions(string $domain): array
    {
        $parts = explode('.', $domain);
        $out = [];
        for ($i = 1; $i < count($parts); $i++) {
            $out[] = implode('.', array_slice($parts, $i));
        }
        return $out;
    }

    /** RFC 3492 punycode, so non-English domains work on hosts without the intl extension. */
    private static function punycode(string $label): string
    {
        $cps = array_map(fn(string $c) => mb_ord($c, 'UTF-8'), mb_str_split($label, 1, 'UTF-8'));
        $out = '';
        foreach ($cps as $c) {
            if ($c < 128) {
                $out .= chr($c);
            }
        }
        $b = $h = strlen($out);
        if ($b > 0) {
            $out .= '-';
        }
        $n = 128;
        $delta = 0;
        $bias = 72;
        $digit = fn(int $d): string => chr($d < 26 ? 97 + $d : 22 + $d);
        while ($h < count($cps)) {
            $m = min(array_filter($cps, fn(int $c) => $c >= $n));
            $delta += ($m - $n) * ($h + 1);
            $n = $m;
            foreach ($cps as $c) {
                if ($c < $n) {
                    $delta++;
                }
                if ($c !== $n) {
                    continue;
                }
                $q = $delta;
                for ($k = 36; ; $k += 36) {
                    $t = $k <= $bias ? 1 : ($k >= $bias + 26 ? 26 : $k - $bias);
                    if ($q < $t) {
                        break;
                    }
                    $out .= $digit($t + ($q - $t) % (36 - $t));
                    $q = intdiv($q - $t, 36 - $t);
                }
                $out .= $digit($q);
                $delta = $h === $b ? intdiv($delta, 700) : intdiv($delta, 2);
                $delta += intdiv($delta, $h + 1);
                for ($k = 0; $delta > 455; $k += 36) {
                    $delta = intdiv($delta, 35);
                }
                $bias = $k + intdiv(36 * $delta, $delta + 38);
                $delta = 0;
                $h++;
            }
            $delta++;
            $n++;
        }
        return $out;
    }
}
