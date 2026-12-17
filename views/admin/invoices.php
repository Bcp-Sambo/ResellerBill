<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;

/** @var array $rows  @var string $filter  @var array $counts  @var array $clients  @var array $old  @var string $formError */
$pill = fn(string $key, string $label, ?int $n = null) => '<a class="btn2" href="' . e($base) . '/admin/invoices' . ($key === 'all' ? '' : '?filter=' . $key) . '"'
  . ($filter === $key ? ' aria-current="true" style="background:var(--soft);border-color:var(--soft-line);color:var(--accent-text)"' : '') . '>' . e($label) . ($n !== null ? ' ' . $n : '') . '</a>';
$post = fn(string $path, string $label, string $cls = 'btn2') => '<form method="post" action="' . e($base) . '/admin/invoices/' . $path . '" style="display:inline">' . $csrf->field() . '<button class="' . $cls . '" style="height:36px">' . e($label) . '</button></form>';
?>
<div><h1 style="font-size:40px;font-weight:600;letter-spacing:-.01em">Invoices</h1>
<p style="margin-top:8px;font-size:17px;color:var(--text2);max-width:680px">Invoices are created automatically for renewals and orders. Create one by hand for anything else.</p></div>

<div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
<section class="card" aria-label="All invoices" style="flex:1.6 1 520px;min-width:0;padding:24px;display:flex;flex-direction:column;gap:16px">
  <div role="group" aria-label="Filter invoices" style="display:flex;gap:8px;flex-wrap:wrap"><?= $pill('all', 'All') ?><?= $pill('unpaid', 'Unpaid', $counts['unpaid']) ?><?= $pill('overdue', 'Overdue', $counts['overdue']) ?><?= $pill('paid', 'Paid') ?></div>
  <?php if (!$rows): ?>
    <p class="muted" style="padding:12px 0"><?= $filter === 'all' ? 'No invoices yet. Renewal invoices appear here automatically, or create one on the right.' : 'No invoices match this filter.' ?></p>
  <?php else: ?>
  <div style="overflow-x:auto"><table>
    <thead><tr><th>Invoice</th><th>Client</th><th>Amount</th><th>Due</th><th>Status</th><th><span style="position:absolute;left:-9999px">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i): $unpaid = in_array($i['status'], ['sent', 'overdue'], true); ?>
      <tr>
        <td style="font-weight:500;white-space:nowrap"><a class="lnk" href="<?= e($base) ?>/admin/invoices/<?= (int) $i['id'] ?>"><?= e($i['number']) ?></a></td>
        <td><?= e($i['client_name']) ?><div style="font-size:12px;color:var(--muted)"><?= e($i['domain'] ?: $i['first_item']) ?></div></td>
        <td><?= e(Money::format((int) $i['total_kobo'])) ?></td>
        <td style="white-space:nowrap"><?= $i['status'] === 'paid' ? 'Paid ' . e(Format::date($i['paid_at'])) : e(Format::date($i['due_date'])) ?></td>
        <td><span class="chip <?= e($i['d']['tone']) ?>"><?= e($i['d']['label']) ?></span></td>
        <td style="text-align:right;white-space:nowrap">
          <?php if ($unpaid): ?><?= $post((int) $i['id'] . '/remind', 'Remind') ?> <?= $post((int) $i['id'] . '/paid', 'Mark paid') ?>
          <?php elseif ($i['status'] === 'draft'): ?><?= $post((int) $i['id'] . '/send', 'Send') ?>
          <?php else: ?><a class="btn2" style="height:36px" href="<?= e($base) ?>/admin/invoices/<?= (int) $i['id'] ?>">View</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<aside class="card" aria-label="Create invoice" style="flex:1 1 340px;min-width:0;padding:24px">
  <form method="post" action="<?= e($base) ?>/admin/invoices" style="display:flex;flex-direction:column;gap:14px">
    <?= $csrf->field() ?>
    <h2 style="font-size:20px;font-weight:600">Create invoice</h2>
    <?php if ($formError): ?><p class="alert bad" role="alert" style="margin:0"><?= e($formError) ?></p><?php endif; ?>
    <div class="fld" style="margin:0"><label for="ci">Client</label>
      <select id="ci" name="client_id" class="field" required><option value="">Choose a client</option>
        <?php foreach ($clients as $c): ?><option value="<?= (int) $c['id'] ?>"<?= ($old['client_id'] ?? '') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?> (<?= e($c['email']) ?>)</option><?php endforeach; ?>
      </select></div>
    <?php
    $lines = $old['lines'] ?? [];
    while (count($lines) < 8) { $lines[] = ['desc' => '', 'qty' => '1', 'amount' => '', 'pkg' => '']; }
    ?>
    <div id="lines" style="display:flex;flex-direction:column;gap:12px">
    <?php foreach ($lines as $n => $ln): ?>
      <fieldset class="line" style="border:1px solid var(--line);border-radius:12px;padding:12px;margin:0;display:flex;flex-direction:column;gap:8px"<?= $n >= 3 && $ln['desc'] === '' && $ln['amount'] === '' ? ' hidden' : '' ?>>
        <legend style="font-size:13px;color:var(--muted);padding:0 6px">Line <?= $n + 1 ?></legend>
        <?php if ($packages): ?>
        <select name="pkg[]" class="field" data-pkg aria-label="Fill line <?= $n + 1 ?> from a package" style="height:40px;font-size:14px">
          <option value="">Custom line, or pick a package…</option>
          <?php foreach ($packages as $p): foreach (['monthly' => 'price_monthly_kobo', 'yearly' => 'price_yearly_kobo'] as $cyc => $col): if ((int) $p[$col] < 1) { continue; } $val = (int) $p['id'] . ':' . $cyc; ?>
            <option value="<?= e($val) ?>" data-desc="<?= e($p['name'] . ' hosting, ' . $cyc) ?>" data-amount="<?= e(Money::plain((int) $p[$col])) ?>"<?= ($ln['pkg'] ?? '') === $val ? ' selected' : '' ?>><?= e($p['name']) ?>, <?= e($cyc) ?> (<?= e(Money::format((int) $p[$col])) ?>)</option>
          <?php endforeach; endforeach; ?>
        </select>
        <?php else: ?><input type="hidden" name="pkg[]" value=""><?php endif; ?>
        <input name="desc[]" class="field" aria-label="Description for line <?= $n + 1 ?>" value="<?= e($ln['desc']) ?>" placeholder="<?= $n === 0 ? 'Website setup' : 'Description' ?>">
        <div style="display:flex;gap:8px">
          <div class="fld" style="margin:0;flex:0 0 76px"><input name="qty[]" class="field" aria-label="Quantity for line <?= $n + 1 ?>" inputmode="numeric" value="<?= e($ln['qty'] !== '' ? $ln['qty'] : '1') ?>" placeholder="Qty"></div>
          <div class="fld" style="margin:0;flex:1"><input name="amount[]" class="field" aria-label="Price each for line <?= $n + 1 ?>, in naira" inputmode="decimal" value="<?= e($ln['amount']) ?>" placeholder="Price each ₦, e.g. 35,000"></div>
        </div>
      </fieldset>
    <?php endforeach; ?>
    </div>
    <button type="button" class="btn2" id="add-line" hidden>Add another line</button>
    <div class="fld" style="margin:0"><label for="dd">Due date</label><input id="dd" name="due" type="date" class="field" value="<?= e($old['due'] ?? '') ?>" required></div>
    <label style="display:flex;align-items:center;gap:8px;font-size:15px"><input type="checkbox" name="send_now" value="1" checked style="accent-color:var(--primary);width:18px;height:18px">Email it to the client now</label>
    <button class="btn" name="action" value="send" style="width:100%">Create and send invoice</button>
    <button class="btn2" name="action" value="draft" style="width:100%" formnovalidate>Save as draft</button>
  </form>
</aside>
</div>
