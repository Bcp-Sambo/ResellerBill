<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

/** Money is integer kobo everywhere. Never use floats. */
final class Money
{
    /** "2,500" or "₦48,500.50" -> kobo. Returns null for empty or invalid input. */
    public static function parseNaira(string $input): ?int
    {
        $s = str_replace([',', ' ', '₦', "\u{00A0}"], '', trim($input));
        if (!preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $s, $m)) {
            return null;
        }
        $kobo = str_pad($m[2] ?? '', 2, '0');
        return (int) $m[1] * 100 + (int) $kobo;
    }

    /** 4850000 -> "₦48,500"; 250 -> "₦2.50" */
    public static function format(int $kobo): string
    {
        $naira = intdiv($kobo, 100);
        $rest = $kobo % 100;
        return '₦' . number_format($naira) . ($rest > 0 ? '.' . str_pad((string) $rest, 2, '0', STR_PAD_LEFT) : '');
    }

    /** kobo -> "2500" or "2500.50" for filling a form field. */
    public static function plain(?int $kobo): string
    {
        if ($kobo === null) {
            return '';
        }
        $rest = $kobo % 100;
        return (string) intdiv($kobo, 100) . ($rest > 0 ? '.' . str_pad((string) $rest, 2, '0', STR_PAD_LEFT) : '');
    }
}
