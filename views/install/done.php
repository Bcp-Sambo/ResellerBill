<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<h2>Installed</h2>
<p class="alert ok">ResellerBill is installed and the installer is now locked.</p>
<?php if ($exposed): ?>
  <p class="alert bad" role="alert"><strong>Security warning:</strong> these files can be downloaded from the web: <code><?= e(implode(', ', $exposed)) ?></code>.
  Fix this before going further: make sure the <code>.htaccess</code> file in the main folder was uploaded and that your server allows it.</p>
<?php endif; ?>
<?php if ($noWhm): ?><p class="alert warn">WHM is not connected yet. Add the details in Settings before taking orders.</p><?php endif; ?>
<p><a class="btn" href="<?= e($loginUrl) ?>">Go to admin login</a></p>
