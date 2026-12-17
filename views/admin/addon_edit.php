<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var ?array $a  @var array $v  @var array $errors */
$isNew = $a === null;
$err = fn(string $k) => isset($errors[$k]) ? '<span class="hint" role="alert" style="color:var(--bad-fg)">' . e($errors[$k]) . '</span>' : '';
$bad = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true"' : '';
$billing = $v['billing'] ?? 'recurring';
?>
<div class="page-head"><div><h1><?= $isNew ? 'Add an add-on service' : 'Edit add-on service' ?></h1><p>Something customers can buy together with hosting.</p></div><a class="btn2" href="<?= e($base) ?>/admin/addons">Cancel</a></div>
<?php if ($errors): ?><p class="alert bad" role="alert">Some details need attention. Nothing was saved.</p><?php endif; ?>
<form method="post" action="<?= e($base) ?>/admin/addons<?= $isNew ? '' : '/' . (int) $a['id'] ?>" class="card section" style="display:flex;flex-direction:column;gap:16px;max-width:680px" data-addon-form>
  <?= $csrf->field() ?>
  <div class="fld"><label for="f_name">Name</label><input class="field" id="f_name" name="name" value="<?= e($v['name']) ?>" maxlength="120" placeholder="Managed hosting" required<?= $bad('name') ?>><?= $err('name') ?></div>
  <div class="fld"><label for="f_desc">Short description (optional)</label><input class="field" id="f_desc" name="description" value="<?= e($v['description']) ?>" maxlength="255" placeholder="We handle updates, backups and security for you"></div>
  <fieldset style="border:0;margin:0;padding:0;display:flex;flex-direction:column;gap:8px">
    <legend style="font-size:14px;color:var(--muted);margin-bottom:6px">How is it paid?</legend>
    <label style="display:flex;gap:8px;align-items:flex-start"><input type="radio" name="billing" value="recurring" data-billing<?= $billing === 'recurring' ? ' checked' : '' ?> style="accent-color:var(--primary);width:18px;height:18px;margin-top:2px"><span><b style="font-weight:500">Recurring</b><br><span class="muted">Charged again on every renewal of the hosting (monthly or yearly, matching the customer's cycle).</span></span></label>
    <label style="display:flex;gap:8px;align-items:flex-start"><input type="radio" name="billing" value="one_time" data-billing<?= $billing === 'one_time' ? ' checked' : '' ?> style="accent-color:var(--primary);width:18px;height:18px;margin-top:2px"><span><b style="font-weight:500">One-time</b><br><span class="muted">Charged once, on the first invoice.</span></span></label>
  </fieldset>
  <div class="grid2" data-prices="recurring"<?= $billing === 'recurring' ? '' : ' hidden' ?>>
    <div class="fld"><label for="f_pm">Monthly price (₦)</label><input class="field" id="f_pm" name="price_monthly" inputmode="decimal" value="<?= e($v['price_monthly']) ?>" placeholder="5,000"<?= $bad('price_monthly') ?>><?= $err('price_monthly') ?></div>
    <div class="fld"><label for="f_py">Yearly price (₦)</label><input class="field" id="f_py" name="price_yearly" inputmode="decimal" value="<?= e($v['price_yearly']) ?>" placeholder="60,000"<?= $bad('price_yearly') ?>><span class="hint">Empty means 12 × monthly.</span><?= $err('price_yearly') ?></div>
  </div>
  <div class="fld" data-prices="one_time"<?= $billing === 'one_time' ? '' : ' hidden' ?> style="max-width:300px"><label for="f_po">Price (₦)</label><input class="field" id="f_po" name="price_once" inputmode="decimal" value="<?= e($v['price_once']) ?>" placeholder="15,000"<?= $bad('price_once') ?>><?= $err('price_once') ?></div>
  <label style="display:flex;align-items:center;gap:8px;font-size:15px"><input type="checkbox" name="active" value="1"<?= ($v['active'] ?? '1') === '1' ? ' checked' : '' ?> style="accent-color:var(--primary);width:18px;height:18px">Offer it on the order page</label>
  <div class="row" style="margin:0"><button class="btn"><?= $isNew ? 'Add service' : 'Save' ?></button><a class="btn2" href="<?= e($base) ?>/admin/addons">Cancel</a></div>
</form>
