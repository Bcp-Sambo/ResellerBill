<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $c  @var array $services  @var array $invoices  @var array $orders */
$tone = ['active' => 'ok', 'suspended' => 'bad', 'pending' => 'info', 'provisioning_failed' => 'bad', 'cancelled' => 'neutral'];
?>
<div class="page-head"><div><h1><?= e($c['name']) ?></h1><p><?= e($c['email']) ?><?= $c['phone'] !== '' ? ' · ' . e($c['phone']) : '' ?><?= $c['company'] !== '' ? ' · ' . e($c['company']) : '' ?></p><?php $addr = ResellerBill\Services\ClientDetails::addressText($c); if ($addr !== ''): ?><p style="white-space:pre-line"><?= e($addr) ?></p><?php endif; ?></div>
  <div class="row" style="margin:0"><span class="chip <?= $c['status'] === 'active' ? 'ok' : 'neutral' ?>"><?= e(ucfirst($c['status'])) ?></span><a class="btn" href="<?= e($base) ?>/admin/clients/<?= (int) $c['id'] ?>/edit">Edit details</a><a class="btn2" href="<?= e($base) ?>/admin/services/new?client_id=<?= (int) $c['id'] ?>">Add service</a><a class="btn2" href="<?= e($base) ?>/admin/clients">All clients</a></div></div>

<section class="card section" aria-label="Services"><h2>Services</h2>
  <?php if (!$services): ?><p class="muted">No services yet.</p><?php else: ?>
  <div style="overflow-x:auto"><table><thead><tr><th>Domain</th><th>Package</th><th>Price</th><th>Next due</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($services as $s): ?>
    <tr><td style="font-weight:500"><a class="lnk" href="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>"><?= e($s['domain']) ?></a></td><td><?= e($s['package_name']) ?> · <?= e($s['cycle']) ?></td><td><?= e(Money::format((int) $s['price_kobo'])) ?></td><td style="white-space:nowrap"><?= e(Format::date($s['next_due_date'])) ?></td>
      <td><span class="chip <?= e($tone[$s['status']] ?? 'neutral') ?>"><?= e(ucfirst(str_replace('_', ' ', $s['status']))) ?></span></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>

<section class="card section" aria-label="Invoices"><h2>Invoices</h2>
  <?php if (!$invoices): ?><p class="muted">No invoices yet.</p><?php else: ?>
  <div style="overflow-x:auto"><table><thead><tr><th>Invoice</th><th>For</th><th>Amount</th><th>Due</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($invoices as $i): ?>
    <tr><td style="font-weight:500"><a class="lnk" href="<?= e($base) ?>/admin/invoices/<?= (int) $i['id'] ?>"><?= e($i['number']) ?></a></td><td><?= e($i['domain'] ?: ucfirst($i['kind'])) ?></td><td><?= e(Money::format((int) $i['total_kobo'])) ?></td><td style="white-space:nowrap"><?= e(Format::date($i['due_date'])) ?></td><td><span class="chip <?= e($i['d']['tone']) ?>"><?= e($i['d']['label']) ?></span></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>

<?php if ($orders): ?>
<section class="card section" aria-label="Orders"><h2>Orders</h2>
  <div style="overflow-x:auto"><table><thead><tr><th>Domain</th><th>Package</th><th>Ordered</th><th>Terms accepted</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($orders as $o): ?>
    <tr><td style="font-weight:500"><?= e($o['domain']) ?></td><td><?= e($o['package_name']) ?> · <?= e($o['cycle']) ?></td><td><?= e(Format::date($o['created_at'])) ?></td>
      <td><?= $o['terms_accepted_at'] ? e(Format::date($o['terms_accepted_at'])) . ' <span class="muted" style="font-size:12px">' . e(substr((string) $o['terms_accepted_at'], 11, 5)) . ' UTC</span>' : '<span class="muted">Not recorded</span>' ?></td>
      <td><?= match ($o['status']) { 'complete' => '<span class="chip ok">Active</span>', 'pending_payment' => '<span class="chip warn">Awaiting payment</span>', 'failed' => '<span class="chip bad">Setup failed</span>', default => '<span class="chip info">Setting up</span>' } ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>
