<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var array $kinds */
?>
<div class="page-head"><div><h1>Email previews</h1><p>Every email your customers can receive, with sample data. Nothing is sent from here.</p></div>
  <a class="btn2" href="<?= e($base) ?>/admin/settings">Back to Settings</a></div>
<?php foreach ($kinds as $key => [$label, $when]): ?>
<section class="card section" aria-label="<?= e($label) ?>">
  <h2><?= e($label) ?></h2><p class="sub"><?= e($when) ?> <a class="lnk" href="<?= e($base) ?>/admin/emails/<?= e($key) ?>" target="_blank" rel="noopener">Open full size</a></p>
  <iframe title="<?= e($label) ?> preview" src="<?= e($base) ?>/admin/emails/<?= e($key) ?>" style="width:100%;height:560px;border:1px solid var(--line);border-radius:12px;background:#fff" loading="lazy"></iframe>
</section>
<?php endforeach; ?>
