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
    <div><div class="muted">Next due</div><div><?= e(Format::date($s['next_due_date'])) ?></div>
      <form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/due" class="row" style="margin-top:6px"><?= $csrf->field() ?>
        <input type="date" name="due" class="field" aria-label="Next due date" value="<?= e((string) $s['next_due_date']) ?>" required style="width:170px;height:36px"><button class="btn2" style="height:36px">Change date</button></form></div>
    <?php if ($suspended): ?><div><div class="muted">Suspended</div><div><?= e(Format::date($s['suspended_at'])) ?> · <?= $s['suspend_reason'] === 'overdue' ? 'unpaid invoice (restores itself on payment)' : ($s['suspend_reason'] === 'manual' ? 'by an admin (only an admin can restore it)' : 'reason unknown') ?></div></div><?php endif; ?>
  </div>
  <div class="row">
    <?php if ($active): ?><form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/suspend" onsubmit="return confirm('Suspend <?= e($s['domain']) ?> now? Its website and email go offline.')"><?= $csrf->field() ?><button class="btn2">Suspend now</button></form><?php endif; ?>
    <?php if ($active): ?><form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/password-reset"><?= $csrf->field() ?><button class="btn2">Ask customer to set a cPanel password</button></form><?php endif; ?>
    <?php if ($suspended): ?><form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/unsuspend"><?= $csrf->field() ?><button class="btn">Unsuspend</button></form><?php endif; ?>
  </div>
</section>

<section class="card section" id="domains" aria-label="Domains">
  <h2>Domains</h2>
  <p class="sub">Domains that belong to this hosting account. The ones you manage are billed on the same invoice as the hosting.</p>
  <?php if ($domains): ?>
  <div style="overflow-x:auto"><table><thead><tr><th>Domain</th><th>Managed by</th><th>Expires</th><th>Renewal price</th><th></th></tr></thead><tbody>
  <?php foreach ($domains as $x): ?>
    <tr><td style="font-weight:500"><?= e($x['domain']) ?></td><td><?= $x['managed_by'] === 'client' ? 'Client' : 'You' ?></td><td style="white-space:nowrap"><?= $x['expires_at'] ? e(Format::date($x['expires_at'])) : 'Unknown' ?></td>
      <td><?= $x['managed_by'] === 'client' ? 'Not billed' : ($x['price'] === null ? 'No price set' : e(Money::format((int) $x['price']))) ?></td>
      <td style="text-align:right"><?php if ($x['domain'] !== strtolower($s['domain'])): ?><form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/domains/<?= (int) $x['id'] ?>/remove" style="display:inline"><?= $csrf->field() ?><button class="btn2" style="height:36px">Remove</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
  <form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/domains" class="row" style="margin-top:12px"><?= $csrf->field() ?>
    <input name="domain" class="field" placeholder="example.com.ng" aria-label="Domain to add" required style="width:240px">
    <select name="managed_by" class="field" aria-label="Who manages it" style="width:auto"><option value="reseller">I manage it</option><option value="client">Client manages it</option></select>
    <input name="price" class="field" inputmode="numeric" placeholder="Price ₦ (optional)" aria-label="Renewal price in naira" style="width:180px">
    <button class="btn2">Add domain</button>
  </form>
  <p class="muted" style="font-size:13px">A domain already listed under another account is moved here.</p>
</section>

<section class="card section" aria-label="Price">
  <h2>Price</h2>
  <p class="sub">What this customer pays for the hosting each <?= $s['cycle'] === 'yearly' ? 'year' : 'month' ?>. Change it for a discount or a price rise for this customer only. It applies from the next renewal invoice.</p>
  <form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/price" class="row" style="margin-top:0"><?= $csrf->field() ?>
    <div class="fld" style="margin:0"><label for="sp" style="position:absolute;left:-9999px">Price in naira</label><input id="sp" name="price" class="field" inputmode="decimal" value="<?= e(Money::plain((int) $s['price_kobo'])) ?>" style="width:160px" required></div>
    <button class="btn2">Save price</button>
  </form>
</section>

<section class="card section" aria-label="Add-on services">
  <h2>Add-on services</h2>
  <?php if ($addons): ?>
  <div style="overflow-x:auto"><table><thead><tr><th>Service</th><th>Price each <?= $s['cycle'] === 'yearly' ? 'year' : 'month' ?></th><th></th></tr></thead><tbody>
  <?php foreach ($addons as $x): ?>
    <tr><td style="font-weight:500"><?= e($x['name']) ?></td><td><?= e(Money::format((int) $x['price_kobo'])) ?></td>
      <td style="text-align:right"><form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/addons/<?= (int) $x['id'] ?>/remove" style="display:inline"><?= $csrf->field() ?><button class="btn2" style="height:36px">Remove</button></form></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php else: ?><p class="sub">None yet. Recurring add-ons, such as managed hosting, are added to every renewal invoice of this service.</p><?php endif; ?>
  <?php if ($catalog): ?>
  <form method="post" action="<?= e($base) ?>/admin/services/<?= (int) $s['id'] ?>/addons" class="row" style="margin-top:12px" data-addon-add><?= $csrf->field() ?>
    <select name="addon_id" class="field" data-search aria-label="Add-on service" style="height:44px;width:auto;min-width:220px" required>
      <option value="">Add a service…</option>
      <?php foreach ($catalog as $c): $cp = ResellerBill\Services\Addons::priceFor($c, (string) $s['cycle']); ?><option value="<?= (int) $c['id'] ?>" data-price="<?= e($cp ? Money::plain($cp) : '') ?>"><?= e($c['name']) ?><?= $cp ? ' (' . e(Money::format($cp)) . ')' : '' ?></option><?php endforeach; ?>
    </select>
    <input name="price" class="field" inputmode="decimal" placeholder="Price ₦ (default from catalog)" aria-label="Price in naira" style="width:220px">
    <button class="btn2">Add</button>
  </form>
  <?php elseif (!$addons): ?><p class="muted"><a class="lnk" href="<?= e($base) ?>/admin/addons/new">Create a recurring add-on service</a> first.</p><?php endif; ?>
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
