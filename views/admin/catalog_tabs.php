<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var string $tab  'packages' or 'addons' */
?>
<div role="group" aria-label="Catalog" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:4px">
  <a href="<?= e($base) ?>/admin/packages" class="<?= $tab === 'packages' ? 'btn' : 'btn2' ?>" style="height:44px"<?= $tab === 'packages' ? ' aria-current="page"' : '' ?>>Hosting packages</a>
  <a href="<?= e($base) ?>/admin/addons" class="<?= $tab === 'addons' ? 'btn' : 'btn2' ?>" style="height:44px"<?= $tab === 'addons' ? ' aria-current="page"' : '' ?>>Add-on services</a>
</div>
