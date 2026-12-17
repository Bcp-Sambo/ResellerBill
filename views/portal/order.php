<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $packages  @var array $methods  @var array $old  @var string $error  @var bool $loggedIn  @var array $recent */
$cycle = $old['cycle'] ?? 'monthly';
$chosen = (string) ($old['package_id'] ?? ($packages[0]['id'] ?? ''));
$method = $old['method'] ?? array_key_first($methods);
$radio = 'accent-color:var(--primary);width:18px;height:18px';
?>
<div><h1 style="font-size:40px;font-weight:600;letter-spacing:-.01em">Order a new service</h1>
<p style="margin-top:8px;font-size:17px;color:var(--text2);max-width:620px">Pick a package, enter your domain and pay. Your hosting is set up automatically as soon as payment is confirmed.</p></div>

<?php if (!$packages || !$methods): ?>
  <section class="card section"><h2>Ordering is not open yet</h2>
    <p class="sub"><?= !$packages ? 'No packages are available to order right now.' : 'No payment method is set up yet.' ?> Please check back soon or contact us.</p></section>
<?php else: ?>
<form method="post" action="<?= e($base) ?>/order" data-order-form data-vat="<?= e(($vatMode ?? 'included') === 'added' && (float) ($vatRate ?? 0) > 0 ? (string) (float) $vatRate : '0') ?>" style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
  <?= $csrf->field() ?>
  <div style="flex:2 1 560px;min-width:0;display:flex;flex-direction:column;gap:20px">
    <?php if ($error): ?><p class="alert bad" role="alert" style="margin:0"><?= e($error) ?></p><?php endif; ?>

    <fieldset class="card" style="border:1px solid var(--line);margin:0;padding:18px 22px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px">
      <legend style="position:absolute;left:-9999px">Billing cycle</legend>
      <span style="font-weight:500;font-size:16px">Billing cycle</span>
      <div style="display:flex;gap:18px;font-size:15px">
        <label style="display:flex;align-items:center;gap:8px"><input type="radio" name="cycle" value="monthly" data-cycle<?= $cycle === 'monthly' ? ' checked' : '' ?> style="<?= $radio ?>">Monthly</label>
        <label style="display:flex;align-items:center;gap:8px"><input type="radio" name="cycle" value="yearly" data-cycle<?= $cycle === 'yearly' ? ' checked' : '' ?> style="<?= $radio ?>">Yearly</label>
      </div>
    </fieldset>

    <fieldset style="border:0;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px">
      <legend style="position:absolute;left:-9999px">Package</legend>
      <?php foreach ($packages as $p): $on = $chosen === (string) $p['id'];
        $m = (int) $p['price_monthly_kobo']; $y = (int) $p['price_yearly_kobo']; ?>
        <label class="card pkg" data-name="<?= e($p['name']) ?>" data-m="<?= $m ?>" data-y="<?= $y ?>" data-mt="<?= e($m > 0 ? Money::format($m) : '') ?>" data-yt="<?= e($y > 0 ? Money::format($y) : '') ?>"
          style="padding:20px;display:flex;flex-direction:column;gap:12px;cursor:pointer;border:2px solid <?= $on ? 'var(--primary)' : 'var(--line)' ?>">
          <span style="display:flex;justify-content:space-between;align-items:center;gap:8px">
            <span style="font-size:20px;font-weight:600;min-width:0;overflow-wrap:anywhere"><?= e($p['name']) ?></span>
            <input type="radio" name="package_id" value="<?= (int) $p['id'] ?>"<?= $on ? ' checked' : '' ?> required style="<?= $radio ?>;flex:none">
          </span>
          <span style="font-size:30px;font-weight:600"><span data-price></span><span data-unit style="font-size:14px;font-weight:400;color:var(--muted)"></span></span>
          <span style="font-size:14px;color:var(--text2);line-height:1.7">
            <?= implode('<br>', array_map('e', \ResellerBill\Services\PackageDetails::lines($p))) ?>
          </span>
        </label>
      <?php endforeach; ?>
    </fieldset>

    <div class="card" style="padding:24px;display:flex;flex-direction:column;gap:16px">
      <h2 style="font-size:20px;font-weight:600">Your details</h2>
      <?php if (!$loggedIn): ?>
        <div class="grid2">
          <div class="fld" style="margin:0"><label for="on">Your name</label><input id="on" name="name" class="field" autocomplete="name" value="<?= e($old['name'] ?? '') ?>" required></div>
          <div class="fld" style="margin:0"><label for="oe">Email address</label><input id="oe" name="email" type="email" class="field" autocomplete="email" value="<?= e($old['email'] ?? '') ?>" required></div>
        </div>
        <p class="muted" style="margin:0">We email your receipt and login details here. Already a customer? <a class="lnk" href="<?= e($base) ?>/login">Log in first</a>.</p>
      <?php endif; ?>
      <div class="grid2">
        <div class="fld" style="margin:0"><label for="op">Phone number</label><input id="op" name="phone" type="tel" class="field" autocomplete="tel" placeholder="+234 801 234 5678" value="<?= e($old['phone'] ?? '') ?>" required></div>
        <div class="fld" style="margin:0"><label for="oa">Street address</label><input id="oa" name="address" class="field" autocomplete="street-address" maxlength="255" value="<?= e($old['address'] ?? '') ?>" required></div>
        <div class="fld" style="margin:0"><label for="oc">City</label><input id="oc" name="city" class="field" autocomplete="address-level2" maxlength="100" value="<?= e($old['city'] ?? '') ?>" required></div>
        <div class="fld" style="margin:0"><label for="os">State / region</label><input id="os" name="state" class="field" autocomplete="address-level1" maxlength="100" value="<?= e($old['state'] ?? '') ?>" required></div>
        <div class="fld" style="margin:0"><label for="oy">Country</label><input id="oy" name="country" class="field" autocomplete="country-name" maxlength="100" value="<?= e($old['country'] ?? 'Nigeria') ?>" required></div>
      </div>
    </div>

    <?php if (!empty($addons)): ?>
    <fieldset class="card" style="border:1px solid var(--line);margin:0;padding:20px 22px;display:flex;flex-direction:column;gap:12px">
      <legend style="position:absolute;left:-9999px">Extras</legend>
      <h2 style="font-size:20px;font-weight:600">Add extras <span class="muted" style="font-size:14px;font-weight:400">(optional)</span></h2>
      <?php foreach ($addons as $x): $once = $x['billing'] === 'one_time'; ?>
        <label class="addon" data-once="<?= $once ? (int) $x['price_once_kobo'] : 0 ?>" data-m="<?= (int) $x['price_monthly_kobo'] ?>" data-y="<?= (int) $x['price_yearly_kobo'] ?>" data-name="<?= e($x['name']) ?>"
          data-once-t="<?= e($x['price_once_kobo'] ? Money::format((int) $x['price_once_kobo']) : '') ?>" data-mt="<?= e($x['price_monthly_kobo'] ? Money::format((int) $x['price_monthly_kobo']) : '') ?>" data-yt="<?= e($x['price_yearly_kobo'] ? Money::format((int) $x['price_yearly_kobo']) : '') ?>"
          style="display:flex;align-items:flex-start;gap:12px;cursor:pointer">
          <input type="checkbox" name="addons[]" value="<?= (int) $x['id'] ?>"<?= in_array((string) $x['id'], $chosenAddons, true) ? ' checked' : '' ?> style="<?= $radio ?>;margin-top:3px;flex:none">
          <span style="flex:1;min-width:0"><span style="font-weight:500"><?= e($x['name']) ?></span><?php if ($x['description'] !== ''): ?><span class="muted" style="display:block;font-size:14px"><?= e($x['description']) ?></span><?php endif; ?></span>
          <span style="text-align:right;white-space:nowrap"><b style="font-weight:600" data-addon-price></b><span class="muted" style="display:block;font-size:12px" data-addon-unit></span></span>
        </label>
      <?php endforeach; ?>
    </fieldset>
    <?php endif; ?>

    <div class="card" style="padding:24px;display:flex;flex-direction:column;gap:16px">
      <h2 style="font-size:20px;font-weight:600">Domain for this service</h2>
      <div class="fld" style="margin:0"><label for="dm">Domain name</label><input id="dm" name="domain" class="field" placeholder="yourbusiness.com" value="<?= e($old['domain'] ?? '') ?>" autocapitalize="none" required>
        <span class="hint">You must already own this domain. Point its nameservers to us once your hosting is ready.</span></div>
      <div class="fld" style="margin:0"><label for="nt">Notes (optional)</label><input id="nt" name="notes" class="field" maxlength="500" placeholder="Anything we should know, e.g. migrate my WordPress site" value="<?= e($old['notes'] ?? '') ?>"></div>
    </div>
  </div>

  <aside class="card" aria-label="Order summary" style="flex:1 1 300px;min-width:0;padding:24px;display:flex;flex-direction:column;gap:16px">
    <h2 style="font-size:20px;font-weight:600">Summary</h2>
    <div style="display:flex;justify-content:space-between;font-size:15px"><span style="color:var(--muted)">Package</span><b style="font-weight:500" data-sum-name>-</b></div>
    <div style="display:flex;justify-content:space-between;font-size:15px"><span style="color:var(--muted)">Billing</span><b style="font-weight:500" data-sum-cycle>-</b></div>
    <div data-sum-extras hidden style="display:flex;flex-direction:column;gap:6px;font-size:15px"></div>
    <div data-sum-vat hidden style="display:flex;justify-content:space-between;font-size:15px"><span style="color:var(--muted)" data-vat-label>VAT</span><b style="font-weight:500" data-vat-amount></b></div>
    <div style="height:1px;background:var(--line2)"></div>
    <div style="display:flex;justify-content:space-between;align-items:baseline"><span style="color:var(--muted)">Total</span><span style="font-size:30px;font-weight:600" data-sum-total>-</span></div>
    <?php if (!empty($vatRate) && (float) $vatRate > 0 && ($vatMode ?? 'included') === 'added'): ?><p class="muted" style="margin:0;font-size:13px">VAT (<?= e(rtrim(rtrim($vatRate, '0'), '.')) ?>%) is added to the total.</p><?php elseif (!empty($vatRate) && (float) $vatRate > 0): ?><p class="muted" style="margin:0;font-size:13px">Prices include VAT (<?= e(rtrim(rtrim($vatRate, '0'), '.')) ?>%).</p><?php endif; ?>
    <?php if (!empty($hasTerms)): ?><label style="display:flex;gap:10px;align-items:flex-start;font-size:14px;line-height:1.4"><input type="checkbox" name="accept_terms" value="1" required<?= ($old['accept_terms'] ?? '') === '1' ? ' checked' : '' ?> style="width:18px;height:18px;margin-top:2px;accent-color:var(--primary)"><span>I have read and accept the <a class="lnk" href="<?= e($base) ?>/terms" target="_blank" rel="noopener">terms and conditions</a>.</span></label><?php endif; ?>
    <fieldset style="border:0;padding:0;margin:0;display:flex;flex-direction:column;gap:10px;font-size:15px">
      <legend style="font-size:14px;color:var(--muted);margin-bottom:8px">Pay with</legend>
      <?php foreach ($methods as $key => $label): ?>
        <label style="display:flex;align-items:center;gap:8px"><input type="radio" name="method" value="<?= e($key) ?>"<?= $method === $key ? ' checked' : '' ?> style="<?= $radio ?>"><?= e($label) ?></label>
      <?php endforeach; ?>
    </fieldset>
    <button class="btn" style="width:100%" data-pay-btn>Pay and activate</button>
    <p style="font-size:13px;line-height:1.5;color:var(--muted)">Secure payment. Hosting activates within about a minute of payment. Bank transfers are activated once we confirm them.</p>
  </aside>
</form>
<script src="<?= e($base) ?>/assets/order.js" defer></script>
<?php endif; ?>

<?php if ($recent): ?>
<section class="card section" aria-label="Your recent orders"><h2>Your recent orders</h2>
  <div style="overflow-x:auto"><table><thead><tr><th>Domain</th><th>Package</th><th>Ordered</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($recent as $o): ?>
    <tr><td style="font-weight:500"><a class="lnk" href="<?= e($base) ?>/order/status/<?= (int) $o['id'] ?>"><?= e($o['domain']) ?></a></td><td><?= e($o['package_name']) ?> · <?= e($o['cycle']) ?></td><td><?= e(Format::date($o['created_at'])) ?></td>
      <td><?= match ($o['status']) { 'complete' => '<span class="chip ok">Ready</span>', 'pending_payment' => '<span class="chip warn">Awaiting payment</span>', default => '<span class="chip info">Setting up</span>' } ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>
