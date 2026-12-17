<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<h2>Ready to install</h2>
<ul>
  <li>Database: <?= e($state['db']['name'] ?? '') ?> on <?= e($state['db']['host'] ?? '') ?></li>
  <li>Admin: <?= e($state['admin']['email'] ?? '') ?></li>
  <li>Site: <?= e($state['app']['url'] ?? '') ?> (<?= e($state['app']['company'] ?? '') ?>)</li>
  <li>WHM: <?= !empty($state['whm']) ? e($state['whm']['host']) . ' (connected)' : 'skipped' ?></li>
</ul>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="?step=finish"><?= $csrf->field() ?><button class="btn">Install now</button></form>
