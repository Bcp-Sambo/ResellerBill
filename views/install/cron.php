<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<?php
$url = ($state['app']['url'] ?? '') . '/cron.php?key=' . $state['cron_secret'];
$curl = '*/5 * * * * curl -fsS "' . $url . '" >/dev/null';
$cli = '*/5 * * * * php ' . $root . '/public/cron.php >/dev/null 2>&1';
?>
<h2>Scheduled tasks (cron)</h2>
<p>ResellerBill needs one cron job that runs every 5 minutes. It sends invoices and reminders and suspends overdue accounts. After installing, add it in cPanel &gt; Cron Jobs. Either line works; the first is the simplest.</p>
<pre><?= e($curl) ?></pre>
<pre><?= e($cli) ?></pre>
<p class="muted">The same lines will be shown in Settings later.</p>
<form method="post" action="?step=cron"><?= $csrf->field() ?><button class="btn">Continue</button></form>
