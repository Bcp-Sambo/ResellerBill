<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Money;
use ResellerBill\Services\PackageDetails;

/** @var array $rows */
?>
<div class="page-head"><div><h1>Packages</h1><p>The name and the feature list customers see on the order page.</p></div>
  <a class="btn2" href="<?= e($base) ?>/admin/import?step=packages">Prices and import</a></div>
<section class="card section" aria-label="Packages">
  <?php if (!$rows): ?>
    <p class="muted">No packages yet. Import them from WHM first.</p>
  <?php else: ?>
  <div style="overflow-x:auto"><table>
    <thead><tr><th>Shown to customers as</th><th>WHM plan</th><th>What it includes</th><th>Monthly</th><th>On order page</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): ?>
      <tr>
        <td style="font-weight:500"><?= e($p['name']) ?></td>
        <td class="muted"><?= e($p['whm_plan']) ?></td>
        <td style="font-size:13px"><?= e(implode(' · ', PackageDetails::lines($p))) ?><?= trim((string) $p['features']) === '' ? ' <span class="muted">(from WHM)</span>' : '' ?></td>
        <td><?= $p['price_monthly_kobo'] ? e(Money::format((int) $p['price_monthly_kobo'])) : '<span class="muted">Not set</span>' ?></td>
        <td><span class="chip <?= (int) $p['orderable'] === 1 ? 'ok' : 'neutral' ?>"><?= (int) $p['orderable'] === 1 ? 'Yes' : 'Hidden' ?></span></td>
        <td><a class="lnk" href="<?= e($base) ?>/admin/packages/<?= (int) $p['id'] ?>/edit">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
