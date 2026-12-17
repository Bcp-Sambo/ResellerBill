<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<?php if (!empty($message)): ?>
  <p class="alert bad" role="alert"><?= e($message) ?></p>
<?php else: ?>
  <h2>Already installed</h2>
  <p>ResellerBill is already installed on this server, so the installer is locked.</p>
  <p class="muted">To reinstall from scratch, delete <code>config.php</code> and <code>storage/installed.lock</code> using cPanel File Manager. This does not touch your database.</p>
<?php endif; ?>
