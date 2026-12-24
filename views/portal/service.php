<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;
use ResellerBill\Services\CpanelPassword;

/** @var array $s  @var ?array $domain  @var ?int $price  @var string $ns1  @var string $ns2  @var string $ip  @var bool $fresh  @var bool $codeSent  @var string $error */
$active = $s['status'] === 'active';
$suspended = $s['status'] === 'suspended';
$copyRow = function (string $label, string $value): void { ?>
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;border-top:1px solid var(--line2);padding:12px 0">
    <div style="min-width:0"><div class="muted" style="font-size:13px"><?= e($label) ?></div><div style="font-size:17px;font-weight:500;word-break:break-all"><?= e($value) ?></div></div>
    <button type="button" class="btn2" data-copy="<?= e($value) ?>" hidden>Copy</button>
  </div>
<?php };
$path = $base . '/portal/services/' . (int) $s['id'];
?>
<a class="lnk" href="<?= e($base) ?>/portal">&larr; Your hosting</a>
<div class="page-head"><div><h1><?= e($s['domain']) ?> <span class="chip <?= $active ? 'ok' : ($suspended ? 'bad' : 'info') ?>" style="vertical-align:middle"><?= $active ? 'Active' : ($suspended ? 'Suspended' : 'Setting up') ?></span></h1>
  <p><?= e($s['package_name']) ?> hosting<?= (int) $s['price_kobo'] > 0 ? ' · ' . e(Money::format((int) $s['price_kobo'])) . ' / ' . ($s['cycle'] === 'yearly' ? 'year' : 'month') : '' ?><?= $s['next_due_date'] ? ' · renews ' . e(Format::date($s['next_due_date'])) : '' ?></p></div>
  <?php if ($active): ?><form method="post" action="<?= e($path) ?>/cpanel"><?= $csrf->field() ?><button class="btn">Open cPanel</button></form><?php endif; ?></div>

<div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
  <div style="flex:1 1 380px;min-width:0;display:flex;flex-direction:column;gap:20px">
    <?php if (($active || $suspended) && ($ns1 !== '' || $ip !== '')): ?>
    <section class="card section" aria-labelledby="h_ns">
      <h2 id="h_ns">Nameservers</h2>
      <p class="sub">Set these where you registered your domain, so it points to your hosting. It can take up to 24 hours.</p>
      <?php if ($ns1 !== '') { $copyRow('Nameserver 1', $ns1); } if ($ns2 !== '') { $copyRow('Nameserver 2', $ns2); } if ($ip !== '') { $copyRow('Server IP address', $ip); } ?>
    </section>
    <?php endif; ?>
    <?php if ($domain !== null): ?>
    <section class="card section" aria-labelledby="h_dom">
      <h2 id="h_dom">Domain</h2>
      <table><tbody>
        <tr><td class="muted">Name</td><td style="text-align:right"><?= e($domain['domain']) ?></td></tr>
        <tr><td class="muted">Managed by</td><td style="text-align:right"><?= $domain['managed_by'] === 'client' ? 'You' : 'Us, we renew it for you' ?></td></tr>
        <tr><td class="muted">Expires</td><td style="text-align:right"><?= $domain['expires_at'] ? e(Format::date($domain['expires_at'])) : 'Not known yet' ?></td></tr>
        <?php if ($domain['managed_by'] === 'reseller' && $price !== null): ?><tr><td class="muted">Renewal</td><td style="text-align:right"><?= e(Money::format($price)) ?> / year</td></tr><?php endif; ?>
      </tbody></table>
      <p class="muted" style="margin-top:8px">To change who manages this domain, contact support.</p>
    </section>
    <?php endif; ?>
  </div>

  <section class="card section" aria-labelledby="h_cp" style="flex:1 1 380px;min-width:0">
    <h2 id="h_cp">cPanel login</h2>
    <p class="sub">Open cPanel with one click using the button above. You only need a password to log in yourself, or to connect FTP or email apps.</p>
    <?php $copyRow('Username', (string) $s['cpanel_user']); ?>
    <h3 style="margin-top:8px">Set or change your cPanel password</h3>
    <?php if ($error !== ''): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if (!$active): ?>
      <p class="muted"><?= $suspended ? 'You cannot change the password while the service is suspended.' : 'You can set a password once setup finishes.' ?></p>
    <?php elseif (!$fresh): ?>
      <p class="muted">For your safety, confirm it is you. We email a 6-digit code to your account address.</p>
      <div class="row"><form method="post" action="<?= e($path) ?>/code"><?= $csrf->field() ?><button class="btn2"><?= $codeSent ? 'Send a new code' : 'Email me a code' ?></button></form></div>
      <?php if ($codeSent): ?><form method="post" action="<?= e($path) ?>/verify" class="row"><?= $csrf->field() ?>
        <input class="field" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" aria-label="6-digit code" placeholder="6-digit code" style="width:180px" required><button class="btn">Confirm</button></form><?php endif; ?>
    <?php else: ?>
      <form method="post" action="<?= e($path) ?>/cpanel-password" autocomplete="off">
        <?= $csrf->field() ?>
        <div class="fld"><label for="np">New password</label>
          <div style="display:flex;gap:8px"><input class="field" id="np" name="new_password" type="password" autocomplete="new-password" minlength="<?= CpanelPassword::MIN_LENGTH ?>" maxlength="<?= CpanelPassword::MAX_LENGTH ?>" required data-strength><button type="button" class="btn2" id="pw-show" hidden style="height:48px">Show</button></div>
          <span class="hint" id="pw-meter" role="status" aria-live="polite">At least <?= CpanelPassword::MIN_LENGTH ?> characters, with a mix of letters, numbers and symbols.</span></div>
        <div class="fld"><label for="cp">Confirm new password</label><input class="field" id="cp" name="confirm_password" type="password" autocomplete="new-password" maxlength="<?= CpanelPassword::MAX_LENGTH ?>" required></div>
        <div class="row"><button type="button" class="btn2" id="pw-make" hidden>Generate a strong password</button></div>
        <div class="row"><button class="btn">Save new password</button></div>
      </form>
      <p class="muted" style="margin-top:12px">The password goes straight to your hosting server and is never stored, so we cannot show it to you later. We email you when it changes. It does not log out cPanel sessions you opened with the button.</p>
    <?php endif; ?>
  </section>
</div>
