<?php // SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Money; ?>
Hi <?= $s['name'] ?>,

Your hosting for <?= $s['domain'] ?> has been suspended because <?= $inv ? 'invoice ' . $inv['number'] . ' (' . Money::format((int) $inv['total_kobo']) . ')' : 'an invoice' ?> was not paid.

Your website and email will stay offline until the invoice is paid. Your files are safe. As soon as payment is confirmed, your hosting switches back on automatically.

Pay now: <?= $link ?>

If you have already paid, please reply to this email.
<?= $company ?>
