<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<div class="auth">
  <div class="auth-l">
    <div class="auth-top"><?php $this->include("partials/logo") ?><?php $this->include("partials/theme_toggle") ?></div>
    <div class="auth-c">
      <form method="post" action="<?= e($base) ?>/register" class="card auth-card">
        <?= $csrf->field() ?>
        <h1>Create account</h1>
        <?php if ($sent): ?>
          <p class="alert ok" role="status" style="margin:0">Check your email. We sent a link that confirms your address and signs you in. It expires in 15 minutes. After that you can set a password.</p>
        <?php endif; ?>
        <?php if ($error): ?><p class="alert bad" role="alert" style="margin:0"><?= e($error) ?></p><?php endif; ?>
        <div class="fld" style="margin:0"><label for="rn">Your name</label><input id="rn" name="name" class="field" autocomplete="name" value="<?= e($name) ?>" required<?= $sent ? '' : ' autofocus' ?>></div>
        <div class="fld" style="margin:0"><label for="re">Email address</label><input id="re" name="email" class="field" type="email" autocomplete="email" value="<?= e($email) ?>" required></div>
        <button class="btn"><?= $sent ? 'Send the link again' : 'Create account' ?></button>
        <p class="muted" style="text-align:center;line-height:1.6">Already have an account? <a class="lnk" href="<?= e($base) ?>/login">Log in</a></p>
      </form>
    </div>
  </div>
  <?php $this->include('partials/auth_art', ['tagline' => 'Your hosting, invoices and renewals, all in one place.']) ?>
</div>