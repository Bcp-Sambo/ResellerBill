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
        <div class="fld" style="margin:0"><label for="em">Your email address</label><input id="em" name="email" class="field" type="email" autocomplete="username" placeholder="you@company.com" value="<?= e($email) ?>" required autofocus></div>
        <div class="fld" style="margin:0"><label for="pw">Password <span class="muted" style="font-weight:400">(if you set one)</span></label><input id="pw" name="password" class="field" type="password" autocomplete="current-password"></div>
        <button class="btn" formaction="<?= e($base) ?>/login/password">Log in</button>
        <p class="muted" style="text-align:center;margin:0">or</p>
        <button class="btn2" style="width:100%" formaction="<?= e($base) ?>/login" formnovalidate><?= $sent ? 'Send another login link' : 'Email me a login link instead' ?></button>
        <p class="muted" style="margin:0;font-size:13px;line-height:1.6">No password yet, or forgot it? The link signs you in for good measure and lets you set a new one. It expires in 15 minutes.</p>
        <p class="muted" style="text-align:center;line-height:1.6">New here? <a class="lnk" href="<?= e($base) ?>/register">Create an account</a><br>Run the hosting business? <a class="lnk" href="<?= e($base) ?>/admin/login">Admin sign in</a></p>
      </form>
    </div>
  </div>
  <?php $this->include('partials/auth_art', ['tagline' => 'Your hosting, invoices and renewals, all in one place.']) ?>
</div>
