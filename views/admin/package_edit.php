<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var array $p  @var array $v  @var array $errors */
?>
<div class="page-head"><div><h1>Edit package</h1><p>WHM plan: <?= e($p['whm_plan']) ?> (this never changes)</p></div><a class="btn2" href="<?= e($base) ?>/admin/packages">Cancel</a></div>
<?php if ($errors): ?><p class="alert bad" role="alert">Some details need attention. Nothing was saved.</p><?php endif; ?>
<form method="post" action="<?= e($base) ?>/admin/packages/<?= (int) $p['id'] ?>" class="card section" style="display:flex;flex-direction:column;gap:16px;max-width:640px">
  <?= $csrf->field() ?>
  <div class="fld"><label for="f_name">Name customers see</label>
    <input class="field" id="f_name" name="name" value="<?= e($v['name'] ?? '') ?>" maxlength="60" required<?= isset($errors['name']) ? ' aria-invalid="true"' : '' ?>>
    <span class="hint">Shown on the order page and in their account. The WHM plan name is not changed.</span>
    <?php if (isset($errors['name'])): ?><span class="hint" role="alert" style="color:var(--bad-fg)"><?= e($errors['name']) ?></span><?php endif; ?></div>
  <div class="fld"><label for="f_features">What it includes</label>
    <textarea class="field" id="f_features" name="features" rows="7" style="height:auto;padding:12px 16px" placeholder="10 GB SSD storage&#10;5 email accounts&#10;Free SSL certificate"<?= isset($errors['features']) ? ' aria-invalid="true"' : '' ?>><?= e($v['features'] ?? '') ?></textarea>
    <span class="hint">One feature per line, up to 10 lines of 80 characters. Leave it empty to show the disk, email and domain numbers from WHM instead.</span>
    <?php if (isset($errors['features'])): ?><span class="hint" role="alert" style="color:var(--bad-fg)"><?= e($errors['features']) ?></span><?php endif; ?></div>
  <div class="row" style="margin:0"><button class="btn">Save package</button><a class="btn2" href="<?= e($base) ?>/admin/packages">Cancel</a></div>
</form>
