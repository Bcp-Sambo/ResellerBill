<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $inv  @var array $items  @var array $d  @var array $billTo  @var array $brand  @var string $bank  @var string $logoFile  @var string $base */
$paid = $inv['status'] === 'paid';
$vi = ResellerBill\Services\Invoicing::vatInfo($inv, $brand['vat_rate']);
$vat = $vi['vat'];
$vatOn = $vat > 0;
?>
<article class="card section invoice-doc" aria-label="<?= $paid ? 'Receipt' : 'Invoice' ?> <?= e($inv['number']) ?>">
  <div class="inv-head">
    <div>
      <?php if (!empty($logoFile)): ?><img class="brand-logo" src="<?= e($base) ?>/uploads/<?= e($logoFile) ?>" alt="<?= e($brand['name']) ?>" style="margin-bottom:8px">
      <?php else: ?><div style="font-size:22px;font-weight:600"><?= e($brand['name']) ?></div><?php endif; ?>
      <?php if ($brand['address'] !== ''): ?><div class="muted" style="white-space:pre-line"><?= e($brand['address']) ?></div><?php endif; ?>
      <?php foreach ([$brand['email'], $brand['phone'], $brand['website']] as $line): if ($line !== ''): ?><div class="muted"><?= e($line) ?></div><?php endif; endforeach; ?>
      <?php if ($brand['tax_id'] !== ''): ?><div class="muted">Tax ID / RC: <?= e($brand['tax_id']) ?></div><?php endif; ?>
    </div>
    <div class="inv-title"><div class="inv-word"><?= $paid ? 'RECEIPT' : ($vatOn ? 'TAX INVOICE' : 'INVOICE') ?></div><div class="inv-num"><?= e($inv['number']) ?></div><span class="chip <?= e($d['tone']) ?>"><?= e($d['label']) ?></span></div>
  </div>
  <div class="grid2" style="margin-bottom:18px">
    <div><div class="muted">Billed to</div><div style="font-weight:500"><?= e($billTo['name']) ?></div><div class="muted"><?= e($billTo['email']) ?></div><?php if (!empty($billTo['phone'])): ?><div class="muted"><?= e($billTo['phone']) ?></div><?php endif; ?><?php if (!empty($billTo['address'])): ?><div class="muted" style="white-space:pre-line"><?= e($billTo['address']) ?></div><?php endif; ?></div>
    <div><div class="muted">Issued</div><div><?= $inv['issued_at'] ? e(Format::date($inv['issued_at'])) : '-' ?></div></div>
    <div><div class="muted"><?= $paid ? 'Paid on' : 'Due' ?></div><div><?= e(Format::date($paid ? $inv['paid_at'] : $inv['due_date'])) ?></div></div>
    <?php if (!empty($inv['domain'])): ?><div><div class="muted">Service</div><div><?= e($inv['domain']) ?></div></div><?php endif; ?>
  </div>
  <div style="overflow-x:auto"><table><thead><tr><th>Description</th><th>Qty</th><th>Unit price</th><th style="text-align:right">Amount</th></tr></thead><tbody>
    <?php foreach ($items as $it): ?><tr><td><?= e($it['description']) ?><?php $term = ResellerBill\Services\Invoicing::termText($it['period_start'] ?? null, $it['period_end'] ?? null); if ($term !== ''): ?><div class="muted" style="font-size:13px;font-style:italic"><?= e($term) ?></div><?php endif; ?></td><td><?= (int) $it['qty'] ?></td><td><?= e(Money::format((int) $it['unit_kobo'])) ?></td><td style="text-align:right"><?= e(Money::format((int) $it['qty'] * (int) $it['unit_kobo'])) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php if ($vatOn): ?>
    <div class="muted" style="display:flex;justify-content:space-between;padding-top:10px"><span>Subtotal</span><span><?= e(Money::format((int) $inv['total_kobo'] - $vat)) ?></span></div>
    <div class="muted" style="display:flex;justify-content:space-between;padding-top:4px"><span>VAT <?= e(rtrim(rtrim($vi['percent'], '0'), '.')) ?>%<?= $vi['added'] ? '' : ' (included in the total)' ?></span><span><?= e(Money::format($vat)) ?></span></div>
  <?php endif; ?>
  <div class="inv-total"><span>Total</span><span><?= e(Money::format((int) $inv['total_kobo'])) ?></span></div>
  <?php if ($paid): ?>
    <div class="inv-paid">Paid in full on <?= e(Format::date($inv['paid_at'])) ?>. Thank you.</div>
  <?php elseif ($bank !== ''): ?>
    <div style="margin-top:18px"><b>Pay by bank transfer</b>
      <p class="muted" style="margin:4px 0">Use <b><?= e($inv['number']) ?></b> as the payment reference.</p>
      <p style="white-space:pre-line;margin:0"><?= e($bank) ?></p></div>
  <?php endif; ?>
  <?php if ($brand['terms'] !== ''): ?>
    <div style="margin-top:22px;padding-top:14px;border-top:1px solid var(--line)"><b style="font-size:14px">Terms and conditions</b>
      <p class="muted" style="white-space:pre-line;font-size:13px;margin:4px 0 0"><?= e($brand['terms']) ?></p></div>
  <?php endif; ?>
  <?php if (!empty($brand['footer'])): ?><p class="muted" style="text-align:center;margin:22px 0 0;font-size:13px"><?= e($brand['footer']) ?></p><?php endif; ?>
</article>
