<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<?php $a = $state['admin'] ?? []; ?>
<h2>Your admin account</h2>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="?step=admin">
  <?= $csrf->field() ?>
  <label>Your name <input name="name" value="<?= e($a['name'] ?? '') ?>" required></label>
  <label>Email <input name="email" type="email" value="<?= e($a['email'] ?? '') ?>" required></label>
  <label>Password (10+ characters) <input name="password" type="password" minlength="10" autocomplete="new-password" required></label>
  <label>Repeat password <input name="password2" type="password" minlength="10" autocomplete="new-password" required></label>
  <button class="btn">Continue</button>
</form>
