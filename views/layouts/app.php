<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var string $content  @var string $area 'admin'|'portal'  @var array $nav  @var string $active */
$logoutAction = $area === 'admin' ? 'admin/logout' : 'logout';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?> · <?= e($company ?? 'ResellerBill') ?></title>
<link rel="preload" href="<?= e($base) ?>/assets/fonts/outfit-latin.woff2" as="font" type="font/woff2" crossorigin>
<?php if (!empty($faviconFile)): ?><link rel="icon" href="<?= e($base) ?>/uploads/<?= e($faviconFile) ?>"><?php else: ?><link rel="icon" href="<?= e($base) ?>/assets/brand/favicon.webp" type="image/webp"><?php endif; ?>
<link rel="stylesheet" href="<?= e($base) ?>/assets/app.css">
<script src="<?= e($base) ?>/assets/theme.js"></script>
<script src="<?= e($base) ?>/assets/nav-scroll.js" defer></script>
<script src="<?= e($base) ?>/assets/menu.js" defer></script>
<?php foreach ($scripts ?? [] as $js): ?><script src="<?= e($base) ?>/assets/<?= e($js) ?>" defer></script><?php endforeach; ?>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="shell">
<?php $this->include('partials/hills') ?>
<header class="topbar" id="topbar">
  <div class="topbar-l">
    <?php $this->include('partials/logo') ?>
    <nav class="nav" id="main-nav" aria-label="Main">
      <?php foreach ($nav as [$label, $path, $key]): ?>
        <a href="<?= e($base . $path) ?>"<?= $key === $active ? ' class="on" aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
  <div class="topbar-r">
    <?php if ($area === 'admin'): ?><span class="chip info admin-chip">Admin</span><?php endif; ?>
    <?php $this->include("partials/theme_toggle") ?>
    <?php if (!empty($guest)): ?><a class="btn2" href="<?= e($base) ?>/login">Log in</a><?php else: ?>
    <form method="post" action="<?= e($base . '/' . $logoutAction) ?>">
      <?= $csrf->field() ?>
      <button class="avatar" aria-label="Sign out <?= e($userName) ?>" title="Sign out">
        <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/></svg>
      </button>
    </form>
    <?php endif; ?>
    <button type="button" class="menu-btn" id="menu-btn" aria-label="Menu" aria-expanded="false" aria-controls="main-nav">
      <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path class="m-open" d="M4 7h16M4 12h16M4 17h16"/><path class="m-close" d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
  </div>
</header>
<main class="page" id="main" tabindex="-1">
  <?php if (!empty($updateBanner)): ?>
    <p class="alert info" role="status">Version <?= e($updateBanner) ?> is available. <a class="lnk" href="<?= e($base) ?>/admin/updates">Review and update</a></p>
  <?php endif; ?>
  <?php if (!empty($flash)): ?>
    <p class="alert <?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></p>
  <?php endif; ?>
  <?= $content ?>
</main>
</div>
</body>
</html>
