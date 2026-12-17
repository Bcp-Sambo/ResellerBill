<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $rows */
?>
<div class="page-head"><div><h1>Invoices</h1><p>Your invoices and receipts.</p></div></div>
<?php if (!empty($canPay) && $unpaidCount >= 2): ?>
<section class="card section" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between" aria-label="Pay all">
  <span><b><?= (int) $unpaidCount ?> unpaid invoices</b> totalling <b><?= e(Money::format($unpaidTotal)) ?></b></span>
  <form method="post" action="<?= e($base) ?>/portal/invoices/pay-all" style="margin:0"><?= $csrf->field() ?><button class="btn">Pay all <?= e(Money::format($unpaidTotal)) ?></button></form>
</section>
<?php endif; ?>
<section class="card section" aria-label="Invoices">
<?php if (!$rows): ?>
  <p>You have no invoices yet.</p>
<?php else: ?>
  <div style="overflow-x:auto"><table>
    <thead><tr><th>Invoice</th><th>Service</th><th>Due</th><th>Amount</th><th>Status</th><th><span style="position:absolute;left:-9999px">Action</span></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i): ?>
      <tr>
        <td style="font-weight:500"><?= e($i['number']) ?></td>
        <td><?= e($i['domain'] ?: '-') ?></td>
        <td><?= e(Format::date($i['due_date'])) ?></td>
        <td><?= e(Money::format((int) $i['total_kobo'])) ?></td>
        <td><span class="chip <?= e($i['d']['tone']) ?>"><?= e($i['d']['label']) ?></span></td>
        <td style="text-align:right"><a class="btn2" href="<?= e($base) ?>/portal/invoices/<?= (int) $i['id'] ?>"><?= $i['status'] === 'paid' ? 'Receipt' : 'View' ?></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>
</section>
