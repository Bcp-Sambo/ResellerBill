<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<?php $a = $state['app'] ?? []; ?>
<h2>Your site</h2>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="?step=app">
  <?= $csrf->field() ?>
  <label>Company name <input name="company" value="<?= e($a['company'] ?? '') ?>" required></label>
  <label>Address of this billing site <input name="url" value="<?= e($a['url'] ?? $detectedUrl) ?>" required></label>
  <p class="muted">No slash at the end. It is used in emails and payment links.</p>
  <label>Timezone
    <select name="timezone">
      <?php foreach ($timezones as $tz): ?>
        <option<?= ($a['timezone'] ?? 'Africa/Lagos') === $tz ? ' selected' : '' ?>><?= e($tz) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button class="btn">Continue</button>
</form>
