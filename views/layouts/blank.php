<?php // SPDX-License-Identifier: AGPL-3.0-or-later /** @var string $content */ ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'ResellerBill') ?></title>
<link rel="preload" href="<?= e($base) ?>/assets/fonts/outfit-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e($base) ?>/assets/app.css">
</head>
<body>
<?= $content ?>
</body>
</html>
