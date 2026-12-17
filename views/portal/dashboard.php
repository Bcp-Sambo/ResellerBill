<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $cards  @var array $counts  @var string $filter  @var ?array $next  @var int $suspended */
$disk = fn($mb): string => ($mb === null || (int) $mb === 0) ? 'Unlimited' : ((int) $mb >= 1024 ? rtrim(rtrim(number_format($mb / 1024, 1), '0'), '.') . ' GB' : (int) $mb . ' MB');
$pill = fn(string $key, string $label) => '<a class="btn2" href="' . e($base) . '/portal' . ($key === 'all' ? '' : '?filter=' . $key) . '"'
  . ($filter === $key ? ' aria-current="true" style="background:#E8EBFF;border-color:#C9D0FA;color:#2A38C4"' : '') . '>' . e($label) . ' ' . (int) $counts[$key] . '</a>';
$icon = fn(string $path) => '<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
?>
<div class="page-head"><div><h1>Your hosting</h1><p>Track your services and renewals.</p></div></div>

<section aria-label="Summary" class="grid2" style="grid-template-columns:repeat(auto-fit,minmax(250px,1fr))">
  <div class="card" style="display:flex;align-items:center;gap:16px;padding:18px"><div class="ic" style="background:#E3F5EA;color:#15803D"><?= $icon('<rect x="3" y="4" width="18" height="6" rx="2"/><rect x="3" y="14" width="18" height="6" rx="2"/><path d="M7 7h.01M7 17h.01"/>') ?></div>
    <div><div class="muted" style="font-size:15px">Active services</div><div style="font-size:28px;font-weight:600;line-height:1.2"><?= (int) $counts['active'] + (int) $counts['due'] ?></div><div class="muted" style="font-size:13px"><?= (int) $counts['setup'] ?> being set up</div></div></div>
  <div class="card" style="display:flex;align-items:center;gap:16px;padding:18px"><div class="ic" style="background:#E8EBFF;color:#3344DD"><?= $icon('<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/>') ?></div>
    <div><div class="muted" style="font-size:15px">Next renewal</div>
      <div style="font-size:28px;font-weight:600;line-height:1.2"><?= $next ? e(substr(Format::date($next['next_due_date']), 0, -5)) : 'None' ?></div>
      <div class="muted" style="font-size:13px"><?= $next ? e($next['domain']) : 'No upcoming renewals' ?></div></div></div>
  <?php if ($suspended > 0): ?>
  <div class="card" style="display:flex;align-items:center;gap:16px;padding:18px"><div class="ic" style="background:#FEE2E2;color:#B91C1C"><?= $icon('<path d="M12 8v5M12 16h.01"/><circle cx="12" cy="12" r="9"/>') ?></div>
    <div><div class="muted" style="font-size:15px">Needs attention</div><div style="font-size:28px;font-weight:600;line-height:1.2"><?= (int) $suspended ?></div><div class="muted" style="font-size:13px">Suspended service<?= $suspended === 1 ? '' : 's' ?></div></div></div>
  <?php endif; ?>
</section>

<section aria-label="Your services" style="display:flex;flex-direction:column;gap:16px">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px">
    <h2 style="font-size:24px;font-weight:600">Your services</h2>
    <div role="group" aria-label="Filter services" style="display:flex;gap:8px;flex-wrap:wrap">
      <?= $pill('all', 'All') ?><?= $pill('active', 'Active') ?><?= $pill('due', 'Due soon') ?><?= $pill('setup', 'Setting up') ?>
    </div>
  </div>

  <?php if (!$cards): ?>
    <div class="card section"><p><?= $counts['all'] === 0 ? 'You have no hosting services yet.' : 'No services match this filter.' ?></p></div>
  <?php endif; ?>

  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:16px">
  <?php foreach ($cards as $s): $d = $s['d']; ?>
    <?php if ($d['group'] === 'setup'): ?>
    <article style="border:2px dashed #B9C2F2;border-radius:16px;padding:22px;display:flex;flex-direction:column;gap:14px;background:rgba(255,255,255,.55)">
      <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start"><div><h3 style="font-size:20px;font-weight:600"><?= e($s['domain']) ?></h3><p class="muted" style="margin-top:4px"><?= e($s['package_name']) ?> hosting</p></div><span class="chip info">Setting up</span></div>
      <p style="font-size:14px;line-height:1.5;color:#334155">We are finishing your setup. Your login details will arrive by email. If this takes longer than expected, please contact support.</p>
    </article>
    <?php else: ?>
    <article class="card" style="padding:22px;display:flex;flex-direction:column;gap:16px">
      <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start">
        <div><h3 style="font-size:20px;font-weight:600"><?= e($s['domain']) ?></h3>
          <p class="muted" style="margin-top:4px"><?= e($s['package_name']) ?> hosting<?= (int) $s['price_kobo'] > 0 ? ' · ' . e(Money::format((int) $s['price_kobo'])) . ' / ' . ($s['cycle'] === 'yearly' ? 'year' : 'month') : '' ?></p></div>
        <span class="chip <?= e($d['tone']) ?>"><?= e($d['label']) ?></span>
      </div>
      <div style="display:flex;justify-content:space-between;font-size:14px;color:#5B6478">
        <span>Renews <b style="color:#0F172A;font-weight:500"><?= $s['next_due_date'] ? e(Format::date($s['next_due_date'])) : 'n/a' ?></b></span>
        <span>Disk <b style="color:#0F172A;font-weight:500"><?= e($disk($s['disk_mb'])) ?></b></span>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <?php if ($s['status'] === 'active'): ?>
          <form method="post" action="<?= e($base) ?>/portal/services/<?= (int) $s['id'] ?>/cpanel"><?= $csrf->field() ?>
            <button class="btn" style="height:40px;font-size:14px;padding:0 16px"><?= $icon('<path d="M15 7a4 4 0 1 1-3 6.7L4 21v-3l2-2 2 1 1-2"/>') ?> Open cPanel</button></form>
        <?php elseif ($s['status'] === 'suspended'): ?>
          <span class="muted">This service is suspended. Please contact support to restore it.</span>
        <?php endif; ?>
      </div>
    </article>
    <?php endif; ?>
  <?php endforeach; ?>
  </div>
</section>
