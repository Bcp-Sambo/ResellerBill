<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Money;

/** @var array $order  @var array $progress  @var array $methods  @var string $bank  @var array|null $invoice */
$waiting = $order['status'] === 'pending_payment';
$done = $progress['done'];
?>
<div class="page-head"><div><h1><?= e($progress['headline']) ?></h1><p><?= e($order['package_name']) ?> hosting for <b><?= e($order['domain']) ?></b></p></div></div>

<section class="card section" aria-label="Progress" data-status-url="<?= e($base) ?>/order/status/<?= (int) $order['id'] ?>/json" data-status="<?= e($order['status']) ?>">
  <ol style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:16px" data-steps>
    <?php foreach ($progress['steps'] as $s): ?>
      <li style="display:flex;align-items:center;gap:14px;font-size:17px" data-state="<?= e($s['state']) ?>">
        <span class="ic <?= $s['state'] === 'done' ? 'ok' : ($s['state'] === 'current' ? 'soft' : '') ?>" style="width:36px;height:36px;border-radius:50%;<?= $s['state'] === 'todo' ? 'background:var(--line);color:var(--muted)' : '' ?>" aria-hidden="true"><?= $s['state'] === 'done' ? '✓' : ($s['state'] === 'current' ? '…' : '·') ?></span>
        <span style="<?= $s['state'] === 'todo' ? 'color:var(--muted)' : 'font-weight:500' ?>"><?= e($s['label']) ?></span>
      </li>
    <?php endforeach; ?>
  </ol>
  <?php if ($order['status'] === 'failed'): ?>
    <p class="alert warn" style="margin-top:20px">Your payment is confirmed and we are finishing the setup by hand. This usually takes a few minutes. If it takes longer, contact <?= e($company) ?> and quote your order number <b>#<?= (int) $order['id'] ?></b>.</p>
  <?php elseif ($done): ?>
    <p class="alert ok" style="margin-top:20px">We emailed your login details to <b><?= e($order['client_email']) ?></b>. Use that email to log in to your dashboard, then press Open cPanel.</p>
    <div class="row"><a class="btn" href="<?= e($base) ?>/login">Log in to my dashboard</a></div>
  <?php elseif (!$waiting): ?>
    <p class="muted" style="margin-top:20px">This page updates by itself. You can leave it open.</p>
  <?php endif; ?>
</section>

<?php if ($waiting && $invoice): ?>
<section class="card section" aria-label="Pay">
  <h2>Pay <?= e(Money::format((int) $invoice['total_kobo'])) ?></h2>
  <?php if (isset($methods['paystack'])): ?>
    <form method="post" action="<?= e($base) ?>/order/status/<?= (int) $order['id'] ?>/pay" class="row" style="margin-top:8px"><?= $csrf->field() ?><button class="btn">Pay now with card, bank or USSD</button></form>
  <?php endif; ?>
  <?php if ($bank !== '' && isset($methods['transfer'])): ?>
    <h3 style="font-size:16px;margin-top:20px">Or pay by bank transfer</h3>
    <p class="sub">Use <b><?= e($invoice['number']) ?></b> as the payment reference. We activate your hosting once we confirm the transfer.</p>
    <p style="white-space:pre-line"><?= e($bank) ?></p>
  <?php endif; ?>
</section>
<?php endif; ?>
