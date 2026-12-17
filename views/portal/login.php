<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<div class="auth">
  <div class="auth-l">
    <div class="auth-top"><?php $this->include("partials/logo") ?><?php $this->include("partials/theme_toggle") ?></div>
    <div class="auth-c">
      <form method="post" action="<?= e($base) ?>/login" class="card auth-card">
        <?= $csrf->field() ?>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px"><h1>Login</h1></div>
        <?php if ($sent): ?>
          <p class="alert ok" role="status" style="margin:0">If that email has an account, we sent a login link. It expires in 15 minutes.</p>
        <?php endif; ?>
        <?php if ($error): ?><p class="alert bad" role="alert" style="margin:0"><?= e($error) ?></p><?php endif; ?>
        <div class="fld" style="margin:0"><label for="em">Your email address</label><input id="em" name="email" class="field" type="email" autocomplete="email" placeholder="you@company.com" value="<?= e($email) ?>" required autofocus></div>
        <p class="muted" style="margin-top:-4px">No password needed. We email you a one-time link that expires in 15 minutes.</p>
        <button class="btn"><?= $sent ? 'Send another link' : 'Email me a login link' ?></button>
        <p class="muted" style="text-align:center;line-height:1.6">New here? Your hosting provider adds you when you order.<br>Run the hosting business? <a class="lnk" href="<?= e($base) ?>/admin/login">Admin sign in</a></p>
      </form>
    </div>
  </div>
  <?php $this->include('partials/auth_art', ['tagline' => 'Your hosting, invoices and renewals, all in one place.']) ?>
</div>
