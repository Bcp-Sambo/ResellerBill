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
      <form method="post" action="<?= e($base) ?>/admin/invoices/<?= (int) $inv['id'] ?>/remind"><?= $csrf->field() ?><button class="btn2">Send reminder</button></form>
    <?php endif; ?>
    <?php if ($inv['status'] === 'draft'): ?>
      <form method="post" action="<?= e($base) ?>/admin/invoices/<?= (int) $inv['id'] ?>/send"><?= $csrf->field() ?><button class="btn">Send to client</button></form>
    <?php endif; ?>
    <?php if ($inv['order_id'] === null && in_array($inv['status'], ['draft', 'sent', 'overdue'], true)): ?>
      <form method="post" action="<?= e($base) ?>/admin/invoices/<?= (int) $inv['id'] ?>/cancel" onsubmit="return confirm('Cancel <?= e($inv['number']) ?>? If the charge is still due, the scheduled task raises a new invoice for it.')"><?= $csrf->field() ?><button class="btn2">Cancel invoice</button></form>
    <?php endif; ?>
  </div>
</section>

<?php if ($payLink !== ''): ?>
<section class="card section no-print" aria-labelledby="h_pay"><h2 id="h_pay">Receive payment</h2>
  <p class="sub">The customer can pay this invoice by card or bank through Paystack with no login. Send them this link (WhatsApp, SMS or email).</p>
  <div class="fld"><label for="pl">Payment link</label><input id="pl" class="field" readonly value="<?= e($payLink) ?>" onfocus="this.select()"></div>
  <h3 style="font-size:17px;font-weight:600;margin:18px 0 6px">Or record a payment you received</h3>
  <p class="sub">For a bank transfer, cash or POS payment. The invoice is marked paid, the customer gets a receipt and the service renews.</p>
  <form method="post" action="<?= e($base) ?>/admin/invoices/<?= (int) $inv['id'] ?>/paid" class="row" style="margin-top:8px"><?= $csrf->field() ?><input type="hidden" name="back" value="detail">
    <select name="method" class="field" aria-label="How was it paid" style="width:auto;height:44px"><option value="transfer">Bank transfer</option><option value="cash">Cash</option><option value="pos">POS</option><option value="other">Other</option></select>
    <input name="note" class="field" maxlength="40" placeholder="Note or transfer reference (optional)" aria-label="Note" style="width:280px">
    <button class="btn">Record payment of <?= e(Money::format((int) $inv['total_kobo'])) ?></button></form>
</section>
<?php endif; ?>

<?php if ($payments): ?>
<section class="card section" aria-label="Payments"><h2>Payments</h2>
  <table><thead><tr><th>Date</th><th>Method</th><th>Reference</th><th style="text-align:right">Amount</th></tr></thead><tbody>
    <?php foreach ($payments as $p): ?><tr><td><?= e(Format::date($p['confirmed_at'])) ?></td><td><?= e(ucfirst($p['gateway'])) ?></td><td><?= e($p['reference']) ?></td><td style="text-align:right"><?= e(Money::format((int) $p['amount_kobo'])) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>
