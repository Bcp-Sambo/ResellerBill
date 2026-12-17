<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<div style="font-family:Arial,sans-serif;color:#0F172A;max-width:560px">
<p>Hi <?= e($s['name']) ?>,</p>
<p>Thank you for your payment. Your hosting for <b><?= e($s['domain']) ?></b> is active again.</p>
<p><a href="<?= e($link) ?>" style="display:inline-block;background:#3344DD;color:#fff;padding:12px 22px;border-radius:10px;text-decoration:none;font-weight:bold">Go to my dashboard</a></p>
<p style="color:#5B6478;font-size:13px"><?= e($company) ?></p>
</div>
