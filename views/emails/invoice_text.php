<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;
?>
Hi <?= $inv['client_name'] ?>,

<?php if ($kind === 'overdue'): ?>
Invoice <?= $inv['number'] ?> from <?= $company ?> was due on <?= Format::date($inv['due_date']) ?> and has not been paid yet.
<?php if ($suspendOn): ?>Please pay by <?= Format::date($suspendOn) ?>. After that date your hosting may be suspended until the invoice is paid.
<?php endif; ?>
<?php else: ?>
<?= $kind === 'reminder' ? 'Friendly reminder: invoice' : 'Invoice' ?> <?= $inv['number'] ?> from <?= $company ?>, due <?= Format::date($inv['due_date']) ?>.
<?php endif; ?>

<?php if (!empty($billTo)): ?>Billed to:
<?= $inv['client_name'] ?>
<?= $billTo ?>

<?php endif; ?>
<?php foreach ($items as $it): ?>
- <?= $it['description'] ?><?= (int) $it['qty'] > 1 ? ' x ' . (int) $it['qty'] : '' ?>: <?= Money::format((int) $it['qty'] * (int) $it['unit_kobo']) ?>
<?php $term = ResellerBill\Services\Invoicing::termText($it['period_start'] ?? null, $it['period_end'] ?? null); if ($term !== ''): ?>  <?= $term ?>
<?php endif; ?>
<?php endforeach; ?>
<?php if (!empty($vat)): ?><?= !empty($vatAdded) ? 'VAT' : 'Includes VAT' ?> (<?= rtrim(rtrim($vatRate, '0'), '.') ?>%): <?= Money::format($vat) ?>
<?php endif; ?>Total: <?= Money::format((int) $inv['total_kobo']) ?>


Pay now (no login needed): <?= $payLink ?? $link ?>
Full invoice (login): <?= $link ?>

<?php if ($bank !== ''): ?>

Pay by bank transfer:
<?= $bank ?>

Use <?= $inv['number'] ?> as the payment reference.
<?php endif; ?>
