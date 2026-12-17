<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $inv  @var array $items  @var array $payments  @var array $d */
$unpaid = in_array($inv['status'], ['sent', 'overdue'], true);
?>
<div class="page-head"><div><h1><?= e($inv['number']) ?></h1><p><?= e($inv['client_name']) ?> · <?= e($inv['client_email']) ?></p></div>
  <div class="row" style="margin:0"><span class="chip <?= e($d['tone']) ?>"><?= e($d['label']) ?></span><button type="button" class="btn2 no-print" data-print>Print or save as PDF</button><a class="btn2" href="<?= e($base) ?>/admin/invoices">All invoices</a></div></div>

<?php $this->include('partials/invoice_doc', ['inv' => $inv, 'items' => $items, 'd' => $d, 'billTo' => $billTo, 'brand' => $brand, 'bank' => $bank, 'base' => $base]) ?>
<section class="card section no-print" aria-label="Actions">
  <div class="row">
    <?php if ($unpaid): ?>
      <form method="post" action="<?= e($base) ?>/admin/invoices/<?= (int) $inv['id'] ?>/paid"><?= $csrf->field() ?><input type="hidden" name="back" value="detail"><button class="btn">Mark paid</button></form>
      <form method="post" action="<?= e($base) ?>/admin/invoices/<?= (int) $inv['id'] ?>/remind"><?= $csrf->field() ?><button class="btn2">Send reminder</button></form>
    <?php elseif ($inv['status'] === 'draft'): ?>
      <form method="post" action="<?= e($base) ?>/admin/invoices/<?= (int) $inv['id'] ?>/send"><?= $csrf->field() ?><button class="btn">Send to client</button></form>
    <?php endif; ?>
  </div>
</section>

<?php if ($payments): ?>
<section class="card section" aria-label="Payments"><h2>Payments</h2>
  <table><thead><tr><th>Date</th><th>Method</th><th>Reference</th><th style="text-align:right">Amount</th></tr></thead><tbody>
    <?php foreach ($payments as $p): ?><tr><td><?= e(Format::date($p['confirmed_at'])) ?></td><td><?= e(ucfirst($p['gateway'])) ?></td><td><?= e($p['reference']) ?></td><td style="text-align:right"><?= e(Money::format((int) $p['amount_kobo'])) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>
