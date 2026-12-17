<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<div style="font-family:Arial,sans-serif;color:#0F172A;max-width:560px">
<p><b>Setup failed for <?= e($o['domain']) ?></b></p>
<p>The customer (<?= e($o['email']) ?>) has paid, but creating their hosting account on WHM failed on attempt <?= (int) $o['provision_attempts'] ?>.</p>
<table style="width:100%;margin:14px 0;background:#FEF2F2;border-radius:10px;padding:12px" cellpadding="4"><tr><td style="color:#5B6478;vertical-align:top">Reason</td><td><?= e($o['last_error']) ?></td></tr></table>
<p>It retries by itself. If it keeps failing, open the dashboard and press <b>Retry setup</b>.</p>
<p><a href="<?= e($link) ?>" style="display:inline-block;background:#3344DD;color:#fff;padding:12px 22px;border-radius:10px;text-decoration:none;font-weight:bold">Open the dashboard</a></p>
</div>
