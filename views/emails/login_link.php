<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<div style="font-family:Arial,sans-serif;color:#0F172A;max-width:520px">
<p>Hi <?= e($name) ?>,</p>
<p>Use this button to log in to your <?= e($company) ?> account. The link works once and expires in 15 minutes.</p>
<p><a href="<?= e($link) ?>" style="display:inline-block;background:#3344DD;color:#fff;padding:12px 22px;border-radius:10px;text-decoration:none;font-weight:bold">Log in</a></p>
<p style="color:#5B6478;font-size:13px">If the button does not work, copy this address into your browser:<br><?= e($link) ?></p>
<p style="color:#5B6478;font-size:13px">Did not ask for this? You can ignore this email. Nobody can log in without it.</p>
</div>
