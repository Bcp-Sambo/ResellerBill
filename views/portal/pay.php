<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;
use ResellerBill\Services\Invoicing;

/** @var array $invoice  @var array $items  @var array $d  @var bool $canPay  @var string $bank  @var string $sig */
$inv = $invoice;
$paid = $inv['status'] === 'paid';
?>
<div class="page-head"><div><h1><?= $paid ? 'Paid, thank you' : 'Pay invoice ' . e($inv['number']) ?></h1><p><?= e($company) ?></p></div></div>
<section class="card section" style="max-width:560px">
  <?php if ($paid): ?>
    <p class="alert ok" role="status" style="margin:0">Invoice <?= e($inv['number']) ?> is paid. Nothing more to do.</p>
  <?php else: ?>
    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px"><span class="muted">Amount due</span><span style="font-size:32px;font-weight:600"><?= e(Money::format((int) $inv['total_kobo'])) ?></span></div>
    <div style="display:flex;justify-content:space-between;gap:12px;margin-top:6px"><span class="muted">Due date</span><span><?= e(Format::date($inv['due_date'])) ?> <span class="chip <?= e($d['tone']) ?>"><?= e($d['label']) ?></span></span></div>
    <table style="margin-top:16px"><tbody>
    <?php foreach ($items as $it): $term = Invoicing::termText($it['period_start'] ?? null, $it['period_end'] ?? null); ?>
      <tr><td><?= e($it['description']) ?><?= $term !== '' ? '<div class="muted" style="font-size:12px">' . e($term) . '</div>' : '' ?></td><td style="text-align:right"><?= e(Money::format((int) $it['qty'] * (int) $it['unit_kobo'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <?php if ($canPay): ?>
      <form method="post" action="<?= e($base) ?>/pay/<?= (int) $inv['id'] ?>/<?= e($sig) ?>" style="margin-top:20px"><?= $csrf->field() ?><button class="btn" style="width:100%">Pay <?= e(Money::format((int) $inv['total_kobo'])) ?> by card or bank</button></form>
      <p class="muted" style="font-size:13px;margin-top:10px">You will pay on Paystack's secure page. Your service updates within about a minute of payment.</p>
    <?php endif; ?>
    <?php if ($bank !== ''): ?><p style="margin-top:18px"><b>Prefer a bank transfer?</b><br><?= nl2br(e($bank)) ?><br>Use <b><?= e($inv['number']) ?></b> as the payment reference.</p><?php endif; ?>
    <?php if (!$canPay && $bank === ''): ?><p class="muted">Please contact us to arrange payment for this invoice.</p><?php endif; ?>
  <?php endif; ?>
  <p style="margin-top:18px"><a class="lnk" href="<?= e($base) ?>/portal/invoices/<?= (int) $inv['id'] ?>">Log in to see the full invoice</a></p>
</section>
