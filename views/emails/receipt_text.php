<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;
?>
Hi <?= $inv['client_name'] ?>,

Thank you. We received your payment of <?= Money::format((int) $inv['total_kobo']) ?> for invoice <?= $inv['number'] ?><?= $inv['paid_at'] ? ' on ' . Format::date($inv['paid_at']) : '' ?>.

View receipt: <?= $link ?>

Thank you for choosing <?= $company ?>.
