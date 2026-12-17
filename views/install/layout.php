<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var string $content */
/** @var string $base */
$labels = ['requirements' => 'Requirements', 'database' => 'Database', 'admin' => 'Admin', 'app' => 'Your site', 'whm' => 'WHM', 'cron' => 'Cron', 'finish' => 'Install'];
$steps = $steps ?? [];
$step = $step ?? '';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Install ResellerBill</title>
<link rel="icon" href="<?= e($base) ?>/assets/brand/favicon.webp" type="image/webp">
<link rel="stylesheet" href="<?= e($base) ?>/assets/app.css">
<script src="<?= e($base) ?>/assets/theme.js"></script>
</head>
<body>
<main class="wrap">
  <header class="install-head"><?php $this->include('partials/logo') ?><?php $this->include('partials/theme_toggle') ?></header>
  <p class="install-sub">Set up your billing system in a few minutes.</p>
  <?php if ($steps): ?>
  <ol class="steps" aria-label="Progress">
    <?php foreach ($steps as $i => $s): ?>
      <li<?= $s === $step ? ' aria-current="step" class="current"' : '' ?>><?= e($labels[$s]) ?></li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
  <section class="card"><?= $content ?></section>
</main>
<script src="<?= e($base) ?>/assets/testconn.js" defer></script>
</body>
</html>
