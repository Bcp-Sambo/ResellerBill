<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<div class="auth">
  <div class="auth-l">
    <div class="auth-top"><?php $this->include("partials/logo") ?><?php $this->include("partials/theme_toggle") ?></div>
    <div class="auth-c">
      <form method="post" action="<?= e($base) ?>/admin/login" class="card auth-card">
        <?= $csrf->field() ?>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px"><h1>Admin login</h1><span class="chip info">Admin area</span></div>
        <?php if ($error): ?><p class="alert bad" role="alert" style="margin:0"><?= e($error) ?></p><?php endif; ?>
        <div class="fld" style="margin:0"><label for="ae">Admin email</label><input id="ae" name="email" class="field" type="email" autocomplete="username" placeholder="admin@yourhosting.com" value="<?= e($email) ?>" required autofocus></div>
        <div class="fld" style="margin:0"><label for="ap">Password</label><input id="ap" name="password" class="field" type="password" autocomplete="current-password" placeholder="Your password" required></div>
        <button class="btn">Sign in</button>
        <p class="muted" style="text-align:center">Looking for your hosting account? <a class="lnk" href="<?= e($base) ?>/login">Customer login</a></p>
      </form>
    </div>
  </div>
  <?php $this->include('partials/auth_art') ?>
</div>
