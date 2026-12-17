<?php // SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Money; ?>
<div style="font-family:Arial,sans-serif;color:#0F172A;max-width:560px">
<p>Hi <?= e($s['name']) ?>,</p>
<p>Your hosting for <b><?= e($s['domain']) ?></b> has been suspended because<?= $inv ? ' invoice <b>' . e($inv['number']) . '</b> (' . e(Money::format((int) $inv['total_kobo'])) . ')' : ' an invoice' ?> was not paid.</p>
<p>Your website and email will stay offline until the invoice is paid. Your files are safe. As soon as payment is confirmed, your hosting switches back on automatically.</p>
<p><a href="<?= e($link) ?>" style="display:inline-block;background:#3344DD;color:#fff;padding:12px 22px;border-radius:10px;text-decoration:none;font-weight:bold">Pay now</a></p>
<p style="color:#5B6478;font-size:13px">If you have already paid, please reply to this email. <?= e($company) ?></p>
</div>
