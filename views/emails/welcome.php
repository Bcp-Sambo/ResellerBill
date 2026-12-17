<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<div style="font-family:Arial,sans-serif;color:#0F172A;max-width:560px">
<p>Hi <?= e($o['name']) ?>,</p>
<p>Good news: your hosting for <b><?= e($o['domain']) ?></b> is ready.</p>
<p>cPanel username: <b><?= e($o['cpanel_user']) ?></b></p>
<p>You do not need a password to get in. Log in to your dashboard with your email address, then press <b>Open cPanel</b>. We email you a one-time login link each time.</p>
<p><a href="<?= e($link) ?>" style="display:inline-block;background:#3344DD;color:#fff;padding:12px 22px;border-radius:10px;text-decoration:none;font-weight:bold">Go to my dashboard</a></p>
<p style="color:#5B6478;font-size:13px">Thank you for choosing <?= e($company) ?>.</p>
</div>
