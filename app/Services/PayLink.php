<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

/**
 * The "Pay now" link in invoice emails. It is signed with the site's secret key, so it works for exactly one invoice
 * without logging in, and cannot be guessed or changed to open another invoice. It shows the amount and a Pay button, nothing personal.
 */
final class PayLink
{
    public function __construct(private string $secret) {}

    public function sign(int $invoiceId): string
    {
        return substr(hash_hmac('sha256', 'invoice-pay:' . $invoiceId, $this->secret), 0, 32);
    }

    public function valid(int $invoiceId, string $sig): bool
    {
        return $invoiceId > 0 && preg_match('/^[a-f0-9]{32}$/', $sig) === 1 && hash_equals($this->sign($invoiceId), $sig);
    }

    public function url(string $baseUrl, int $invoiceId): string
    {
        return rtrim($baseUrl, '/') . '/pay/' . $invoiceId . '/' . $this->sign($invoiceId);
    }
}
