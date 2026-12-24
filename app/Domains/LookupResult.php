<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Domains;

/**
 * What a registry told us. Status "unknown" means "could not check": it never means expired or free.
 */
final class LookupResult
{
    public function __construct(
        public readonly string $domain,
        public readonly string $status,           // registered | unregistered | unknown
        public readonly ?string $expiresAt = null, // Y-m-d, UTC
        public readonly ?string $registrar = null,
        public readonly ?string $error = null,
    ) {}
}
