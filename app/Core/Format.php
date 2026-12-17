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

    /** Adds one billing cycle to a date. Month ends are clamped: 31 Jan + 1 month = 28 Feb. */
    public static function addCycle(string $ymd, string $cycle): string
    {
        $d = new \DateTimeImmutable($ymd);
        $months = $cycle === 'yearly' ? 12 : 1;
        $y = (int) $d->format('Y');
        $m = (int) $d->format('n') + $months;
        $y += intdiv($m - 1, 12);
        $m = ($m - 1) % 12 + 1;
        $last = (int) (new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m)))->format('t');
        return sprintf('%04d-%02d-%02d', $y, $m, min((int) $d->format('j'), $last));
    }

    /** 240 -> "4 min", 7300 -> "2 hours", 90000 -> "1 day" */
    public static function duration(int $seconds): string
    {
        if ($seconds < 90) {
            return 'a moment';
        }
        if ($seconds < 3600 * 1.5) {
            return round($seconds / 60) . ' min';
        }
        if ($seconds < 86400 * 1.5) {
            $h = (int) round($seconds / 3600);
            return $h . ' hour' . ($h === 1 ? '' : 's');
        }
        $d = (int) round($seconds / 86400);
        return $d . ' day' . ($d === 1 ? '' : 's');
    }

    /** Disk size from megabytes: 512 MB, 10 GB. */
    public static function size(int $mb): string
    {
        return $mb >= 1024 ? rtrim(rtrim(number_format($mb / 1024, 1), '0'), '.') . ' GB' : $mb . ' MB';
    }
}
