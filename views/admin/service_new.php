<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Money;

/** @var array $v  @var array $errors  @var array $clients  @var array $packages */
$err = fn(string $k) => isset($errors[$k]) ? '<span class="hint" role="alert" style="color:var(--bad-fg)">' . e($errors[$k]) . '</span>' : '';
$bad = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true"' : '';
?>
<div class="page-head"><div><h1>Add a service</h1><p>Record a hosting account that already exists on WHM, and start billing it.</p></div><a class="btn2" href="<?= e($base) ?>/admin/services">Cancel</a></div>
<?php if ($errors): ?><p class="alert bad" role="alert">Some details need attention. Nothing was saved.</p><?php endif; ?>
<form method="post" action="<?= e($base) ?>/admin/services" class="card section" style="display:flex;flex-direction:column;gap:16px;max-width:720px" data-service-form>
  <?= $csrf->field() ?>
  <div class="fld"><label for="s_client">Client</label>
    <select id="s_client" name="client_id" class="field" data-search required<?= $bad('client_id') ?>><option value="">Choose a client</option>
      <?php foreach ($clients as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) ($v['client_id'] ?? '') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?> (<?= e($c['email']) ?>)</option><?php endforeach; ?>
    </select><span class="hint">Type to search. <a class="lnk" href="<?= e($base) ?>/admin/clients/new">Add a new client</a> first if they are not listed.</span><?= $err('client_id') ?></div>
  <div class="grid2">
    <div class="fld"><label for="s_domain">Domain</label><input class="field" id="s_domain" name="domain" value="<?= e($v['domain'] ?? '') ?>" placeholder="yourbusiness.com" autocapitalize="none" required<?= $bad('domain') ?>><?= $err('domain') ?></div>
    <div class="fld"><label for="s_user">cPanel username</label><input class="field" id="s_user" name="cpanel_user" value="<?= e($v['cpanel_user'] ?? '') ?>" autocapitalize="none" maxlength="32" required<?= $bad('cpanel_user') ?>><span class="hint">Exactly as in WHM. It is checked there when WHM is connected.</span><?= $err('cpanel_user') ?></div>
  </div>
  <div class="fld"><label for="s_pkg">Package</label>
    <select id="s_pkg" name="package_id" class="field" data-search required<?= $bad('package_id') ?>><option value="">Choose a package</option>
      <?php foreach ($packages as $p): ?><option value="<?= (int) $p['id'] ?>" data-m="<?= e(Money::plain((int) $p['price_monthly_kobo'])) ?>" data-y="<?= e(Money::plain((int) $p['price_yearly_kobo'])) ?>"<?= (string) ($v['package_id'] ?? '') === (string) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
    </select><?= $err('package_id') ?></div>
  <div class="grid2">
    <fieldset style="border:0;margin:0;padding:0"><legend style="font-size:14px;color:var(--muted);margin-bottom:8px">Billing cycle</legend>
      <label style="display:inline-flex;align-items:center;gap:8px;margin-right:18px"><input type="radio" name="cycle" value="monthly" data-cycle<?= ($v['cycle'] ?? 'monthly') === 'monthly' ? ' checked' : '' ?> style="accent-color:var(--primary);width:18px;height:18px">Monthly</label>
      <label style="display:inline-flex;align-items:center;gap:8px"><input type="radio" name="cycle" value="yearly" data-cycle<?= ($v['cycle'] ?? '') === 'yearly' ? ' checked' : '' ?> style="accent-color:var(--primary);width:18px;height:18px">Yearly</label></fieldset>
    <div class="fld"><label for="s_due">Next payment due</label><input class="field" id="s_due" name="due" type="date" value="<?= e($v['due'] ?? '') ?>" required<?= $bad('due') ?>><?= $err('due') ?></div>
  </div>
  <div class="fld" style="max-width:300px"><label for="s_price">Price (₦) each cycle</label><input class="field" id="s_price" name="price" inputmode="decimal" value="<?= e($v['price'] ?? '') ?>" placeholder="Package price"<?= $bad('price') ?>><span class="hint">Leave empty to use the package price. Type a different amount for a special price.</span><?= $err('price') ?></div>
  <div class="row" style="margin:0"><button class="btn">Add service</button><a class="btn2" href="<?= e($base) ?>/admin/services">Cancel</a></div>
</form>
