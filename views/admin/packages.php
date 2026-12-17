<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Money;
use ResellerBill\Services\PackageDetails;

/** @var array $rows */
$m = fn($k) => $k ? e(Money::format((int) $k)) : '<span class="muted">Not set</span>';
?>
<div class="page-head"><div><h1>Catalog</h1><p>What you sell: hosting packages, and add-on services such as managed hosting.</p></div>
  <div class="row" style="margin:0"><a class="btn2" href="<?= e($base) ?>/admin/import?step=packages">Import from WHM</a><a class="btn" href="<?= e($base) ?>/admin/packages/new">Add a package</a></div></div>
<?php $this->include('admin/catalog_tabs', ['tab' => 'packages', 'base' => $base]) ?>
<section class="card section" aria-label="Hosting packages">
  <?php if (!$rows): ?>
    <p class="muted">No packages yet. Import them from WHM, or add one by hand.</p>
  <?php else: ?>
  <div style="overflow-x:auto"><table>
    <thead><tr><th>Package</th><th>Monthly</th><th>Yearly</th><th>What it includes</th><th>Accounts</th><th>On order page</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): ?>
      <tr>
        <td style="font-weight:500"><?= e($p['name']) ?><?= $p['name'] !== $p['whm_plan'] ? '<div class="muted" style="font-size:12px;font-weight:400">WHM: ' . e($p['whm_plan']) . '</div>' : '' ?></td>
        <td><?= $m($p['price_monthly_kobo']) ?></td>
        <td><?= $m($p['price_yearly_kobo']) ?></td>
        <td style="font-size:13px;max-width:320px"><?= e(implode(' · ', PackageDetails::lines($p))) ?></td>
        <td><?= (int) $p['accounts'] ?></td>
        <td><span class="chip <?= (int) $p['orderable'] === 1 ? 'ok' : 'neutral' ?>"><?= (int) $p['orderable'] === 1 ? 'Yes' : 'Hidden' ?></span></td>
        <td style="text-align:right"><a class="btn2" style="height:36px" href="<?= e($base) ?>/admin/packages/<?= (int) $p['id'] ?>/edit">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
