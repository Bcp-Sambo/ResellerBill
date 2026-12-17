<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

final class Format
{
    /** "2026-12-20" -> "20 Dec 2026" */
    public static function date(?string $ymd): string
    {
        if ($ymd === null || $ymd === '') {
            return '';
        }
        $d = \DateTime::createFromFormat('!Y-m-d', substr($ymd, 0, 10));
        return $d ? $d->format('j M Y') : '';
    }

    /** Today's date (Y-m-d) in the given timezone. Due dates are plain dates, compared in the admin's timezone. */
    public static function today(string $timezone = 'Africa/Lagos'): string
    {
        try {
            return (new \DateTimeImmutable('now', new \DateTimeZone($timezone)))->format('Y-m-d');
        } catch (\Exception) {
            return gmdate('Y-m-d');
        }
    }

    /** Whole days from $from to $to (negative when $to is earlier). */
    public static function daysBetween(string $from, string $to): int
    {
        $a = new \DateTimeImmutable($from);
        $b = new \DateTimeImmutable($to);
        return (int) $a->diff($b)->format('%r%a');
    }
}
