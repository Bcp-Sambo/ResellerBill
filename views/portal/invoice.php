<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $invoice  @var array $items  @var array $d  @var string $bank */
$inv = $invoice;
$paid = $inv['status'] === 'paid';
?>
<div class="page-head"><div><h1><?= $paid ? 'Receipt' : 'Invoice' ?> <?= e($inv['number']) ?></h1><p><?= e($companyName) ?></p></div>
  <div class="row" style="margin:0"><span class="chip <?= e($d['tone']) ?>"><?= e($d['label']) ?></span><a class="btn2" href="<?= e($base) ?>/portal/invoices">All invoices</a></div></div>
<section class="card section">
  <div class="grid2" style="margin-bottom:12px">
    <div><div class="muted">Issued</div><div><?= $inv['issued_at'] ? e(Format::date($inv['issued_at'])) : '-' ?></div></div>
    <div><div class="muted"><?= $paid ? 'Paid on' : 'Due' ?></div><div><?= e(Format::date($paid ? $inv['paid_at'] : $inv['due_date'])) ?></div></div>
    <?php if ($inv['domain']): ?><div><div class="muted">Service</div><div><?= e($inv['domain']) ?></div></div><?php endif; ?>
  </div>
  <table><thead><tr><th>Description</th><th>Qty</th><th style="text-align:right">Amount</th></tr></thead><tbody>
    <?php foreach ($items as $it): ?><tr><td><?= e($it['description']) ?></td><td><?= (int) $it['qty'] ?></td><td style="text-align:right"><?= e(Money::format((int) $it['qty'] * (int) $it['unit_kobo'])) ?></td></tr><?php endforeach; ?>
    <tr><td colspan="2" style="font-weight:600">Total</td><td style="text-align:right;font-weight:600"><?= e(Money::format((int) $inv['total_kobo'])) ?></td></tr>
  </tbody></table>
</section>
<?php if (!$paid): ?>
<section class="card section">
  <h2>How to pay</h2>
  <?php if (!empty($canPay)): ?>
    <form method="post" action="<?= e($base) ?>/portal/invoices/<?= (int) $inv['id'] ?>/pay" class="row" style="margin:0 0 16px"><?= $csrf->field() ?><button class="btn">Pay <?= e(Money::format((int) $inv['total_kobo'])) ?> now</button></form>
  <?php endif; ?>
  <?php if ($bank !== ''): ?>
    <p class="sub">Pay by bank transfer, using <b><?= e($inv['number']) ?></b> as the reference. We confirm your payment after we receive it.</p>
    <p style="white-space:pre-line"><?= e($bank) ?></p>
  <?php else: ?>
    <p class="sub">Please contact us to arrange payment for this invoice.</p>
  <?php endif; ?>
</section>
<?php endif; ?>
