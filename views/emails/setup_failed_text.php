<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
Setting up hosting for <?= $o['domain'] ?> (customer <?= $o['email'] ?>) failed on attempt <?= (int) $o['provision_attempts'] ?>.

Reason: <?= $o['last_error'] ?>


The customer has paid. It retries by itself. If it keeps failing, open the dashboard and press Retry setup: <?= $link ?>
