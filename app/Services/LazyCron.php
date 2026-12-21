<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\App;

/**
 * Fallback for when the real cron job is missing: if the scheduler has not run for 10 minutes,
 * run it once at the end of an ordinary request (after the response has been sent).
 */
final class LazyCron
{
    public const AFTER_SECONDS = 600;

    public static function due(?string $lastCronAt, ?int $now = null): bool
    {
        if ($lastCronAt === null || $lastCronAt === '') {
            return true;
        }
        $last = strtotime($lastCronAt . ' UTC');
        return $last === false || (($now ?? time()) - $last) >= self::AFTER_SECONDS;
    }

    public static function maybeRun(App $app): void
    {
        try {
            if (!self::due($app->settings()->get('last_cron_at'))) {
                return;
            }
            ignore_user_abort(true);
            set_time_limit(120);
            $app->scheduler()->run('visit'); // the lock inside stops overlapping runs
        } catch (\Throwable $e) {
            @file_put_contents($app->root . '/storage/logs/cron.log', gmdate('c') . ' lazy cron: ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
        }
    }
}
