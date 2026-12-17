<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Gateways;

interface GatewayHttp
{
    /** @param string[] $headers @return array{status:int, body:string} */
    public function request(string $method, string $url, array $headers, ?string $body = null): array;
}
