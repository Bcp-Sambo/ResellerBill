<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
<?php if (!empty($logoFile)): ?><span class="brand"><img class="brand-logo" src="<?= e($base) ?>/uploads/<?= e($logoFile) ?>" alt="<?= e($company ?? 'Logo') ?>"></span><?php else: ?>
<span class="brand"><svg width="30" height="30" viewBox="0 0 44 44" role="img" aria-label="ResellerBill logo"><circle class="logo-a" cx="17" cy="24" r="14" stroke="#3344DD" stroke-width="2.5"/><circle class="logo-b" cx="31" cy="15" r="9" stroke-width="2.5"/></svg><span>ResellerBill</span></span>
<?php endif; ?>
