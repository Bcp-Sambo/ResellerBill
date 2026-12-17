<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

final class Config
{
    /** @param array<string,mixed> $values */
    public function __construct(private array $values) {}

    public static function load(string $file): self
    {
        $values = is_file($file) ? require $file : null;
        if (!is_array($values)) {
            throw new \RuntimeException('config.php is missing or invalid');
        }
        return new self($values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }
}
