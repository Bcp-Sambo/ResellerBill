<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Money;

/** @var array $invoice  @var array $items  @var array $d  @var string $bank  @var array $brand  @var array $billTo */
$inv = $invoice;
$paid = $inv['status'] === 'paid';
?>
<div class="page-head"><div><h1><?= $paid ? 'Receipt' : 'Invoice' ?> <?= e($inv['number']) ?></h1><p><?= e($companyName) ?></p></div>
  <div class="row" style="margin:0"><button type="button" class="btn2 no-print" data-print>Print or save as PDF</button><a class="btn2" href="<?= e($base) ?>/portal/invoices">All invoices</a></div></div>
<?php if (!$paid && !empty($canPay)): ?>
<section class="card section no-print">
  <form method="post" action="<?= e($base) ?>/portal/invoices/<?= (int) $inv['id'] ?>/pay" class="row" style="margin:0"><?= $csrf->field() ?><button class="btn">Pay <?= e(Money::format((int) $inv['total_kobo'])) ?> now</button><span class="muted">Secure card payment with Paystack.</span></form>
</section>
<?php endif; ?>
<?php $this->include('partials/invoice_doc', ['inv' => $inv, 'items' => $items, 'd' => $d, 'billTo' => $billTo, 'brand' => $brand, 'bank' => $bank, 'base' => $base]) ?>
<?php if (!$paid && $bank === '' && empty($canPay)): ?><p class="muted no-print">Please contact us to arrange payment for this invoice.</p><?php endif; ?>