<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

final class Csrf
{
    /** @param array<string,mixed> $session usually $_SESSION, passed by reference */
    public function __construct(private array &$session) {}

    public function token(): string
    {
        if (empty($this->session['_csrf']) || !is_string($this->session['_csrf'])) {
            $this->session['_csrf'] = bin2hex(random_bytes(32));
        }
        return $this->session['_csrf'];
    }

    public function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e($this->token()) . '">';
    }

    public function verify(?string $submitted): bool
    {
        $known = $this->session['_csrf'] ?? '';
        return is_string($known) && $known !== '' && is_string($submitted) && hash_equals($known, $submitted);
    }
}
