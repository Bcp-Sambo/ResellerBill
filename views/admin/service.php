<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $s  @var array $invoices */
$suspended = $s['status'] === 'suspended';
$active = $s['status'] === 'active';
?>
<div class="page-head"><div><h1><?= e($s['domain']) ?></h1><p><?= e($s['client_name']) ?> · <?= e($s['client_email']) ?></p></div>
  <div class="row" style="margin:0"><span class="chip <?= $active ? 'ok' : ($suspended ? 'bad' : 'neutral') ?>"><?= e(ucfirst(str_replace('_', ' ', $s['status']))) ?></span><a class="btn2" href="<?= e($base) ?>/admin/services">All services</a></div></div>

<section class="card section" aria-label="Details">
  <div class="grid2">
    <div><div class="muted">cPanel user</div><div><?= e($s['cpanel_user']) ?></div></div>
    <div><div class="muted">Package</div><div><?= e($s['package_name']) ?> · <?= e($s['cycle']) ?></div></div>
    <div><div class="muted">Price</div><div><?= e(Money::format((int) $s['price_kobo'])) ?> per <?= $s['cycle'] === 'yearly' ? 'year' : 'month' ?></div></div>
    <div><div class="muted">Next due</div><div><?= e(Format::date($s['next_due_date'])) ?></div></div>
    <?php if ($suspended): ?><div><div class="muted">Suspended</div><div><?= e(Format::date($s['suspended_at'])) ?> · <?= $s['suspend_reason'] === 'overdue' ? 'unpaid invoice (restores itself on payment)' : ($s['suspend_reason'] === 'manual' ? 'by an admin (only an admin can restore it)' : 'reason unknown') ?></div></div><?php endif; ?>
  </div>
  <div class="row">
    <?php if ($active): ?><form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/suspend" onsubmit="return confirm('Suspend <?= e($s['domain']) ?> now? Its website and email go offline.')"><?= $csrf->field() ?><button class="btn2">Suspend now</button></form><?php endif; ?>
    <?php if ($suspended): ?><form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/unsuspend"><?= $csrf->field() ?><button class="btn">Unsuspend</button></form><?php endif; ?>
  </div>
</section>

<section class="card section" aria-label="Automatic suspension">
  <h2>Automatic suspension</h2>
  <p class="sub">When a renewal invoice stays unpaid past the grace period, this service is suspended automatically. Turn it off for accounts that should never be suspended.</p>
  <form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/auto-suspend" class="row" style="margin-top:0"><?= $csrf->field() ?>
    <label style="display:flex;align-items:center;gap:8px;font-size:15px"><input type="checkbox" name="auto_suspend" value="1"<?= $s['auto_suspend'] ? ' checked' : '' ?> style="accent-color:var(--primary);width:18px;height:18px">Suspend automatically when unpaid</label>
    <button class="btn2">Save</button>
  </form>
</section>

<?php if ($invoices): ?>
<section class="card section" aria-label="Invoices"><h2>Invoices</h2>
  <div style="overflow-x:auto"><table><thead><tr><th>Invoice</th><th>Amount</th><th>Due</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($invoices as $i): ?>
    <tr><td style="font-weight:500"><a class="lnk" href="<?= e($base) ?>/admin/invoices/<?= (int) $i['id'] ?>"><?= e($i['number']) ?></a></td><td><?= e(Money::format((int) $i['total_kobo'])) ?></td><td style="white-space:nowrap"><?= e(Format::date($i['due_date'])) ?></td><td><span class="chip <?= e($i['d']['tone']) ?>"><?= e($i['d']['label']) ?></span></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>
