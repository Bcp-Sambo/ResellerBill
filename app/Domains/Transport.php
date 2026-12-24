<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Domains;

/** The network calls a lookup needs, so tests can use canned answers. */
interface Transport
{
    /** GET over HTTPS. @return array{status:int, body:string} @throws \RuntimeException when no answer arrives */
    public function get(string $url): array;

    /** One WHOIS question on port 43. @throws \RuntimeException when the server cannot be reached */
    public function whois(string $server, string $query): string;
}
