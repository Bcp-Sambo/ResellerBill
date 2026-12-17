<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;
?>
<div style="font-family:Arial,sans-serif;color:#0F172A;max-width:560px">
<p>Hi <?= e($inv['client_name']) ?>,</p>
<p>Thank you. We received your payment of <b><?= e(Money::format((int) $inv['total_kobo'])) ?></b> for invoice <b><?= e($inv['number']) ?></b><?= $inv['paid_at'] ? ' on ' . e(Format::date($inv['paid_at'])) : '' ?>.</p>
<p><a href="<?= e($link) ?>" style="display:inline-block;background:#3344DD;color:#fff;padding:12px 22px;border-radius:10px;text-decoration:none;font-weight:bold">View receipt</a></p>
<?php if (!empty($hasPdf)): ?><p style="color:#5B6478;font-size:13px">A PDF receipt is attached.</p><?php endif; ?>
<p style="color:#5B6478;font-size:13px">Thank you for choosing <?= e($company) ?>.</p>
</div>
