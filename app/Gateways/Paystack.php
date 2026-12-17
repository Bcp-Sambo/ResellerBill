<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Gateways;

/** Paystack: amounts are in kobo, so no conversion is needed. */
final class Paystack implements Gateway
{
    private const API = 'https://api.paystack.co';

    public function __construct(private string $secretKey, private GatewayHttp $http) {}

    public function name(): string
    {
        return 'paystack';
    }

    public function isTestKey(): bool
    {
        return str_starts_with($this->secretKey, 'sk_test_');
    }

    public function initialize(string $reference, int $amountKobo, string $email, string $callbackUrl): string
    {
        $res = $this->call('POST', '/transaction/initialize', json_encode([
            'email' => $email,
            'amount' => $amountKobo,
            'currency' => 'NGN',
            'reference' => $reference,
            'callback_url' => $callbackUrl,
        ], JSON_THROW_ON_ERROR));
        $url = $res['data']['authorization_url'] ?? '';
        if (!is_string($url) || !str_starts_with($url, 'https://')) {
            throw new GatewayException('Paystack did not return a checkout link.');
        }
        return $url;
    }

    public function verify(string $reference): array
    {
        $res = $this->call('GET', '/transaction/verify/' . rawurlencode($reference));
        $d = $res['data'] ?? [];
        return [
            'paid' => ($d['status'] ?? '') === 'success',
            'amount_kobo' => (int) ($d['amount'] ?? 0),
            'currency' => strtoupper((string) ($d['currency'] ?? '')),
            'reference' => (string) ($d['reference'] ?? ''),
            'raw' => json_encode($res) ?: '',
        ];
    }

    /** Cheap call used by the Settings "Test" button: succeeds only with a valid secret key. */
    public function ping(): void
    {
        $this->call('GET', '/balance');
    }

    public function validSignature(string $rawBody, string $signature): bool
    {
        if ($signature === '' || $this->secretKey === '') {
            return false;
        }
        return hash_equals(hash_hmac('sha512', $rawBody, $this->secretKey), strtolower($signature));
    }

    public function parseWebhook(string $rawBody): ?array
    {
        $j = json_decode($rawBody, true);
        if (!is_array($j) || !is_string($j['event'] ?? null)) {
            return null;
        }
        $ref = $j['data']['reference'] ?? null;
        return is_string($ref) && $ref !== '' ? ['event' => $j['event'], 'reference' => $ref] : null;
    }

    /** @return array<string,mixed> */
    private function call(string $method, string $path, ?string $body = null): array
    {
        $headers = ['Authorization: Bearer ' . $this->secretKey, 'Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        $r = $this->http->request($method, self::API . $path, $headers, $body);
        $j = json_decode($r['body'], true);
        if (!is_array($j)) {
            throw new GatewayException('Paystack sent an unreadable answer (HTTP ' . $r['status'] . ').');
        }
        if ($r['status'] === 401) {
            throw new GatewayException('Paystack rejected the secret key. Check it in Settings.');
        }
        if ($r['status'] >= 400 || ($j['status'] ?? false) !== true) {
            throw new GatewayException('Paystack said: ' . (string) ($j['message'] ?? 'request failed'));
        }
        return $j;
    }
}
