<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Gateways;

/** The payment provider could not be reached or answered with an error. Never carries a secret key. */
final class GatewayException extends \RuntimeException {}
