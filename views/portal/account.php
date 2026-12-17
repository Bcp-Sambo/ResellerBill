<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var array $c  @var array $v  @var array $errors  @var string $pwError  @var bool $hasPassword  @var bool $fresh  @var bool $verified */
$f = function (string $key, string $label, string $auto, string $extra = '') use ($v, $errors): void { ?>
  <div class="fld"><label for="a_<?= e($key) ?>"><?= e($label) ?></label>
    <input class="field" id="a_<?= e($key) ?>" name="<?= e($key) ?>" autocomplete="<?= e($auto) ?>" value="<?= e($v[$key] ?? '') ?>" <?= $extra ?><?= isset($errors[$key]) ? ' aria-invalid="true"' : '' ?>>
    <?php if (isset($errors[$key])): ?><span class="hint" role="alert" style="color:var(--bad-fg)"><?= e($errors[$key]) ?></span><?php endif; ?></div>
<?php }; ?>
<div class="page-head"><div><h1>Your account</h1><p><?= e($c['email']) ?></p></div></div>
<?php if ($errors): ?><p class="alert bad" role="alert">Some details need attention. Nothing was saved.</p><?php endif; ?>

<form method="post" action="<?= e($base) ?>/portal/account" class="card section" style="display:flex;flex-direction:column;gap:16px" aria-labelledby="h_details">
  <?= $csrf->field() ?>
  <h2 id="h_details">Your details</h2>
  <p class="muted" style="margin:0">These appear on your invoices. To change your email address, contact us.</p>
  <div class="grid2">
    <?php $f('name', 'Name', 'name', 'required maxlength="150"') ?>
    <?php $f('company', 'Company (optional)', 'organization', 'maxlength="150"') ?>
    <?php $f('phone', 'Phone', 'tel', 'type="tel" maxlength="40" placeholder="+234 801 234 5678"') ?>
    <?php $f('address', 'Street address', 'street-address', 'maxlength="255"') ?>
    <?php $f('city', 'City', 'address-level2', 'maxlength="100"') ?>
    <?php $f('state', 'State / region', 'address-level1', 'maxlength="100"') ?>
    <?php $f('country', 'Country', 'country-name', 'maxlength="100"') ?>
  </div>
  <div class="row" style="margin:0"><button class="btn">Save details</button></div>
</form>

<form method="post" action="<?= e($base) ?>/portal/account/password" class="card section" style="display:flex;flex-direction:column;gap:16px;margin-top:20px" aria-labelledby="h_pw">
  <?= $csrf->field() ?>
  <h2 id="h_pw"><?= $hasPassword ? 'Change your password' : 'Set a password' ?></h2>
  <?php if (!$hasPassword): ?><p class="muted" style="margin:0">With a password you do not need to wait for an email each time you log in. You can still use an email link whenever you like.</p><?php endif; ?>
  <?php if (!$verified): ?>
    <p class="alert warn" style="margin:0">Your email address is not confirmed yet. Log out and log in with the link we email you, then come back here to set a password.</p>
  <?php else: ?>
    <?php if ($pwError): ?><p class="alert bad" role="alert" style="margin:0"><?= e($pwError) ?></p><?php endif; ?>
    <input type="text" name="username" value="<?= e($c['email']) ?>" autocomplete="username" hidden aria-hidden="true" tabindex="-1">
    <div class="grid2">
      <?php if ($hasPassword && !$fresh): ?>
        <div class="fld"><label for="p_cur">Current password</label><input class="field" id="p_cur" name="current_password" type="password" autocomplete="current-password" required></div>
        <div></div>
      <?php endif; ?>
      <div class="fld"><label for="p_new">New password</label><input class="field" id="p_new" name="new_password" type="password" autocomplete="new-password" minlength="10" maxlength="128" required><span class="hint">At least 10 characters.</span></div>
      <div class="fld"><label for="p_con">Repeat new password</label><input class="field" id="p_con" name="confirm_password" type="password" autocomplete="new-password" minlength="10" maxlength="128" required></div>
    </div>
    <?php if ($hasPassword && $fresh): ?><p class="muted" style="margin:0">You just signed in with an email link, so you do not need your old password.</p><?php endif; ?>
    <div class="row" style="margin:0"><button class="btn"><?= $hasPassword ? 'Change password' : 'Save password' ?></button></div>
  <?php endif; ?>
</form>
