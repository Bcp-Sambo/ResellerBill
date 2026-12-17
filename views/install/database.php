<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<?php $d = $state["db"] ?? []; ?>
<h2>Database</h2>
<p class="muted">Create an empty MySQL database and user in cPanel (MySQL Databases), then enter them here.</p>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="?step=database" data-test-form>
  <?= $csrf->field() ?>
  <label>Database host <input name="host" value="<?= e($d['host'] ?? 'localhost') ?>" required></label>
  <label>Database name <input name="name" value="<?= e($d['name'] ?? '') ?>" required></label>
  <label>Database user <input name="user" value="<?= e($d['user'] ?? '') ?>" required></label>
  <label>Database password <input name="pass" type="password" autocomplete="off"></label>
  <div class="status" data-status hidden role="status" aria-live="polite"></div>
  <button class="btn" data-test>Test and continue</button>
</form>
