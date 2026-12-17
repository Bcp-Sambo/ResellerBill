<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

/** HTML-escape a value for output. Use in every template. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
