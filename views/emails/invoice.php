<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;
?>
<div style="font-family:Arial,sans-serif;color:#0F172A;max-width:560px">
<p>Hi <?= e($inv['client_name']) ?>,</p>
<?php if ($kind === 'overdue'): ?>
<p>Invoice <b><?= e($inv['number']) ?></b> from <?= e($company) ?> was due on <b><?= e(Format::date($inv['due_date'])) ?></b> and has not been paid yet.</p>
<?php if ($suspendOn): ?><p><b>Please pay by <?= e(Format::date($suspendOn)) ?></b>. After that date your hosting may be suspended until the invoice is paid.</p><?php endif; ?>
<?php else: ?>
<p><?= $kind === 'reminder' ? 'This is a friendly reminder that invoice' : 'Here is invoice' ?> <b><?= e($inv['number']) ?></b> from <?= e($company) ?>, due <b><?= e(Format::date($inv['due_date'])) ?></b>.</p>
<?php endif; ?>
<table style="width:100%;margin:14px 0;background:#F5F6FF;border-radius:10px;padding:12px" cellpadding="4"><tr><td style="color:#5B6478">Invoice</td><td style="text-align:right"><b><?= e($inv['number']) ?></b></td></tr>
<?php if (!empty($billTo)): ?><tr><td style="color:#5B6478;vertical-align:top">Billed to</td><td style="text-align:right"><?= e($inv['client_name']) ?><br><span style="color:#5B6478"><?= nl2br(e($billTo)) ?></span></td></tr><?php endif; ?>
<tr><td style="color:#5B6478">Due date</td><td style="text-align:right"><?= e(Format::date($inv['due_date'])) ?></td></tr>
<tr><td style="color:#5B6478">Amount due</td><td style="text-align:right"><b><?= e(Money::format((int) $inv['total_kobo'])) ?></b></td></tr></table>
<table style="border-collapse:collapse;width:100%;margin:12px 0">
<?php foreach ($items as $it): ?>
<tr><td style="padding:8px 0;border-bottom:1px solid #E3E6F5"><?= e($it['description']) ?><?= (int) $it['qty'] > 1 ? ' × ' . (int) $it['qty'] : '' ?><?php $term = ResellerBill\Services\Invoicing::termText($it['period_start'] ?? null, $it['period_end'] ?? null); if ($term !== ''): ?><br><span style="color:#5B6478;font-size:13px"><?= e($term) ?></span><?php endif; ?></td><td style="padding:8px 0;border-bottom:1px solid #E3E6F5;text-align:right"><?= e(Money::format((int) $it['qty'] * (int) $it['unit_kobo'])) ?></td></tr>
<?php endforeach; ?>
<?php if (!empty($vat)): ?><tr><td style="padding:8px 0;color:#5B6478"><?= !empty($vatAdded) ? 'VAT' : 'Includes VAT' ?> (<?= e(rtrim(rtrim($vatRate, '0'), '.')) ?>%)</td><td style="padding:8px 0;text-align:right;color:#5B6478"><?= e(Money::format($vat)) ?></td></tr><?php endif; ?>
<tr><td style="padding:10px 0"><b>Total</b></td><td style="padding:10px 0;text-align:right"><b><?= e(Money::format((int) $inv['total_kobo'])) ?></b></td></tr>
</table>
<p><a href="<?= e($payLink ?? $link) ?>" style="display:inline-block;background:#3344DD;color:#fff;padding:12px 22px;border-radius:10px;text-decoration:none;font-weight:bold">Pay invoice now</a></p>
<p style="color:#5B6478;font-size:13px">No login needed to pay. <a href="<?= e($link) ?>" style="color:#3344DD">Log in to see the full invoice</a>.</p>
<?php if ($bank !== ''): ?>
<p style="margin-top:18px"><b>Pay by bank transfer</b><br><?= nl2br(e($bank)) ?><br>Use <b><?= e($inv['number']) ?></b> as the payment reference.</p>
<?php endif; ?>
<?php if (!empty($hasPdf)): ?><p style="color:#5B6478;font-size:13px">A PDF copy of this invoice is attached.</p><?php endif; ?>
<p style="color:#5B6478;font-size:13px">Questions? Just reply to this email.</p>
</div>
