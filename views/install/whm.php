<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<?php $w = $state['whm_form'] ?? []; ?>
<h2>Connect to WHM</h2>
<p class="muted">Use your reseller WHM login and an API token (WHM &gt; Manage API Tokens). The token is stored encrypted and is never shown again.</p>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="?step=whm" data-test-form>
  <?= $csrf->field() ?>
  <label>WHM host (for example server1.example.com) <input name="host" value="<?= e($w['host'] ?? '') ?>"></label>
  <label>WHM username <input name="user" value="<?= e($w['user'] ?? '') ?>"></label>
  <label>API token <input name="token" type="password" autocomplete="off"></label>
  <div class="status" data-status hidden role="status" aria-live="polite"></div>
  <button class="btn" data-test>Test connection and continue</button>
  <button class="btn secondary" name="action" value="skip" formnovalidate>Skip for now</button>
</form>
<p class="muted">If you skip, you can add the WHM details later in Settings.</p>
