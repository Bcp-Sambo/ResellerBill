<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var ?array $p  @var array $v  @var array $errors  @var array $affected */
$isNew = $p === null;
$action = $isNew ? $base . '/admin/packages' : $base . '/admin/packages/' . (int) $p['id'];
$err = fn(string $k) => isset($errors[$k]) ? '<span class="hint" role="alert" style="color:var(--bad-fg)">' . e($errors[$k]) . '</span>' : '';
$bad = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true"' : '';
$count = $isNew ? 0 : $affected['monthly']['all'] + $affected['yearly']['all'];
$std = $isNew ? 0 : $affected['monthly']['standard'] + $affected['yearly']['standard'];
?>
<div class="page-head"><div><h1><?= $isNew ? 'Add a package' : 'Edit package' ?></h1><p><?= $isNew ? 'A hosting package that already exists on WHM.' : 'WHM plan: ' . e($p['whm_plan']) . ' (this never changes)' ?></p></div><a class="btn2" href="<?= e($base) ?>/admin/packages">Cancel</a></div>
<?php if ($errors): ?><p class="alert bad" role="alert">Some details need attention. Nothing was saved.</p><?php endif; ?>
<form method="post" action="<?= e($action) ?>" class="card section" style="display:flex;flex-direction:column;gap:16px;max-width:680px">
  <?= $csrf->field() ?>
  <?php if ($isNew): ?>
  <div class="fld"><label for="f_plan">WHM package name</label>
    <input class="field" id="f_plan" name="whm_plan" value="<?= e($v['whm_plan'] ?? '') ?>" maxlength="100" required<?= $bad('whm_plan') ?>>
    <span class="hint">Exactly as it appears in WHM. New accounts are created on this plan, so it must exist there.</span><?= $err('whm_plan') ?></div>
  <?php endif; ?>
  <div class="fld"><label for="f_name">Name customers see</label>
    <input class="field" id="f_name" name="name" value="<?= e($v['name'] ?? '') ?>" maxlength="60" required<?= $bad('name') ?>>
    <span class="hint">Shown on the order page and in their account.</span><?= $err('name') ?></div>
  <div class="grid2">
    <div class="fld"><label for="f_m">Monthly price (₦)</label><input class="field" id="f_m" name="monthly" inputmode="decimal" value="<?= e($v['monthly'] ?? '') ?>" placeholder="2,500"<?= $bad('monthly') ?>><?= $err('monthly') ?></div>
    <div class="fld"><label for="f_y">Yearly price (₦)</label><input class="field" id="f_y" name="yearly" inputmode="decimal" value="<?= e($v['yearly'] ?? '') ?>" placeholder="30,000"<?= $bad('yearly') ?>><span class="hint">Empty means 12 × monthly. Type a lower price to give a yearly discount.</span><?= $err('yearly') ?></div>
  </div>
  <div class="fld"><label for="f_features">What it includes</label>
    <textarea class="field" id="f_features" name="features" rows="6" style="height:auto;padding:12px 16px" placeholder="10 GB SSD storage&#10;5 email accounts&#10;Free SSL certificate"<?= $bad('features') ?>><?= e($v['features'] ?? '') ?></textarea>
    <span class="hint">One feature per line, up to 10 lines of 80 characters. Empty shows the disk, email and domain numbers from WHM instead.</span><?= $err('features') ?></div>
  <div class="grid2">
    <?php foreach (['ns1' => 'Nameserver 1', 'ns2' => 'Nameserver 2', 'server_ip' => 'Server IP'] as $k => $label): ?>
    <div class="fld"><label for="f_<?= e($k) ?>"><?= e($label) ?> (optional)</label><input class="field" id="f_<?= e($k) ?>" name="<?= e($k) ?>" value="<?= e($v[$k] ?? '') ?>" maxlength="<?= $k === 'server_ip' ? 45 : 190 ?>" placeholder="Same as Settings"></div>
    <?php endforeach; ?>
  </div>
  <label style="display:flex;align-items:center;gap:8px;font-size:15px"><input type="checkbox" name="orderable" value="1"<?= ($v['orderable'] ?? '0') === '1' || ($v['orderable'] ?? 0) === 1 ? ' checked' : '' ?> style="accent-color:var(--primary);width:18px;height:18px">Customers can order this package (needs a price)</label>
  <?php if (!$isNew && $count > 0): ?>
  <fieldset style="border:1px solid var(--line);border-radius:12px;padding:14px 16px;margin:0">
    <legend style="padding:0 6px;font-weight:500">If you change the price</legend>
    <p class="muted" style="margin:0 0 10px"><?= (int) $count ?> account<?= $count === 1 ? '' : 's' ?> buy this package. <?= (int) $std ?> pay the current standard price; the rest have a special price.</p>
    <label style="display:flex;gap:8px;align-items:flex-start;margin-bottom:8px"><input type="radio" name="apply" value="" checked style="accent-color:var(--primary);width:18px;height:18px;margin-top:2px"><span>Only new orders pay the new price. Existing accounts keep what they pay now.</span></label>
    <label style="display:flex;gap:8px;align-items:flex-start"><input type="radio" name="apply" value="standard" style="accent-color:var(--primary);width:18px;height:18px;margin-top:2px"><span>Move accounts on the standard price to the new price from their next renewal invoice. Accounts with a special price are not touched. Renewal invoices already created keep their amount.</span></label>
  </fieldset>
  <?php endif; ?>
  <div class="row" style="margin:0"><button class="btn"><?= $isNew ? 'Add package' : 'Save package' ?></button><a class="btn2" href="<?= e($base) ?>/admin/packages">Cancel</a></div>
</form>
