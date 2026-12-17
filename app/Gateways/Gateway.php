<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Gateways;

interface Gateway
{
    public function name(): string;

    /** Starts a hosted checkout and returns the URL to send the customer to. @throws GatewayException */
    public function initialize(string $reference, int $amountKobo, string $email, string $callbackUrl): string;

    /**
     * Asks the provider what really happened to a transaction. Never trust the browser or the webhook body alone.
     * @return array{paid:bool, amount_kobo:int, currency:string, reference:string, raw:string}
     * @throws GatewayException when the provider cannot be reached (the caller should retry later)
     */
    public function verify(string $reference): array;

    /** Checks the webhook signature against the RAW request body. */
    public function validSignature(string $rawBody, string $signature): bool;

    /** @return array{event:string, reference:string}|null null when the body is not a usable event */
    public function parseWebhook(string $rawBody): ?array;
}
