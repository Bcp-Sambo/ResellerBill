<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Whm;

interface Http
{
    /** @param string[] $headers @return array{status:int, body:string} */
    public function get(string $url, array $headers): array;
}
