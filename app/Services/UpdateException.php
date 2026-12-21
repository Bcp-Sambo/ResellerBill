<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

/** A problem during an update check or install. The message is written for the admin to read. */
final class UpdateException extends \RuntimeException {}
