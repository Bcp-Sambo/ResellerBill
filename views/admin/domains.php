<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;
use ResellerBill\Domains\Domains;

/** @var array $rows  @var array $counts  @var string $filter  @var array $prices  @var array $using  @var string $lastChecked  @var bool $whoisBlocked  @var array $services  @var array $clients */
$stat = function (string $tone, string $label, int $n, string $note): void { ?>
  <div class="card" style="padding:18px"><div style="font-size:15px;color:var(--muted)"><?= e($label) ?></div><div style="font-size:28px;font-weight:600;line-height:1.2"><span class="chip <?= e($tone) ?>" style="font-size:22px;height:36px"><?= $n ?></span></div><div style="font-size:13px;color:var(--muted)"><?= e($note) ?></div></div>
<?php };
$linkOptions = function (?int $serviceId, ?int $clientId) use ($services, $clients): void { ?>
  <option value="">Not linked</option>
  <optgroup label="Hosting accounts"><?php foreach ($services as $s): ?><option value="s<?= (int) $s['id'] ?>"<?= $serviceId === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['domain'] . ' · ' . $s['name']) ?></option><?php endforeach; ?></optgroup>
  <optgroup label="Clients (no hosting)"><?php foreach ($clients as $c): ?><option value="c<?= (int) $c['id'] ?>"<?= $serviceId === null && $clientId === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></optgroup>
<?php };
$pill = fn(string $k, string $label) => '<a class="btn2" href="' . e($base) . '/admin/domains' . ($k === 'all' ? '' : '?filter=' . $k) . '#tracked"' . ($filter === $k ? ' aria-current="true"' : '') . '>' . e($label) . ' ' . (int) $counts[$k] . '</a>';
?>
<div class="page-head"><div><h1>Domains</h1><p>When every client domain expires. Domains on your hosting accounts are tracked automatically. To add another domain to an account, open the account under its client.</p></div></div>

<?php if ($whoisBlocked): ?><p class="alert warn">Your host blocks WHOIS (port 43), so only extensions with RDAP can be checked. Most, including .ng and .com, still work.</p><?php endif; ?>

<section aria-label="Key numbers" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
  <?php $stat('info', 'Tracked domains', $counts['all'], 'Checked by the scheduled task');
  $stat('warn', 'Expire in 60 days', $counts['soon'], 'Reminders go out');
  $stat('bad', 'Expired', $counts['expired'], $counts['expired'] ? 'Needs action' : 'None');
  $stat('neutral', 'Could not check', $counts['failed'], 'Failed ' . Domains::FAIL_LIMIT . ' times in a row'); ?>
</section>

<section class="card section" aria-labelledby="h_check" data-lookup data-url="<?= e($base) ?>/admin/domains/lookup">
  <h2 id="h_check">Check domains</h2>
  <p class="sub">One per line or separated by commas, up to <?= Domains::MAX_BULK ?> at a time.</p>
  <label for="domains-in" style="position:absolute;left:-9999px">Domains to check</label>
  <textarea id="domains-in" class="field" rows="5" placeholder="example.com.ng&#10;mybrand.ng"></textarea>
  <input type="hidden" id="lookup-csrf" value="<?= e($csrf->token()) ?>">
  <div class="row">
    <button type="button" class="btn" id="check-btn">Check expiry</button>
    <label class="btn2">Upload CSV<input type="file" id="csv-file" accept=".csv,text/csv,text/plain" style="position:absolute;left:-9999px"></label>
    <span class="muted">Read from the public registry. It can differ by a few days from your registrar's date.</span>
  </div>
  <p class="status muted" id="lookup-status" role="status" aria-live="polite"></p>
  <noscript><p class="alert warn">Turn on JavaScript to check domains.</p></noscript>

  <div id="results" hidden>
    <div class="row" style="justify-content:space-between">
      <h3>Results</h3>
      <div class="row" style="margin:0">
        <button type="button" class="btn2" id="export-results">Export CSV</button>
        <button type="submit" class="btn" form="track-all">Track all new</button>
      </div>
    </div>
    <div style="overflow-x:auto"><table>
      <thead><tr><th>Domain</th><th>Registrar</th><th>Expires</th><th>Time left</th><th>Status</th><th>Track</th></tr></thead>
      <tbody id="results-body"></tbody>
    </table></div>
  </div>
  <form method="post" action="<?= e($base) ?>/admin/domains/track" id="track-all"><?= $csrf->field() ?></form>
  <template id="track-tpl"><form method="post" action="<?= e($base) ?>/admin/domains/track" style="display:flex;gap:8px;align-items:center">
    <?= $csrf->field() ?><input type="hidden" name="domain[]">
    <select name="link" class="field" aria-label="Link to" style="height:36px;width:200px;font-size:13px"><?php $linkOptions(null, null) ?></select>
    <button class="btn2" style="height:36px">Track</button>
  </form></template>
</section>

<section class="card section" id="tracked" aria-labelledby="h_tracked">
  <div class="row" style="margin:0;justify-content:space-between">
    <h2 id="h_tracked">Tracked domains</h2>
    <div class="row" style="margin:0">
      <span class="muted"><?= $lastChecked === '' ? 'Not checked yet' : 'Last checked ' . e($lastChecked) . ' ago' ?></span>
      <a class="btn2" href="<?= e($base) ?>/admin/domains/export">Export CSV</a>
      <form method="post" action="<?= e($base) ?>/admin/domains/refresh-all"><?= $csrf->field() ?><button class="btn2">Check all now</button></form>
    </div>
  </div>
  <div role="group" aria-label="Filter domains" class="row" style="margin-bottom:16px">
    <?= $pill('all', 'All') ?><?= $pill('mine', 'Managed by you') ?><?= $pill('client', 'Client manages') ?><?= $pill('soon', 'Expiring in 60 days') ?><?= $pill('expired', 'Expired') ?><?= $pill('unlinked', 'Not linked to a service') ?><?= $pill('failed', 'Could not check') ?>
  </div>
  <?php if (!$rows): ?>
    <p class="muted" style="padding:12px 0"><?= $filter === 'all' ? 'No domains yet. Import your WHM accounts, or check some domains above and track them.' : 'No domains match this filter.' ?></p>
  <?php else: ?>
  <div style="overflow-x:auto"><table>
    <thead><tr><th>Domain</th><th>Client</th><th>Managed by</th><th>Renewal price ₦</th><th>Expires</th><th>Time left</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $d): $id = (int) $d['id']; $f = "f$id"; $paidNow = $d['billed_for_expiry'] !== null && $d['billed_for_expiry'] === $d['expires_at']; ?>
      <tr>
        <td style="font-weight:500"><?= e($d['domain']) ?><?php if ($d['registrar']): ?><div class="muted" style="font-size:12px"><?= e($d['registrar']) ?></div><?php endif; ?></td>
        <td><?= e($d['client_name'] ?? 'Not linked') ?><?php if ($d['package_name']): ?><div class="muted" style="font-size:12px"><a class="lnk" href="<?= e($base) ?>/admin/services/<?= (int) $d['service_id'] ?>#domains"><?= e($d['package_name'] . ' · ' . $d['service_status']) ?></a></div>
          <div class="muted" style="font-size:12px"><?= (int) $d['hosting_kobo'] < 1 ? 'Hosting has no price: domain billed alone' : ($d['next_due_date'] === null ? 'Hosting has no due date: domain billed alone' : 'Hosting due ' . e(Format::date($d['next_due_date']))) ?></div><?php endif; ?></td>
        <td><form method="post" action="<?= e($base) ?>/admin/domains/<?= $id ?>/update" id="<?= $f ?>"><?= $csrf->field() ?></form>
          <select name="managed_by" form="<?= $f ?>" class="field" aria-label="Who manages <?= e($d['domain']) ?>" style="height:36px;width:100px;font-size:13px">
            <option value="reseller">You</option><option value="client"<?= $d['managed_by'] === 'client' ? ' selected' : '' ?>>Client</option></select></td>
        <td><?php if ($d['managed_by'] === 'client'): ?><span class="muted">Not billed</span><?php else: ?>
          <input name="price" form="<?= $f ?>" class="field" inputmode="numeric" aria-label="Renewal price for <?= e($d['domain']) ?>" value="<?= e(Money::plain($d['price'])) ?>" placeholder="Set price" style="height:36px;width:110px;font-size:13px"><?php endif; ?></td>
        <td style="white-space:nowrap"><?= $d['expires_at'] ? e(Format::date($d['expires_at'])) : 'Unknown' ?></td>
        <td><span class="chip <?= e($d['d']['tone']) ?>"><?= e($d['d']['label']) ?></span>
          <?php if ($paidNow && $d['invoice_status'] === 'paid'): ?><div><span class="chip warn">Paid, renew at registrar</span></div>
          <?php elseif ($paidNow && in_array($d['invoice_status'], ['sent', 'overdue', 'draft'], true)): ?><div class="muted" style="font-size:12px">Invoiced <a class="lnk" href="<?= e($base) ?>/admin/invoices/<?= (int) $d['renewal_invoice_id'] ?>"><?= e($d['invoice_number']) ?></a></div><?php endif; ?></td>
        <td style="min-width:200px">
          <button class="btn2" form="<?= $f ?>" style="height:34px">Save</button>
          <?php if ($d['soon'] && $d['managed_by'] === 'reseller' && $d['client_name'] !== null && !($paidNow && in_array($d['invoice_status'], ['draft', 'sent', 'overdue', 'paid'], true))): ?>
            <form method="post" action="<?= e($base) ?>/admin/domains/<?= $id ?>/invoice" style="display:inline"><?= $csrf->field() ?><button class="btn2" style="height:34px">Create renewal invoice</button></form>
          <?php endif; ?>
          <details style="display:inline-block;vertical-align:top"><summary class="btn2" style="height:34px;list-style:none">More</summary>
            <div style="display:flex;flex-direction:column;gap:8px;margin-top:8px;width:240px;white-space:normal">
              <label style="font-size:13px">Linked to<select name="link" form="<?= $f ?>" class="field" style="height:36px;font-size:13px"><?php $linkOptions($d['service_id'] === null ? null : (int) $d['service_id'], $d['client_id'] === null ? null : (int) $d['client_id']) ?></select></label>
              <label style="font-size:13px">Registrar<input name="registrar" form="<?= $f ?>" class="field" value="<?= e($d['registrar']) ?>" maxlength="120" style="height:36px;font-size:13px"></label>
              <form method="post" action="<?= e($base) ?>/admin/domains/<?= $id ?>/refresh"><?= $csrf->field() ?><button class="btn2" style="height:34px;width:100%">Check again</button></form>
              <form method="post" action="<?= e($base) ?>/admin/domains/<?= $id ?>/renewed"><?= $csrf->field() ?><button class="btn2" style="height:34px;width:100%">Mark renewed</button></form>
              <?php if ($d['last_error']): ?><span class="muted" style="font-size:12px">Last check: <?= e($d['last_error']) ?></span><?php endif; ?>
            </div></details>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <p class="muted" style="margin-top:12px">Reminders go to you and the client at 60, 30, 14 and 7 days, and on the day. ResellerBill never renews at a registrar: renew there, then use Mark renewed.</p>
</section>

<section class="card section" id="prices" aria-labelledby="h_prices">
  <h2 id="h_prices">Domain prices</h2>
  <p class="sub">What you charge each year to renew each extension. A price on one domain above overrides it. Changes apply to new invoices only.</p>
  <form method="post" action="<?= e($base) ?>/admin/domains/prices">
    <?= $csrf->field() ?>
    <div style="overflow-x:auto"><table style="max-width:640px">
      <thead><tr><th>Extension</th><th>Price ₦ per year</th><th>Domains using it</th></tr></thead>
      <tbody>
      <?php foreach ($prices as $ext => $kobo): ?>
        <tr><td>.<?= e($ext) ?></td><td><input class="field" name="ext[<?= e($ext) ?>]" inputmode="numeric" aria-label="Price for .<?= e($ext) ?>" value="<?= e(Money::plain($kobo)) ?>" style="height:36px;width:130px;font-size:13px"></td><td><?= (int) ($using[$ext] ?? 0) ?></td></tr>
      <?php endforeach; ?>
        <tr><td><input class="field" name="new_ext" aria-label="New extension" placeholder="com.ng" style="height:36px;width:110px;font-size:13px"></td><td><input class="field" name="new_price" inputmode="numeric" aria-label="Price for the new extension" placeholder="8,500" style="height:36px;width:130px;font-size:13px"></td><td class="muted">New</td></tr>
      </tbody>
    </table></div>
    <div class="row">
      <button class="btn">Save prices</button>
      <label style="display:flex;gap:8px;align-items:center;font-size:14px"><input type="checkbox" name="clear" value="1" style="width:18px;height:18px;accent-color:var(--primary)">Also move domains whose own price equals the old default to the new price</label>
    </div>
  </form>
</section>
