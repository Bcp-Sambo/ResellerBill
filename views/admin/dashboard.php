<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<div class="page-head"><div><h1>Dashboard</h1><p>Welcome, <?= e($userName) ?>.</p></div>
  <div class="row" style="margin:0">
    <span class="btn2" style="cursor:default" role="status"><span aria-hidden="true" style="width:8px;height:8px;border-radius:50%;background:<?= $scheduler['ok'] ? '#16A34A' : '#DC2626' ?>"></span><?= e($scheduler['text']) ?></span>
    <form method="post" action="<?= e($base) ?>/admin/scheduler/run"><?= $csrf->field() ?><button class="<?= $scheduler['ok'] ? 'btn2' : 'btn' ?>">Run now</button></form>
    <?php if (!$scheduler['ok']): ?><a class="lnk" href="<?= e($base) ?>/admin/settings#h_cron">Cron instructions</a><?php endif; ?>
  </div></div>
<?php if ($failedOrders || $paymentFlags): ?>
<section class="card section" aria-label="Needs attention" style="border-color:var(--bad-fg)">
  <h2>Needs attention</h2>
  <?php if ($failedOrders): ?>
    <p class="sub">These customers have paid but their hosting account was not created.</p>
    <div style="overflow-x:auto"><table><thead><tr><th>Domain</th><th>Customer</th><th>Why it failed</th><th>Tries</th><th><span style="position:absolute;left:-9999px">Action</span></th></tr></thead><tbody>
    <?php foreach ($failedOrders as $o): ?>
      <tr><td style="font-weight:500"><?= e($o['domain']) ?> <span class="chip bad">Setup failed</span></td><td><?= e($o['email']) ?></td><td><?= e($o['last_error']) ?></td><td><?= (int) $o['provision_attempts'] ?><?= $o['next_retry_at'] ? ' (auto-retry scheduled)' : '' ?></td>
        <td style="text-align:right"><form method="post" action="<?= e($base) ?>/admin/orders/<?= (int) $o['id'] ?>/retry"><?= $csrf->field() ?><button class="btn2">Retry setup</button></form></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
  <?php foreach ($paymentFlags as $f): ?>
    <p class="alert bad" style="margin:12px 0 0">Payment <b><?= e($f['reference']) ?></b> was for a different amount than the invoice, so nothing was activated. Check it in your Paystack dashboard.</p>
  <?php endforeach; ?>
</section>
<?php endif; ?>
<section class="card section" aria-label="Out of sync with WHM">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px"><h2 style="margin:0">WHM check</h2>
    <form method="post" action="<?= e($base) ?>/admin/drift/run"><?= $csrf->field() ?><button class="btn2">Check now</button></form></div>
  <p class="sub" style="margin-top:6px"><?= $drift['checked_at'] ? 'Last checked ' . e(\ResellerBill\Core\Format::date($drift['checked_at'])) . '. ' : 'Not checked yet; it runs about once a night. ' ?>Suspended services: <?= (int) $suspendedCount ?>.</p>
  <?php if ($drift['items']): ?>
    <p class="alert warn" style="margin:12px 0">These services do not match WHM. Nothing was changed automatically. Open each one to decide.</p>
    <ul style="margin:0;padding-left:20px;display:flex;flex-direction:column;gap:6px">
    <?php foreach ($drift['items'] as $i): ?><li><a class="lnk" href="<?= e($base) ?>/admin/services/<?= (int) $i['service_id'] ?>"><?= e($i['domain']) ?></a>: <?= e($i['text']) ?></li><?php endforeach; ?>
    </ul>
  <?php elseif ($drift['checked_at']): ?><p style="margin:0">Everything matches WHM.</p><?php endif; ?>
</section>
<section class="card section" aria-label="Getting started">
  <h2>Getting started</h2>
  <p class="sub">Orders, invoices and the numbers on this page arrive in the next milestones. For now, finish your setup:</p>
  <ul style="margin:0;padding-left:20px;display:flex;flex-direction:column;gap:8px">
    <li>WHM connection: <?= $whmReady ? '<span class="chip ok">Connected details saved</span>' : '<span class="chip warn">Not set</span>' ?> <a class="lnk" href="<?= e($base) ?>/admin/settings">Open Settings</a></li>
    <li>Online payments: <?= $paystackReady ? '<span class="chip ok">Paystack key saved</span>' : '<span class="chip warn">Not set</span> <a class="lnk" href="' . e($base) . '/admin/settings#h_pay">Add Paystack key</a>' ?></li>
    <li>Outgoing email: <?= $smtpReady ? '<span class="chip ok">SMTP set</span>' : '<span class="chip warn">Using PHP mail()</span>' ?></li>
  </ul>
</section>
