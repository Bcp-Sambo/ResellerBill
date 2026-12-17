<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<div class="auth">
  <div class="auth-l">
    <div class="auth-top"><?php $this->include("partials/logo") ?><?php $this->include("partials/theme_toggle") ?></div>
    <div class="auth-c">
      <div class="card auth-card">
        <?php if ($valid): ?>
          <h1>Ready to log in</h1>
          <p class="muted">Press the button to finish logging in on this device.</p>
          <form method="post" action="<?= e($base) ?>/login/verify">
            <?= $csrf->field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <button class="btn">Log in</button>
          </form>
        <?php else: ?>
          <h1>Link not valid</h1>
          <p class="alert bad" role="alert" style="margin:0">This login link has expired or was already used.</p>
          <a class="btn" href="<?= e($base) ?>/login">Get a new link</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php $this->include('partials/auth_art', ['tagline' => 'Your hosting, invoices and renewals, all in one place.']) ?>
</div>
