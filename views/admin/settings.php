<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var array $v current values  @var array $errors  @var array $saved which secrets are stored */
$input = function (string $key, string $label, string $type = 'text', string $hint = '', string $extra = '') use ($v, $errors): void { ?>
  <div class="fld"><label for="f_<?= e($key) ?>"><?= e($label) ?></label>
    <input class="field" id="f_<?= e($key) ?>" name="<?= e($key) ?>" type="<?= e($type) ?>" value="<?= e($v[$key] ?? '') ?>" <?= $extra ?>
      <?= isset($errors[$key]) ? 'aria-invalid="true" aria-describedby="e_' . e($key) . '"' : '' ?>>
    <?php if ($hint): ?><span class="hint"><?= e($hint) ?></span><?php endif; ?>
    <?php if (isset($errors[$key])): ?><span class="hint" id="e_<?= e($key) ?>" role="alert" style="color:var(--bad-fg)"><?= e($errors[$key]) ?></span><?php endif; ?>
  </div>
<?php };
$secret = function (string $key, string $label, string $hint = '') use ($saved): void { ?>
  <div class="fld"><label for="f_<?= e($key) ?>"><?= e($label) ?> <?= !empty($saved[$key]) ? '<span class="chip ok">Saved</span>' : '<span class="chip neutral">Not set</span>' ?></label>
    <input class="field" id="f_<?= e($key) ?>" name="<?= e($key) ?>" type="password" autocomplete="new-password" value="" placeholder="<?= !empty($saved[$key]) ? '••••••••••••  (leave blank to keep)' : '' ?>">
    <?php if ($hint): ?><span class="hint"><?= e($hint) ?></span><?php endif; ?>
  </div>
<?php };
?>
<div class="page-head"><div><h1>Settings</h1><p>Company, WHM, email and billing rules.</p></div></div>
<?php if ($errors): ?><p class="alert bad" role="alert">Some settings need attention. Nothing was saved.</p><?php endif; ?>

<form method="post" action="<?= e($base) ?>/admin/settings" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:20px">
  <?= $csrf->field() ?>

  <section class="card section" aria-labelledby="h_company">
    <h2 id="h_company">Company</h2>
    <div class="grid2">
      <?php $input('company_name', 'Company name') ?>
      <?php $input('support_email', 'Support email', 'email', 'Shown to customers and used as the default sender.') ?>
    </div>
    <div class="fld"><label for="f_company_address">Company address</label>
      <textarea class="field" id="f_company_address" name="company_address" rows="3"><?= e($v['company_address'] ?? '') ?></textarea>
      <span class="hint">Printed on invoices and at the bottom of emails.</span>
    </div>
    <div class="grid2">
      <?php $input('company_phone', 'Phone number', 'text', 'Shown on invoices and emails.') ?>
      <?php $input('company_website', 'Website', 'text', 'For example https://yourcompany.com') ?>
      <?php $input('company_tax_id', 'Tax ID / RC number', 'text', 'Printed on invoices. Leave empty if you have none.') ?>
      <?php $input('vat_rate', 'VAT rate (%)', 'text', 'Leave empty if you do not charge VAT. Enter prices with VAT already included; invoices then show how much of the total is VAT. Example: 7.5', 'inputmode="decimal"') ?>
    </div>
    <div class="fld"><label for="f_invoice_terms">Terms and conditions</label>
      <textarea class="field" id="f_invoice_terms" name="invoice_terms" rows="6"><?= e($v['invoice_terms'] ?? '') ?></textarea>
      <span class="hint">Printed at the bottom of every invoice and shown on a public page at /terms, linked from the order page.</span>
    </div>
    <div class="fld"><label for="f_logo">Logo</label>
      <?php if (!empty($logoFile)): ?><div style="margin:4px 0 8px"><img src="<?= e($base) ?>/uploads/<?= e($logoFile) ?>" alt="Current logo" style="max-height:56px;max-width:240px"> <label style="display:inline-flex;gap:6px;align-items:center;margin-left:12px;font-size:14px"><input type="checkbox" name="remove_logo" value="1"> Remove logo</label></div><?php endif; ?>
      <input class="field" id="f_logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp"<?= isset($errors['logo']) ? ' aria-invalid="true" aria-describedby="e_logo"' : '' ?>>
      <span class="hint">PNG, JPG or WebP, under 500 KB, ideally a wide image about 40 px tall. Used on every page, invoices and emails.</span>
      <?php if (isset($errors['logo'])): ?><span class="hint" id="e_logo" role="alert" style="color:var(--bad-fg)"><?= e($errors['logo']) ?></span><?php endif; ?>
    </div>
    <p style="margin:0"><a class="lnk" href="<?= e($base) ?>/admin/emails">Preview every email customers receive</a></p>
    <div class="fld"><label for="f_timezone">Timezone</label>
      <select class="field" id="f_timezone" name="timezone">
        <?php foreach ($timezones as $tz): ?><option<?= ($v['timezone'] ?? 'Africa/Lagos') === $tz ? ' selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?>
      </select>
      <?php if (isset($errors['timezone'])): ?><span class="hint" role="alert" style="color:var(--bad-fg)"><?= e($errors['timezone']) ?></span><?php endif; ?>
    </div>
  </section>

  <section class="card section" aria-labelledby="h_whm">
    <h2 id="h_whm">WHM connection</h2>
    <p class="sub">Use your reseller WHM login and an API token. The token is stored encrypted and never shown again.</p>
    <div class="grid2">
      <?php $input('whm_host', 'WHM host', 'text', 'For example server1.example.com') ?>
      <?php $input('whm_user', 'WHM username') ?>
      <?php $secret('whm_token', 'API token') ?>
    </div>
  </section>

  <section class="card section" aria-labelledby="h_billing">
    <h2 id="h_billing">Billing rules</h2>
    <div class="grid2">
      <?php $input('grace_days', 'Grace period (days)', 'text', 'Days after the due date before an account is suspended.', 'inputmode="numeric"') ?>
      <?php $input('reminder_days', 'Reminder days before due', 'text', 'Comma separated, for example 15,7,3,1. The renewal invoice is sent as early as your biggest number (at least 7 days), and that email counts as the first notice.') ?>
    </div>
    <div class="fld"><label for="f_bank_details">Bank transfer details</label>
      <textarea class="field" id="f_bank_details" name="bank_details" rows="4"><?= e($v['bank_details'] ?? '') ?></textarea>
      <span class="hint">Shown to customers who choose to pay by bank transfer.</span>
    </div>
  </section>

  <section class="card section" aria-labelledby="h_pay">
    <h2 id="h_pay">Online payments (Paystack)</h2>
    <p class="sub">Customers pay invoices and orders by card, bank or USSD. Use your <b>test</b> key while trying things out, then switch to the live key.</p>
    <div class="grid2">
      <?php $secret('paystack_secret_key', 'Paystack secret key', 'Starts with sk_test_ or sk_live_. Stored encrypted and never shown again.') ?>
    </div>
    <?php if (isset($errors['paystack_secret_key'])): ?><p class="alert bad" role="alert"><?= e($errors['paystack_secret_key']) ?></p><?php endif; ?>
    <?php if ($paystackMode): ?><p class="muted">Mode: <span class="chip <?= $paystackMode === 'live' ? 'ok' : 'warn' ?>"><?= $paystackMode === 'live' ? 'Live: real money' : 'Test mode: no real money' ?></span></p><?php endif; ?>
    <div class="fld"><label for="wh_url">Webhook URL</label>
      <input class="field" id="wh_url" readonly value="<?= e($webhookBase) ?>/webhooks/paystack" onclick="this.select()">
      <span class="hint">In Paystack > Settings > API Keys &amp; Webhooks, paste this as your Webhook URL. It confirms payments even if a customer closes their browser. It only works on a public https address.</span>
    </div>
  </section>
  <section class="card section" aria-labelledby="h_smtp">
    <h2 id="h_smtp">Email (SMTP)</h2>
    <p class="sub">Leave the host empty to use your server's built-in mail, which is less reliable.</p>
    <div class="grid2">
      <?php $input('smtp_host', 'SMTP host') ?>
      <?php $input('smtp_port', 'Port', 'text', '465 for SSL, 587 for TLS.', 'inputmode="numeric"') ?>
      <div class="fld"><label for="f_smtp_secure">Encryption</label>
        <select class="field" id="f_smtp_secure" name="smtp_secure">
          <?php foreach (['ssl' => 'SSL', 'tls' => 'TLS (STARTTLS)', 'none' => 'None'] as $val => $label): ?>
            <option value="<?= e($val) ?>"<?= ($v['smtp_secure'] ?? 'ssl') === $val ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php $input('smtp_user', 'SMTP username') ?>
      <?php $secret('smtp_password', 'SMTP password') ?>
      <?php $input('mail_from_email', 'From address', 'email', 'Defaults to the support email.') ?>
      <?php $input('mail_from_name', 'From name', 'text', 'Defaults to the company name.') ?>
    </div>
  </section>

  <div class="sticky-save"><button class="btn">Save settings</button></div>
</form>

<section class="card section" aria-labelledby="h_tests">
  <h2 id="h_tests">Test your settings</h2>
  <p class="sub">Save first, then test. These use the saved values.</p>
  <div class="row" style="margin-top:0">
    <form method="post" action="<?= e($base) ?>/admin/settings/test-email" data-test-form><?= $csrf->field() ?><button class="btn2" data-test>Send test email to me</button></form>
    <form method="post" action="<?= e($base) ?>/admin/settings/test-paystack" data-test-form><?= $csrf->field() ?><button class="btn2" data-test>Test Paystack key</button></form>
    <form method="post" action="<?= e($base) ?>/admin/settings/test-whm" data-test-form><?= $csrf->field() ?><button class="btn2" data-test>Test WHM connection</button></form>
  </div>
  <div class="status" data-status-shared hidden role="status" aria-live="polite"></div>
</section>

<section class="card section" aria-labelledby="h_cron">
  <h2 id="h_cron">Scheduled tasks (cron)</h2>
  <p class="sub">Add one of these in cPanel &gt; Cron Jobs. It must run every 5 minutes.
    <strong><?= e($lastCron) ?></strong></p>
  <pre><?= e($cronUrl) ?></pre>
  <pre><?= e($cronCli) ?></pre>
</section>

<script src="<?= e($base) ?>/assets/testconn.js" defer></script>
