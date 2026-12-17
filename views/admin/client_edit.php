<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var array $c  @var array $v  @var array $errors */
$f = function (string $key, string $label, string $type = 'text', string $hint = '', string $extra = '') use ($v, $errors): void { ?>
  <div class="fld"><label for="f_<?= e($key) ?>"><?= e($label) ?></label>
    <input class="field" id="f_<?= e($key) ?>" name="<?= e($key) ?>" type="<?= e($type) ?>" value="<?= e($v[$key] ?? '') ?>" <?= $extra ?><?= isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="e_' . e($key) . '"' : '' ?>>
    <?php if ($hint): ?><span class="hint"><?= e($hint) ?></span><?php endif; ?>
    <?php if (isset($errors[$key])): ?><span class="hint" id="e_<?= e($key) ?>" role="alert" style="color:var(--bad-fg)"><?= e($errors[$key]) ?></span><?php endif; ?>
  </div>
<?php }; ?>
<?php $isNew = $c === null; $back = $base . '/admin/clients' . ($isNew ? '' : '/' . (int) $c['id']); ?>
<div class="page-head"><div><h1><?= $isNew ? 'Add a client' : 'Edit client' ?></h1><p><?= $isNew ? 'Someone you bill who is not in the list yet.' : e($c['name']) ?></p></div><a class="btn2" href="<?= e($back) ?>">Cancel</a></div>
<?php if ($errors): ?><p class="alert bad" role="alert">Some details need attention. Nothing was saved.</p><?php endif; ?>
<form method="post" action="<?= e($isNew ? $base . '/admin/clients' : $base . '/admin/clients/' . (int) $c['id']) ?>" style="display:flex;flex-direction:column;gap:20px">
  <?= $csrf->field() ?>
  <section class="card section" aria-labelledby="h_who"><h2 id="h_who">Who</h2>
    <div class="grid2">
      <?php $f('name', 'Name', 'text', '', 'required maxlength="150"') ?>
      <?php $f('email', 'Email', 'email', $isNew ? 'Their login links go here. They can log in with an emailed link at any time.' : 'Their login links go here. If you change it, their password is removed and they confirm the new address with an email link.', 'required maxlength="190"') ?>
      <?php $f('company', 'Company (optional)', 'text', '', 'maxlength="150"') ?>
      <?php $f('phone', 'Phone', 'tel', '', 'maxlength="40" placeholder="+234 801 234 5678"') ?>
    </div>
  </section>
  <section class="card section" aria-labelledby="h_addr"><h2 id="h_addr">Billing address</h2>
    <div class="grid2">
      <?php $f('address', 'Street address', 'text', 'Printed on their invoices.', 'maxlength="255"') ?>
      <?php $f('city', 'City', 'text', '', 'maxlength="100"') ?>
      <?php $f('state', 'State / region', 'text', '', 'maxlength="100"') ?>
      <?php $f('country', 'Country', 'text', '', 'maxlength="100"') ?>
    </div>
  </section>
  <div class="row" style="margin:0"><button class="btn"><?= $isNew ? 'Add client' : 'Save details' ?></button><a class="btn2" href="<?= e($back) ?>">Cancel</a></div>
</form>