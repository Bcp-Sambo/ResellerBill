<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Money;

/** @var array $rows */
$m = fn($k) => $k ? e(Money::format((int) $k)) : '-';
?>
<div class="page-head"><div><h1>Catalog</h1><p>What you sell: hosting packages, and add-on services such as managed hosting.</p></div>
  <a class="btn" href="<?= e($base) ?>/admin/addons/new">Add an add-on service</a></div>
<?php $this->include('admin/catalog_tabs', ['tab' => 'addons', 'base' => $base]) ?>
<section class="card section" aria-label="Add-on services">
  <?php if (!$rows): ?>
    <p class="muted" style="max-width:640px">Nothing here yet. Add-on services are extras customers can buy with their hosting, for example <b>Managed hosting</b> (recurring) or a <b>Website setup</b> fee (one-time). They appear as tick boxes on the order page, and you can add them to an existing customer's service.</p>
  <?php else: ?>
  <div style="overflow-x:auto"><table>
    <thead><tr><th>Service</th><th>Type</th><th>Price</th><th>Customers</th><th>On order page</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $a): ?>
      <tr>
        <td style="font-weight:500"><?= e($a['name']) ?><?= $a['description'] !== '' ? '<div class="muted" style="font-size:12px;font-weight:400">' . e($a['description']) . '</div>' : '' ?></td>
        <td><span class="chip <?= $a['billing'] === 'one_time' ? 'info' : 'neutral' ?>"><?= $a['billing'] === 'one_time' ? 'One-time' : 'Recurring' ?></span></td>
        <td><?= $a['billing'] === 'one_time' ? $m($a['price_once_kobo']) : $m($a['price_monthly_kobo']) . ' /month<br>' . $m($a['price_yearly_kobo']) . ' /year' ?></td>
        <td><?= $a['billing'] === 'one_time' ? '<span class="muted">-</span>' : (int) $a['in_use'] ?></td>
        <td><span class="chip <?= (int) $a['active'] === 1 ? 'ok' : 'neutral' ?>"><?= (int) $a['active'] === 1 ? 'Yes' : 'Hidden' ?></span></td>
        <td style="text-align:right"><a class="btn2" style="height:36px" href="<?= e($base) ?>/admin/addons/<?= (int) $a['id'] ?>/edit">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
