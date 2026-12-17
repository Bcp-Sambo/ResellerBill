<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $rows  @var string $filter */
$pill = fn(string $key, string $label) => '<a class="btn2" href="' . e($base) . '/admin/services' . ($key === 'all' ? '' : '?filter=' . $key) . '"' . ($filter === $key ? ' aria-current="true"' : '') . '>' . e($label) . '</a>';
$tone = ['active' => 'ok', 'suspended' => 'bad', 'pending' => 'info', 'provisioning_failed' => 'bad', 'cancelled' => 'neutral'];
?>
<div class="page-head"><div><h1>Services</h1><p>Every hosting account you bill for.</p></div></div>
<section class="card section" aria-label="Services">
  <div role="group" aria-label="Filter services" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px"><?= $pill('all', 'All') ?><?= $pill('active', 'Active') ?><?= $pill('suspended', 'Suspended') ?></div>
  <?php if (!$rows): ?><p class="muted">No services here yet. Import your accounts from WHM, or wait for the first order.</p>
  <?php else: ?>
  <div style="overflow-x:auto"><table>
    <thead><tr><th>Domain</th><th>Client</th><th>Package</th><th>Price</th><th>Next due</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $s): ?>
      <tr>
        <td style="font-weight:500"><a class="lnk" href="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>"><?= e($s['domain']) ?></a><div class="muted" style="font-size:12px"><?= e($s['cpanel_user']) ?></div></td>
        <td><?= e($s['client_name']) ?></td>
        <td><?= e($s['package_name']) ?> · <?= e($s['cycle']) ?></td>
        <td><?= e(Money::format((int) $s['price_kobo'])) ?></td>
        <td style="white-space:nowrap"><?= e(Format::date($s['next_due_date'])) ?></td>
        <td><span class="chip <?= e($tone[$s['status']] ?? 'neutral') ?>"><?= e(ucfirst(str_replace('_', ' ', $s['status']))) ?></span><?= !$s['auto_suspend'] ? ' <span class="chip neutral" title="Never suspended automatically">No auto-suspend</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
