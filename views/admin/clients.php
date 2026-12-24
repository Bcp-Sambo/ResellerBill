<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Money;

/** @var array $rows  @var string $q */
?>
<div class="page-head"><div><h1>Clients</h1><p>Everyone who hosts with you.</p></div>
  <a class="btn" href="<?= e($base) ?>/admin/clients/new">Add a client</a>
  <form method="get" action="<?= e($base) ?>/admin/clients" class="row" style="margin:0" role="search"><input class="field" name="q" value="<?= e($q) ?>" placeholder="Search name, email or company" aria-label="Search clients" style="width:280px"><button class="btn2">Search</button></form></div>
<section class="card section" aria-label="Clients">
  <?php if (!$rows): ?>
    <p class="muted"><?= $q === '' ? 'No clients yet. Add one, or import your WHM accounts and your clients appear here.' : 'No client matches "' . e($q) . '".' ?></p>
  <?php else: ?>
  <div style="overflow-x:auto"><table>
    <thead><tr><th>Client</th><th>Services</th><th>Domains you manage</th><th>Unpaid</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
      <tr>
        <td><a class="lnk" href="<?= e($base) ?>/admin/clients/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a><div class="muted" style="font-size:12px"><?= e($c['email']) ?><?= $c['company'] !== '' ? ' · ' . e($c['company']) : '' ?></div></td>
        <td><?= (int) $c['services'] ?></td>
        <td><?= (int) $c['my_domains'] ?></td>
        <td><?= (int) $c['unpaid_kobo'] > 0 ? '<span class="chip warn">' . e(Money::format((int) $c['unpaid_kobo'])) . '</span>' : '<span class="muted">None</span>' ?></td>
        <td><span class="chip <?= $c['status'] === 'active' ? 'ok' : 'neutral' ?>"><?= e(ucfirst($c['status'])) ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
