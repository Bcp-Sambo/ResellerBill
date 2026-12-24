<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Whm;

final class CurlHttp implements PostingHttp
{
    public function __construct(private int $timeout = 20, private bool $verifyTls = true) {}

    public function get(string $url, array $headers): array
    {
        return $this->send($url, $headers, null);
    }

    public function post(string $url, array $headers, #[\SensitiveParameter] string $body): array
    {
        return $this->send($url, $headers, $body);
    }

    private function send(string $url, array $headers, #[\SensitiveParameter] ?string $post): array
    {
        $ch = curl_init($url);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => $this->verifyTls,
            CURLOPT_SSL_VERIFYHOST => $this->verifyTls ? 2 : 0,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new WhmException('Connection failed: ' . $err);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return ['status' => $status, 'body' => (string) $body];
    }
}
