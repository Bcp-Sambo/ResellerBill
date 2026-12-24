<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $scheduler  @var int $mrr  @var int $activeCount  @var int $newThisMonth  @var array $overdue  @var int $failures  @var array $revenue  @var array $status
 *  @var array $orders  @var array $overdueInvoices  @var array $paymentFlags  @var array $drift  @var array $setup  @var bool $setupDone */
$icon = fn(string $paths) => '<svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $paths . '</svg>';
$stat = function (string $tone, string $paths, string $label, string $value, string $note) use ($icon): void { ?>
  <div class="card" style="display:flex;align-items:center;gap:16px;padding:18px"><div class="ic <?= e($tone) ?>"><?= $icon($paths) ?></div>
    <div><div style="font-size:15px;color:var(--muted)"><?= e($label) ?></div><div style="font-size:28px;font-weight:600;line-height:1.2"><?= e($value) ?></div><div style="font-size:13px;color:var(--muted)"><?= e($note) ?></div></div></div>
<?php };
$short = function (int $kobo): string {
    $n = intdiv($kobo, 100);
    return $n >= 1000000 ? rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M' : ($n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k' : (string) $n);
};
$revTotal = array_sum(array_column($revenue, 'kobo'));
$revMax = max(1, ...array_column($revenue, 'kobo'));
$totalSvc = $status['active'] + $status['overdue'] + $status['suspended'];
$needsYou = $failures + count($paymentFlags);
?>
<div class="page-head"><div><h1>Dashboard</h1><p>Welcome, <?= e($userName) ?>.</p></div>
  <div class="row" style="margin:0">
    <span class="btn2" style="cursor:default" role="status"><span aria-hidden="true" style="width:8px;height:8px;border-radius:50%;background:<?= $scheduler['ok'] ? 'var(--ok-fg)' : 'var(--bad-fg)' ?>"></span><?= e($scheduler['text']) ?></span>
    <form method="post" action="<?= e($base) ?>/admin/scheduler/run"><?= $csrf->field() ?><button class="btn2">Run now</button></form>
    <a class="btn" href="<?= e($base) ?>/admin/import">Import from WHM</a>
    <?php if (!$scheduler['ok']): ?><a class="lnk" href="<?= e($base) ?>/admin/settings#h_cron">Cron instructions</a><?php endif; ?>
  </div></div>

<?php if (!$setupDone): ?>
<section class="card section" aria-label="Finish setup">
  <h2>Finish your setup</h2>
  <ul style="margin:8px 0 0;padding-left:20px;display:flex;flex-direction:column;gap:8px">
    <li>WHM connection: <?= $setup['whm'] ? '<span class="chip ok">Details saved</span>' : '<span class="chip warn">Not set</span> <a class="lnk" href="' . e($base) . '/admin/settings">Open Settings</a>' ?></li>
    <li>Online payments: <?= $setup['paystack'] ? '<span class="chip ok">Paystack key saved</span>' : '<span class="chip warn">Not set</span> <a class="lnk" href="' . e($base) . '/admin/settings#h_pay">Add Paystack key</a>' ?></li>
    <li>Outgoing email: <?= $setup['smtp'] ? '<span class="chip ok">SMTP set</span>' : '<span class="chip warn">Using PHP mail()</span> <a class="lnk" href="' . e($base) . '/admin/settings#h_smtp">Add SMTP</a>' ?></li>
  </ul>
</section>
<?php endif; ?>

<?php if (!empty($noDomainPrice)): ?>
<p class="alert warn" role="status"><b>Domain price missing</b> for <?= e(implode(', ', array_slice($noDomainPrice, 0, 5))) ?><?= count($noDomainPrice) > 5 ? ' and ' . (count($noDomainPrice) - 5) . ' more' : '' ?>. These renewals will not be billed until you <a class="lnk" href="<?= e($base) ?>/admin/domains#prices">set a price</a>.</p>
<?php endif; ?>

<section aria-label="Key numbers" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px">
  <?php $stat('soft', '<path d="M3 17l6-6 4 4 8-8M15 7h6v6"/>', 'Monthly recurring', Money::format($mrr), 'Yearly plans counted as 1/12'); ?>
  <?php $stat('ok', '<rect x="3" y="4" width="18" height="6" rx="2"/><rect x="3" y="14" width="18" height="6" rx="2"/><path d="M7 7h.01M7 17h.01"/>', 'Active services', (string) $activeCount, $newThisMonth . ' new this month'); ?>
  <?php $stat('warn', '<path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h5"/>', 'Overdue invoices', (string) $overdue['count'], $overdue['count'] ? Money::format($overdue['kobo']) . ' outstanding' : 'Nothing overdue'); ?>
  <?php $stat('bad', '<path d="M12 3l9 16H3zM12 10v4M12 17h.01"/>', 'Setup failures', (string) $failures, $failures ? 'Needs a retry' : 'All orders set up'); ?>
</section>

<div style="display:flex;flex-wrap:wrap;gap:20px">
  <section class="card" aria-label="Revenue" style="flex:2 1 460px;min-width:0;padding:24px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><h2 style="font-size:20px;font-weight:600">Revenue, last 12 months</h2><span class="muted" style="font-size:13px"><?= e(Money::format($revTotal)) ?> in total</span></div>
    <?php if ($revTotal === 0): ?>
      <p class="muted" style="padding:40px 0;text-align:center">No payments yet. Revenue appears here as customers pay.</p>
    <?php else: ?>
      <svg viewBox="0 0 640 230" role="img" aria-label="Bar chart of payments received in each of the last 12 months" style="width:100%;height:auto;display:block">
        <?php foreach ($revenue as $i => $m): $h = (int) round(160 * $m['kobo'] / $revMax); $x = 12 + $i * 52; ?>
          <rect x="<?= $x ?>" y="<?= 190 - $h ?>" width="36" height="<?= max($m['kobo'] > 0 ? 3 : 0, $h) ?>" rx="5" style="fill:var(--primary);opacity:<?= $i === 11 ? '1' : '.55' ?>"><title><?= e($m['label'] . ': ' . Money::format($m['kobo'])) ?></title></rect>
          <?php if ($m['kobo'] > 0): ?><text x="<?= $x + 18 ?>" y="<?= 184 - $h ?>" text-anchor="middle" font-size="11" style="fill:var(--muted)"><?= e($short($m['kobo'])) ?></text><?php endif; ?>
          <text x="<?= $x + 18 ?>" y="212" text-anchor="middle" font-size="12" style="fill:var(--muted)"><?= e($m['label']) ?></text>
        <?php endforeach; ?>
        <line x1="0" y1="190" x2="640" y2="190" style="stroke:var(--line)" stroke-width="1"/>
      </svg>
      <table style="position:absolute;left:-9999px"><caption>Payments received per month</caption><tbody><?php foreach ($revenue as $m): ?><tr><th><?= e($m['month']) ?></th><td><?= e(Money::format($m['kobo'])) ?></td></tr><?php endforeach; ?></tbody></table>
    <?php endif; ?>
  </section>

  <section class="card" aria-label="Service status" style="flex:1 1 280px;min-width:0;padding:24px;display:flex;flex-direction:column;gap:16px">
    <h2 style="font-size:20px;font-weight:600">Service status</h2>
    <?php if ($totalSvc === 0): ?>
      <p class="muted">No services yet. Import your WHM accounts to see them here.</p>
    <?php else: ?>
    <div style="display:flex;align-items:center;gap:22px;flex-wrap:wrap">
      <svg width="130" height="130" viewBox="0 0 120 120" role="img" aria-label="Services: <?= (int) $status['active'] ?> active, <?= (int) $status['overdue'] ?> overdue, <?= (int) $status['suspended'] ?> suspended">
        <?php $c = 2 * M_PI * 40; $offset = 0;
        foreach ([['active', 'var(--ok-fg)'], ['overdue', 'var(--warn-fg)'], ['suspended', 'var(--bad-fg)']] as [$k, $col]):
            $len = $c * $status[$k] / $totalSvc; if ($len <= 0) { continue; } ?>
          <circle cx="60" cy="60" r="40" fill="none" stroke-width="18" style="stroke:<?= $col ?>" stroke-dasharray="<?= round($len, 2) ?> <?= round($c - $len, 2) ?>" stroke-dashoffset="<?= round(-$offset, 2) ?>" transform="rotate(-90 60 60)"/>
        <?php $offset += $len; endforeach; ?>
        <text x="60" y="66" text-anchor="middle" font-size="22" font-weight="600" style="fill:var(--text)"><?= (int) $totalSvc ?></text>
      </svg>
      <ul style="margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:12px;font-size:15px">
        <li style="display:flex;align-items:center;gap:10px"><span aria-hidden="true" style="width:10px;height:10px;border-radius:50%;background:var(--ok-fg)"></span>Active · <?= (int) $status['active'] ?></li>
        <li style="display:flex;align-items:center;gap:10px"><span aria-hidden="true" style="width:10px;height:10px;border-radius:50%;background:var(--warn-fg)"></span>Overdue · <?= (int) $status['overdue'] ?></li>
        <li style="display:flex;align-items:center;gap:10px"><span aria-hidden="true" style="width:10px;height:10px;border-radius:50%;background:var(--bad-fg)"></span>Suspended · <?= (int) $status['suspended'] ?></li>
      </ul>
    </div>
    <?php endif; ?>
  </section>
</div>

<div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
  <section class="card" aria-label="Recent orders" style="flex:1.2 1 420px;min-width:0;padding:24px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px"><h2 style="font-size:20px;font-weight:600">Recent orders</h2><?php if ($needsYou): ?><span class="chip bad"><?= (int) $needsYou ?> need<?= $needsYou === 1 ? 's' : '' ?> you</span><?php endif; ?></div>
    <?php if (!$orders): ?><p class="muted">No orders yet. When a customer orders from <code>/order</code>, it shows up here.</p><?php endif; ?>
    <?php foreach ($orders as $o): ?>
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;padding:14px 0;border-top:1px solid var(--line2)">
        <div><div style="font-weight:500"><?= e($o['client_name']) ?></div>
          <div class="muted" style="font-size:13px"><?= e($o['domain']) ?> · <?= e($o['package_name']) ?> · <?= e($o['cycle']) ?> · <?= e(Money::format((int) $o['amount_kobo'])) ?></div>
          <?php if ($o['status'] === 'failed'): ?><div style="font-size:13px;color:var(--bad-fg)"><?= e($o['last_error']) ?></div><?php endif; ?></div>
        <div style="display:flex;gap:8px;align-items:center">
          <?php if ($o['status'] === 'failed'): ?>
            <span class="chip bad">Setup failed</span>
            <form method="post" action="<?= e($base) ?>/admin/orders/<?= (int) $o['id'] ?>/retry"><?= $csrf->field() ?><button class="btn" style="height:36px;font-size:14px;padding:0 16px">Retry setup</button></form>
          <?php else: echo match ($o['status']) { 'complete' => '<span class="chip ok">Active</span>', 'pending_payment' => '<span class="chip warn">Awaiting payment</span>', default => '<span class="chip info">Setting up</span>' }; endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <p class="muted" style="font-size:13px;margin-top:6px">Paid orders are set up on WHM automatically. If WHM rejects one, it lands here with the reason, and the customer is told it is being sorted.</p>
  </section>

  <section class="card" aria-label="Needs attention" style="flex:1.6 1 460px;min-width:0;padding:24px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px"><h2 style="font-size:20px;font-weight:600">Needs attention</h2><a class="lnk" style="font-size:14px" href="<?= e($base) ?>/admin/invoices?filter=overdue">All overdue invoices</a></div>
    <?php foreach ($paymentFlags as $f): ?>
      <p class="alert bad" style="margin:0 0 12px">Payment <b><?= e($f['reference']) ?></b> was for a different amount than the invoice, so nothing was activated. Check it in your Paystack dashboard.</p>
    <?php endforeach; ?>
    <?php if (!$overdueInvoices): ?><p class="muted">Nothing is overdue.</p>
    <?php else: ?>
    <div style="overflow-x:auto"><table><thead><tr><th>Client</th><th>Amount</th><th>Status</th><th><span style="position:absolute;left:-9999px">Action</span></th></tr></thead><tbody>
    <?php foreach ($overdueInvoices as $i): $days = max(1, Format::daysBetween((string) $i['due_date'], $today)); ?>
      <tr><td><div style="font-weight:500"><a class="lnk" href="<?= e($base) ?>/admin/invoices/<?= (int) $i['id'] ?>"><?= e($i['client_name']) ?></a></div><div class="muted" style="font-size:12px"><?= e($i['domain'] ?: $i['number']) ?></div></td>
        <td><?= e(Money::format((int) $i['total_kobo'])) ?></td><td><span class="chip bad">Overdue <?= (int) $days ?> day<?= $days === 1 ? '' : 's' ?></span></td>
        <td style="text-align:right"><form method="post" action="<?= e($base) ?>/admin/invoices/<?= (int) $i['id'] ?>/remind" style="display:inline"><?= $csrf->field() ?><button class="btn2" style="height:36px">Remind</button></form></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </section>
</div>

<section class="card section" aria-label="WHM check">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px"><h2 style="margin:0">WHM check</h2>
    <form method="post" action="<?= e($base) ?>/admin/drift/run"><?= $csrf->field() ?><button class="btn2">Check now</button></form></div>
  <p class="sub" style="margin-top:6px"><?= $drift['checked_at'] ? 'Last checked ' . e(Format::date($drift['checked_at'])) . '. ' : 'Not checked yet; it runs about once a night. ' ?></p>
  <?php if ($drift['items']): ?>
    <p class="alert warn" style="margin:12px 0">These services do not match WHM. Nothing was changed automatically. Open each one to decide.</p>
    <ul style="margin:0;padding-left:20px;display:flex;flex-direction:column;gap:6px">
    <?php foreach ($drift['items'] as $i): ?><li><a class="lnk" href="<?= e($base) ?>/admin/services/<?= (int) $i['service_id'] ?>"><?= e($i['domain']) ?></a>: <?= e($i['text']) ?></li><?php endforeach; ?>
    </ul>
  <?php elseif ($drift['checked_at']): ?><p style="margin:0">Everything matches WHM.</p><?php endif; ?>
</section>
