<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var string $current  @var ?array $available  @var ?array $latest  @var string $checkedAt  @var array $checks  @var bool $ready */
?>
<div class="page-head"><div><h1>Updates</h1><p>Keep ResellerBill up to date without uploading files.</p></div>
  <div class="row" style="margin:0"><a class="btn2" href="<?= e($base) ?>/admin/settings">Back to settings</a></div></div>

<section class="card section" aria-labelledby="h_ver">
  <h2 id="h_ver">Your version</h2>
  <p style="margin:6px 0 0">You are running <strong><?= e($current) ?></strong>.
    <?php if ($available): ?><span class="chip warn">Version <?= e($available['version']) ?> is available</span>
    <?php elseif ($latest): ?><span class="chip ok">Up to date</span><?php endif; ?></p>
  <p class="hint" style="margin:6px 0 12px"><?= $checkedAt !== '' ? 'Last checked ' . e(\ResellerBill\Core\Format::duration(max(0, time() - (int) strtotime($checkedAt . ' UTC')))) . ' ago. It also checks by itself twice a day.' : 'Not checked yet.' ?></p>
  <form method="post" action="<?= e($base) ?>/admin/updates/check"><?= $csrf->field() ?><button class="btn2">Check for updates</button></form>
</section>

<?php if ($available): ?>
<section class="card section" aria-labelledby="h_new" style="margin-top:20px">
  <h2 id="h_new">Version <?= e($available['version']) ?></h2>
  <?php if (trim($available['notes']) !== ''): ?>
    <p class="hint" style="margin:8px 0 4px">What is new</p>
    <pre style="white-space:pre-wrap;word-break:break-word;margin:0 0 14px;padding:12px 14px;border-radius:12px;background:var(--soft);font:inherit;font-size:14px;max-height:280px;overflow:auto"><?= e($available['notes']) ?></pre>
  <?php endif; ?>

  <?php if ($available['zip_url'] === ''): ?>
    <p class="alert warn" role="status">This release has no signed update file, so it cannot be installed from here. <a class="lnk" href="<?= e($available['page_url']) ?>" rel="noopener noreferrer" target="_blank">Download it from GitHub</a> and upload it the usual way.</p>
  <?php else: ?>
    <h3 style="margin:8px 0 6px;font-size:16px">Before you update</h3>
    <ul style="margin:0 0 12px;padding-left:20px;display:flex;flex-direction:column;gap:6px">
      <?php foreach ($checks as $c): ?>
        <li><?= $c['ok'] ? '<span class="chip ok">OK</span>' : '<span class="chip bad">Fix</span>' ?> <?= e($c['label']) ?><?= !$c['ok'] ? ' <span class="hint">' . e($c['hint']) . '</span>' : '' ?></li>
      <?php endforeach; ?>
    </ul>
    <p class="hint" style="margin:0 0 12px">The update replaces the program files only. Your data, settings, uploads and <code>config.php</code> are not touched. The download is checked against the publisher's signature, a copy of the current files is kept first, and if anything goes wrong your old version is put back. For extra safety, take a database backup in cPanel before big updates.</p>
    <form method="post" action="<?= e($base) ?>/admin/updates/apply" style="max-width:420px">
      <?= $csrf->field() ?>
      <div class="fld"><label for="f_pw">Your admin password</label>
        <input class="field" id="f_pw" name="password" type="password" autocomplete="current-password" required>
        <span class="hint">Asked again because this changes the program that runs your business.</span></div>
      <button class="btn"<?= $ready ? '' : ' disabled aria-disabled="true"' ?>>Update to <?= e($available['version']) ?></button>
      <?php if (!$ready): ?><span class="hint" style="margin-left:8px">Fix the items marked above first.</span><?php endif; ?>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>
