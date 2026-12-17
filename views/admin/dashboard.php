<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<div class="page-head"><div><h1>Dashboard</h1><p>Welcome, <?= e($userName) ?>.</p></div>
  <div class="row" style="margin:0">
    <span class="btn2" style="cursor:default" role="status"><span aria-hidden="true" style="width:8px;height:8px;border-radius:50%;background:<?= $scheduler['ok'] ? '#16A34A' : '#DC2626' ?>"></span><?= e($scheduler['text']) ?></span>
    <form method="post" action="<?= e($base) ?>/admin/scheduler/run"><?= $csrf->field() ?><button class="<?= $scheduler['ok'] ? 'btn2' : 'btn' ?>">Run now</button></form>
    <?php if (!$scheduler['ok']): ?><a class="lnk" href="<?= e($base) ?>/admin/settings#h_cron">Cron instructions</a><?php endif; ?>
  </div></div>
<section class="card section" aria-label="Getting started">
  <h2>Getting started</h2>
  <p class="sub">Orders, invoices and the numbers on this page arrive in the next milestones. For now, finish your setup:</p>
  <ul style="margin:0;padding-left:20px;display:flex;flex-direction:column;gap:8px">
    <li>WHM connection: <?= $whmReady ? '<span class="chip ok">Connected details saved</span>' : '<span class="chip warn">Not set</span>' ?> <a class="lnk" href="<?= e($base) ?>/admin/settings">Open Settings</a></li>
    <li>Outgoing email: <?= $smtpReady ? '<span class="chip ok">SMTP set</span>' : '<span class="chip warn">Using PHP mail()</span>' ?></li>
  </ul>
</section>
