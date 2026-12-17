<?php // SPDX-License-Identifier: AGPL-3.0-or-later /** @var string $content */ ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'ResellerBill') ?></title>
<link rel="preload" href="<?= e($base) ?>/assets/fonts/outfit-latin.woff2" as="font" type="font/woff2" crossorigin>
<?php if (!empty($faviconFile)): ?><link rel="icon" href="<?= e($base) ?>/uploads/<?= e($faviconFile) ?>"><?php else: ?><link rel="icon" href="<?= e($base) ?>/assets/brand/favicon.webp" type="image/webp"><?php endif; ?>
<link rel="stylesheet" href="<?= e($base) ?>/assets/app.css">
<script src="<?= e($base) ?>/assets/theme.js"></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<main id="main" tabindex="-1">
<?= $content ?>
</main>
</body>
</html>
