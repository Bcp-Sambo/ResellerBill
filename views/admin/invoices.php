<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $domains  @var array $services */
/** @var array $rows  @var string $filter  @var array $counts  @var array $clients  @var array $old  @var string $formError */
$pill = fn(string $key, string $label, ?int $n = null) => '<a class="btn2" href="' . e($base) . '/admin/invoices' . ($key === 'all' ? '' : '?filter=' . $key) . '"'
  . ($filter === $key ? ' aria-current="true" style="background:var(--soft);border-color:var(--soft-line);color:var(--accent-text)"' : '') . '>' . e($label) . ($n !== null ? ' ' . $n : '') . '</a>';
$post = fn(string $path, string $label, string $cls = 'btn2') => '<form method="post" action="' . e($base) . '/admin/invoices/' . $path . '" style="display:inline">' . $csrf->field() . '<button class="' . $cls . '" style="height:36px">' . e($label) . '</button></form>';
?>
<div class="page-head"><div><h1>Invoices</h1>
<p>Invoices are created automatically for renewals and orders. Create one by hand for anything else.</p></div>
  <a class="btn" href="<?= e($base) ?>/admin/invoices?new=1" data-open-invoice>New invoice</a></div>

<section class="card" aria-label="All invoices" style="padding:24px;display:flex;flex-direction:column;gap:16px">
  <div role="group" aria-label="Filter invoices" style="display:flex;gap:8px;flex-wrap:wrap"><?= $pill('all', 'All') ?><?= $pill('unpaid', 'Unpaid', $counts['unpaid']) ?><?= $pill('overdue', 'Overdue', $counts['overdue']) ?><?= $pill('paid', 'Paid') ?></div>
  <?php if (!$rows): ?>
    <p class="muted" style="padding:12px 0"><?= $filter === 'all' ? 'No invoices yet. Renewal invoices appear here automatically, or press New invoice.' : 'No invoices match this filter.' ?></p>
  <?php else: ?>
  <div style="overflow-x:auto"><table style="width:100%">
    <thead><tr><th>Invoice</th><th>Client</th><th>Amount</th><th>Due</th><th>Status</th><th><span style="position:absolute;left:-9999px">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i): $unpaid = in_array($i['status'], ['sent', 'overdue'], true); ?>
      <tr>
        <td style="font-weight:500;white-space:nowrap"><a class="lnk" href="<?= e($base) ?>/admin/invoices/<?= (int) $i['id'] ?>"><?= e($i['number']) ?></a></td>
        <td><?= e($i['client_name']) ?><div style="font-size:12px;color:var(--muted)"><?= e($i['domain'] ?: $i['first_item']) ?></div></td>
        <td style="white-space:nowrap"><?= e(Money::format((int) $i['total_kobo'])) ?></td>
        <td style="white-space:nowrap"><?= $i['status'] === 'paid' ? 'Paid ' . e(Format::date($i['paid_at'])) : e(Format::date($i['due_date'])) ?></td>
        <td style="white-space:nowrap"><span class="chip <?= e($i['d']['tone']) ?>"><?= e($i['d']['label']) ?></span></td>
        <td style="text-align:right;white-space:nowrap">
          <?php if ($unpaid): ?><?= $post((int) $i['id'] . '/remind', 'Remind') ?> <?= $post((int) $i['id'] . '/paid', 'Mark paid') ?>
          <?php elseif ($i['status'] === 'draft'): ?><?= $post((int) $i['id'] . '/send', 'Send') ?> <a class="btn2" style="height:36px" href="<?= e($base) ?>/admin/invoices/<?= (int) $i['id'] ?>">Open</a>
          <?php else: ?><a class="btn2" style="height:36px" href="<?= e($base) ?>/admin/invoices/<?= (int) $i['id'] ?>">View</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php
$lines = $old['lines'] ?? [];
if (!$lines) { $lines = [['desc' => '', 'qty' => '1', 'amount' => '', 'pkg' => '']]; }
/** One line item row. $n is only a label; the script renumbers. */
$lineRow = function (int $n, array $ln) use ($packages, $addons): void { ?>
  <fieldset class="line">
    <legend>Line <span data-n><?= $n ?></span></legend>
    <select name="pkg[]" class="field" data-pkg data-search aria-label="Fill this line from the catalog" style="height:42px;font-size:14px">
      <option value="">Pick from catalog (optional)</option>
      <?php if ($packages): ?><optgroup label="Hosting packages">
      <?php foreach ($packages as $p): foreach (['monthly' => 'price_monthly_kobo', 'yearly' => 'price_yearly_kobo'] as $cyc => $col): if ((int) $p[$col] < 1) { continue; } $val = (int) $p['id'] . ':' . $cyc; ?>
        <option value="<?= e($val) ?>" data-desc="<?= e($p['name'] . ' hosting, ' . $cyc) ?>" data-amount="<?= e(Money::plain((int) $p[$col])) ?>"<?= ($ln['pkg'] ?? '') === $val ? ' selected' : '' ?>><?= e($p['name']) ?>, <?= e($cyc) ?> (<?= e(Money::format((int) $p[$col])) ?>)</option>
      <?php endforeach; endforeach; ?></optgroup><?php endif; ?>
      <?php if ($addons): ?><optgroup label="Add-on services">
      <?php foreach ($addons as $x):
        $opts = $x['billing'] === 'one_time' ? ['once' => $x['price_once_kobo']] : ['monthly' => $x['price_monthly_kobo'], 'yearly' => $x['price_yearly_kobo']];
        foreach ($opts as $cyc => $kobo): if ((int) $kobo < 1) { continue; } $val = 'a' . (int) $x['id'] . ':' . $cyc; ?>
        <option value="<?= e($val) ?>" data-desc="<?= e($x['name'] . ($cyc === 'once' ? '' : ', ' . $cyc)) ?>" data-amount="<?= e(Money::plain((int) $kobo)) ?>"<?= ($ln['pkg'] ?? '') === $val ? ' selected' : '' ?>><?= e($x['name']) ?><?= $cyc === 'once' ? ' (one-time' : ', ' . e($cyc) . ' (' ?><?= e(Money::format((int) $kobo)) ?>)</option>
      <?php endforeach; endforeach; ?></optgroup><?php endif; ?>
    </select>
    <input name="desc[]" class="field" aria-label="Description" value="<?= e($ln['desc']) ?>" placeholder="Description" style="height:42px">
    <div class="line-nums">
      <input name="qty[]" class="field" aria-label="Quantity" inputmode="numeric" value="<?= e($ln['qty'] !== '' ? $ln['qty'] : '1') ?>" placeholder="Qty" style="height:42px">
      <input name="amount[]" class="field" aria-label="Price each in naira" inputmode="decimal" value="<?= e($ln['amount']) ?>" placeholder="Price each ₦" style="height:42px">
    </div>
    <button type="button" class="btn2 line-remove" data-remove style="height:34px">Remove line</button>
  </fieldset>
<?php };
?>
<dialog id="invoice-dialog" class="modal" aria-labelledby="inv-title"<?= !empty($openForm) ? ' open' : '' ?>>
  <form method="post" action="<?= e($base) ?>/admin/invoices" class="modal-body">
    <?= $csrf->field() ?>
    <div class="modal-head"><h2 id="inv-title">New invoice</h2><button type="button" class="btn2" data-close style="height:36px" aria-label="Close">Close</button></div>
    <?php if ($formError): ?><p class="alert bad" role="alert" style="margin:0"><?= e($formError) ?></p><?php endif; ?>
    <div class="grid2">
      <div class="fld" style="margin:0"><label for="ci">Client</label>
        <select id="ci" name="client_id" class="field" data-search required><option value="">Choose a client</option>
          <?php foreach ($clients as $c): ?><option value="<?= (int) $c['id'] ?>"<?= ($old['client_id'] ?? '') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?> (<?= e($c['email']) ?>)</option><?php endforeach; ?>
        </select></div>
      <div class="fld" style="margin:0"><label for="dd">Due date</label><input id="dd" name="due" type="date" class="field" value="<?= e($old['due'] ?? '') ?>" required></div>
    </div>
    <div id="lines" style="display:flex;flex-direction:column;gap:12px">
      <?php foreach ($lines as $n => $ln) { $lineRow($n + 1, $ln); } ?>
    </div>
    <template id="line-tpl"><?php $lineRow(0, ['desc' => '', 'qty' => '1', 'amount' => '', 'pkg' => '']); ?></template>
    <div><button type="button" class="btn2" id="add-line" hidden>+ Add line item</button><noscript><span class="muted">Turn on JavaScript to add more lines.</span></noscript></div>
    <?php $mode = $old['domain_mode'] ?? 'none'; ?>
    <fieldset class="line" id="domain-block">
      <legend>Domain on this invoice</legend>
      <select name="hosting" class="field" aria-label="Hosting account" data-hosting style="height:42px;font-size:14px">
        <option value="">Hosting account (optional)</option>
        <?php foreach ($services as $s): ?><option value="<?= (int) $s['id'] ?>" data-client="<?= (int) $s['client_id'] ?>" data-desc="<?= e($s['package_name'] . ' hosting, ' . $s['domain'] . ' (' . $s['cycle'] . ')') ?>" data-amount="<?= e(Money::plain((int) $s['price_kobo'])) ?>"<?= ($old['hosting'] ?? '') === (string) $s['id'] ? ' selected' : '' ?>><?= e($s['domain'] . ' · ' . $s['package_name'] . ' ' . $s['cycle'] . ' · ' . Money::format((int) $s['price_kobo'])) ?></option><?php endforeach; ?>
      </select>
      <label style="display:flex;gap:8px;align-items:center"><input type="radio" name="domain_mode" value="attached"<?= $mode === 'attached' ? ' checked' : '' ?>>A domain you manage for this client</label>
      <div style="display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:8px">
        <select name="domain_id" class="field" aria-label="Domain" data-domain-pick style="height:42px;font-size:14px">
          <option value="">Choose a domain</option>
          <?php foreach ($domains as $d): $mine = $d['managed_by'] === 'reseller'; ?><option value="<?= (int) $d['id'] ?>" data-client="<?= (int) $d['client_id'] ?>" data-service="<?= (int) $d['service_id'] ?>" data-mine="<?= $mine ? 1 : 0 ?>" data-price="<?= e(Money::plain($d['price'])) ?>"<?= ($old['domain_id'] ?? '') === (string) $d['id'] ? ' selected' : '' ?><?= $mine ? '' : ' disabled' ?>><?= e($d['domain'] . ($mine ? '' : ' (client manages)')) ?></option><?php endforeach; ?>
        </select>
        <input name="domain_price" class="field" inputmode="numeric" aria-label="Domain price in naira" placeholder="Price ₦" value="<?= e($old['domain_price'] ?? '') ?>" style="height:42px">
      </div>
      <label style="display:flex;gap:8px;align-items:center"><input type="radio" name="domain_mode" value="other"<?= $mode === 'other' ? ' checked' : '' ?>>A different domain</label>
      <div style="display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:8px">
        <input name="other_domain" class="field" aria-label="Other domain" placeholder="example.com" value="<?= e($old['other_domain'] ?? '') ?>" style="height:42px">
        <input name="other_price" class="field" inputmode="numeric" aria-label="Other domain price in naira" placeholder="Price ₦" value="<?= e($old['other_price'] ?? '') ?>" style="height:42px">
      </div>
      <label style="display:flex;gap:8px;align-items:center"><input type="radio" name="domain_mode" value="none"<?= in_array($mode, ['attached', 'other'], true) ? '' : ' checked' ?>>No domain charge</label>
      <p class="muted" data-client-manages hidden style="margin:0">Client manages this domain.</p>
      <label style="display:flex;gap:8px;align-items:center;font-size:14px"><input type="checkbox" name="remember" value="1" checked>Use this price for future renewals of this domain</label>
      <label style="display:flex;gap:8px;align-items:center;font-size:14px"><input type="checkbox" name="track" value="1" checked>Track a different domain if it is new</label>
    </fieldset>
    <p style="margin:0;text-align:right;font-size:17px">Total <b data-total>₦0</b> <span class="muted">before any added VAT</span></p>
    <div class="row" style="margin:0;justify-content:flex-end">
      <button class="btn2" name="action" value="draft" formnovalidate>Save as draft</button>
      <button class="btn" name="action" value="send">Create and send invoice</button>
    </div>
  </form>
</dialog>
