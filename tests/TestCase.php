<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests;

/** Minimal dependency-free test base so contributors need no Composer. */
abstract class TestCase
{
    protected function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ' got ' . var_export($actual, true));
        }
    }

    protected function assertTrue(bool $v, string $msg = ''): void
    {
        $this->assertSame(true, $v, $msg);
    }

    protected function expectException(string $class, callable $fn, ?string $messageContains = null): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            if (!($e instanceof $class)) {
                throw new \RuntimeException("expected $class, got " . get_class($e) . ': ' . $e->getMessage());
            }
            if ($messageContains !== null && !str_contains($e->getMessage(), $messageContains)) {
                throw new \RuntimeException("exception message '{$e->getMessage()}' lacks '$messageContains'");
            }
            return;
        }
        throw new \RuntimeException("expected $class, nothing thrown");
    }
}

/** Thrown by a test that cannot run here (for example no local MySQL). Counted as skipped, not failed. */
final class SkipException extends \RuntimeException {}
