<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Whm;

/** For WHM calls that carry a secret, which must go in the request body and never in the address. */
interface PostingHttp extends Http
{
    /** @param string[] $headers @return array{status:int, body:string} */
    public function post(string $url, array $headers, string $body): array;
}
