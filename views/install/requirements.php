<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<h2>Server requirements</h2>
<ul class="checks">
<?php foreach ($rows as $r): ?>
  <li class="<?= $r['ok'] ? 'pass' : 'fail' ?>">
    <strong><?= $r['ok'] ? 'OK' : 'Missing' ?></strong> <?= e($r['label']) ?>
    <?php if (!$r['ok']): ?><div class="muted"><?= e($r['hint']) ?></div><?php endif; ?>
  </li>
<?php endforeach; ?>
</ul>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="?step=requirements">
  <?= $csrf->field() ?>
  <button class="btn" <?= $ok ? '' : 'disabled' ?>>Continue</button>
  <?php if (!$ok): ?><a class="btn secondary" href="?step=requirements">Check again</a><?php endif; ?>
</form>
