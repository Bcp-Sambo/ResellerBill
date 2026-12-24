<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
use ResellerBill\Core\Money;

/** @var string $step  @var string $problem  @var string $host  @var ?array $preview */
$disk = fn(?int $mb): string => ($mb === null || $mb === 0) ? 'Unlimited' : ($mb >= 1024 ? rtrim(rtrim(number_format($mb / 1024, 1), '0'), '.') . ' GB' : $mb . ' MB');
$count = fn(?int $n): string => ($n === null || $n === 0) ? 'Unlimited' : (string) $n;
$tab = fn(string $key, string $label): string =>
  '<a href="' . e($base) . '/admin/import?step=' . $key . '" class="' . ($step === $key ? 'btn' : 'btn2') . '" style="height:44px"' . ($step === $key ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
?>
<div><h1 style="font-size:40px;font-weight:600;letter-spacing:-.01em">Import from WHM</h1>
<p style="margin-top:8px;font-size:17px;color:var(--text2);max-width:680px">Bring in your existing hosting packages and live accounts. Nothing is recreated or changed on WHM, and no invoice goes out before each account's next due date.</p></div>

<?php if ($problem !== ''): ?>
  <section class="card section"><p class="alert bad" role="alert" style="margin-top:0"><?= e($problem) ?></p>
  <div class="row" style="margin-top:0"><a class="btn" href="<?= e($base) ?>/admin/settings">Open Settings</a><a class="btn2" href="<?= e($base) ?>/admin/import">Try again</a></div></section>
<?php return; endif; ?>

<div class="card" style="padding:16px 22px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px">
  <span style="display:flex;align-items:center;gap:10px;font-size:15px"><span aria-hidden="true" style="width:10px;height:10px;border-radius:50%;background:var(--ok-fg)"></span>Connected to <b style="font-weight:600"><?= e($host) ?></b> · <?= count($preview['packages']) ?> packages and <?= (int) $preview['total_accounts'] ?> accounts found<?= $preview['imported_accounts'] ? ' (' . (int) $preview['imported_accounts'] . ' already imported)' : '' ?></span>
  <a class="btn2" href="<?= e($base) ?>/admin/import?step=<?= e($step) ?>">Refresh from WHM</a>
</div>

<div role="group" aria-label="What to import" style="display:flex;gap:8px;flex-wrap:wrap">
  <?= $tab('packages', '1 · Hosting packages (' . count($preview['packages']) . ')') ?>
  <?= $tab('accounts', '2 · Accounts (' . count($preview['accounts']) . ')') ?>
</div>

<?php if ($step === 'packages'): $pk = $preview['packages']; ?>
<form method="post" action="<?= e($base) ?>/admin/import/packages" class="card" style="padding:24px;display:flex;flex-direction:column;gap:16px" aria-label="Hosting packages">
  <?= $csrf->field() ?>
  <p style="font-size:15px;color:var(--text2)">Import packages first so accounts can be matched to a plan. Set what you charge and choose which packages customers can order.</p>
  <?php if (!$pk): ?><p class="alert warn">WHM has no packages for this reseller.</p><?php else: ?>
  <div style="overflow-x:auto"><table>
    <thead><tr><th style="width:36px"><span style="position:absolute;left:-9999px">Select</span></th><th>WHM package</th><th>Disk</th><th>Email</th><th>Used by</th><th>Monthly ₦</th><th>Yearly ₦ <span class="muted" style="font-weight:400">(12 × monthly)</span></th><th>Orderable</th></tr></thead>
    <tbody>
    <?php foreach ($pk as $i => $p): $n = e($p['name']); ?>
      <tr>
        <td><input type="checkbox" name="selected[]" value="<?= $n ?>" aria-label="Select <?= $n ?>" style="width:18px;height:18px;accent-color:var(--primary)"<?= ($p['saved'] || $p['used'] > 0) ? ' checked' : '' ?>></td>
        <td style="font-weight:500"><?= $n ?><?= $p['saved'] ? ' <span class="chip ok">Saved</span>' : '' ?></td>
        <td><?= e($disk($p['disk_mb'])) ?></td>
        <td><?= e($count($p['email_accounts'])) ?></td>
        <td><?= (int) $p['used'] ?> account<?= $p['used'] === 1 ? '' : 's' ?></td>
        <td><input class="field" name="monthly[<?= $n ?>]" data-monthly-input aria-label="<?= $n ?> monthly" inputmode="decimal" value="<?= e(Money::plain($p['monthly_kobo'])) ?>" placeholder="Set price" style="height:40px;width:112px;font-size:14px"></td>
        <td><input class="field" name="yearly[<?= $n ?>]" data-yearly-input <?= $p['yearly_kobo'] !== null && $p['monthly_kobo'] !== null && $p['yearly_kobo'] !== $p['monthly_kobo'] * 12 ? 'data-manual="1" ' : '' ?>aria-label="<?= $n ?> yearly" inputmode="decimal" value="<?= e(Money::plain($p['yearly_kobo'])) ?>" placeholder="Set price" style="height:40px;width:112px;font-size:14px"></td>
        <td><input type="checkbox" name="orderable[]" value="<?= $n ?>" aria-label="Show <?= $n ?> on order page" style="width:18px;height:18px;accent-color:var(--primary)"<?= $p['orderable'] ? ' checked' : '' ?>></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between">
    <span class="muted"><a class="lnk" href="<?= e($base) ?>/admin/packages">Edit names and what each package includes</a>. Yearly fills in as 12 × the monthly price. Type your own yearly price to give a discount. Unpriced packages stay hidden from customers.</span>
    <button class="btn">Import selected packages and continue</button>
  </div>
  <?php endif; ?>
</form>

<?php else: $ac = $preview['accounts']; ?>
<form method="post" action="<?= e($base) ?>/admin/import/accounts" class="card" style="padding:24px;display:flex;flex-direction:column;gap:16px" aria-label="Accounts to import">
  <?= $csrf->field() ?>
  <?php if (!$ac): ?>
    <p class="alert ok" style="margin:0">Every account on WHM is already imported.</p>
  <?php else: ?>
  <p style="margin:0;font-size:15px;color:var(--text2)">Every account has its own billing cycle and next due date. We suggest the due date from the day the account was created on WHM (its next anniversary), so check it and change any that are wrong. The first renewal invoice is created 7 days or more before the due date.</p>
  <details style="border:1px solid var(--line);border-radius:12px;padding:12px 16px">
    <summary style="cursor:pointer;font-weight:500">Set the same cycle or date for many accounts at once</summary>
    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-top:12px">
      <div style="display:flex;flex-direction:column;gap:6px"><label for="bulk-cycle" style="font-size:13px;color:var(--muted)">Billing cycle</label>
        <select id="bulk-cycle" class="field" style="height:40px;width:130px;font-size:14px"><option value="">Leave as is</option><option value="yearly">Yearly</option><option value="monthly">Monthly</option></select></div>
      <div style="display:flex;flex-direction:column;gap:6px"><label for="bulk-due" style="font-size:13px;color:var(--muted)">Next due date</label>
        <input id="bulk-due" type="date" class="field" style="height:40px;width:170px;font-size:14px"></div>
      <button type="button" class="btn2" id="bulk-apply" style="height:40px">Apply to ticked accounts</button>
    </div>
  </details>
  <div style="overflow-x:auto" data-expiry-url="<?= e($base) ?>/admin/domains/lookup"><table>
    <thead><tr><th style="width:36px"><input type="checkbox" id="select-all" aria-label="Select all" style="width:18px;height:18px;accent-color:var(--primary)"></th><th>cPanel user</th><th>Domain</th><th>Domain expires</th><th>Contact email</th><th>Package</th><th>Billing cycle</th><th>Next due date</th><th>Price</th><th>Match</th></tr></thead>
    <tbody>
    <?php foreach ($ac as $i => $a): $u = e($a['user']); $m = $a['monthly_kobo']; $y = $a['yearly_kobo']; ?>
      <tr>
        <td><input type="checkbox" id="box_<?= $i ?>" name="selected[]" value="<?= $u ?>" aria-label="Select <?= $u ?>" style="width:18px;height:18px;accent-color:var(--primary)"<?= $a['needs_email'] ? '' : ' checked' ?>></td>
        <td><?= $u ?></td>
        <td><?= e($a['domain']) ?></td>
        <td data-domain="<?= e($a['domain']) ?>" style="white-space:nowrap">Checking...</td>
        <td><?php if ($a['needs_email']): ?>
          <input class="field" type="email" name="email[<?= $u ?>]" data-needs-email data-box="box_<?= $i ?>" aria-label="Email for <?= $u ?>" placeholder="No email on WHM, type one" style="height:40px;font-size:14px;min-width:200px">
        <?php else: ?><?= e($a['email']) ?><?php endif; ?></td>
        <td><?= e($a['plan'] !== '' ? $a['plan'] : '(none)') ?></td>
        <td><select class="field" name="cycle[<?= $u ?>]" aria-label="Billing cycle for <?= $u ?>" data-cycle data-row="<?= $i ?>" style="height:40px;width:110px;font-size:14px"><option value="yearly">Yearly</option><option value="monthly">Monthly</option></select></td>
        <td><input class="field" type="date" name="due[<?= $u ?>]" aria-label="Next due date for <?= $u ?>" data-due data-row="<?= $i ?>" data-due-monthly="<?= e((string) $a['due_monthly']) ?>" data-due-yearly="<?= e((string) $a['due_yearly']) ?>" value="<?= e((string) $a['due_yearly']) ?>" style="height:40px;width:150px;font-size:14px"><?php if ($a['due_yearly'] === null): ?><div class="muted" style="font-size:12px">WHM gave no start date</div><?php endif; ?></td>
        <td data-price data-row="<?= $i ?>" data-monthly="<?= e($m ? Money::format($m) : 'Not set') ?>" data-yearly="<?= e($y ? Money::format($y) : 'Not set') ?>"><?= e($y ? Money::format($y) : 'Not set') ?></td>
        <td>
          <?php if ($a['needs_email']): ?><span class="chip warn">Needs email</span>
          <?php elseif ($a['client_id'] !== null): ?><span class="chip ok">Existing client</span>
          <?php else: ?><span class="chip neutral">New client</span><?php endif; ?>
          <?php if ($a['suspended']): ?> <span class="chip bad">Suspended on WHM</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between">
    <span class="muted">Ticked accounts need a due date. Accounts missing an email are skipped until you type one. Prices come from the package.</span>
    <button class="btn">Import selected accounts</button>
  </div>
  <?php endif; ?>
</form>
<?php endif; ?>
