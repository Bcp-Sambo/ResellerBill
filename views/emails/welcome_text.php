<?php // SPDX-License-Identifier: AGPL-3.0-or-later ?>
Hi <?= $o['name'] ?>,

Good news: your hosting for <?= $o['domain'] ?> is ready.

cPanel username: <?= $o['cpanel_user'] ?>

You do not need a password to get in. Log in to your dashboard with your email address, then press "Open cPanel". We email you a one-time login link each time.

Your dashboard: <?= $link ?>

Thank you for choosing <?= $company ?>.
