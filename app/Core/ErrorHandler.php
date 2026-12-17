<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

/** Friendly page for visitors; full details go to storage/logs only. */
final class ErrorHandler
{
    public static function register(string $logDir): void
    {
        ini_set('display_errors', '0');
        set_exception_handler(function (\Throwable $e) use ($logDir): void {
            $line = gmdate('c') . ' ' . get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() . "\n";
            @file_put_contents($logDir . '/app.log', $line, FILE_APPEND | LOCK_EX);
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/html; charset=utf-8');
            }
            echo '<!doctype html><meta charset="utf-8"><title>Something went wrong</title><p style="font-family:sans-serif;margin:2rem">Something went wrong. Please try again in a moment.</p>';
        });
    }
}
