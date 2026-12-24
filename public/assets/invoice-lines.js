// SPDX-License-Identifier: AGPL-3.0-or-later
// Invoices page: the "New invoice" popup, line items you add and remove, and filling a line from the catalog.
(function () {
  var dlg = document.getElementById('invoice-dialog');
  if (!dlg) { return; }
  var lines = document.getElementById('lines');
  var add = document.getElementById('add-line');

  function renumber() {
    var rows = lines.querySelectorAll('.line');
    rows.forEach(function (row, i) {
      row.querySelector('[data-n]').textContent = String(i + 1);
      row.querySelector('[data-remove]').hidden = rows.length < 2; // the last line cannot be removed
    });
  }
  function fromCatalog(sel) {
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.getAttribute('data-desc')) { return; }
    var row = sel.closest('.line');
    row.querySelector('input[name="desc[]"]').value = opt.getAttribute('data-desc');
    row.querySelector('input[name="amount[]"]').value = opt.getAttribute('data-amount');
    var qty = row.querySelector('input[name="qty[]"]');
    if (!qty.value) { qty.value = '1'; }
  }
  lines.addEventListener('change', function (e) { if (e.target.matches('select[data-pkg]')) { fromCatalog(e.target); } });
  lines.addEventListener('click', function (e) {
    var b = e.target.closest('[data-remove]');
    if (!b) { return; }
    var row = b.closest('.line');
    if (lines.querySelectorAll('.line').length > 1) { row.remove(); renumber(); }
  });
  // Domain on this invoice, and the running total.
  var form = dlg.querySelector('form');
  var client = form.querySelector('select[name="client_id"]');
  var hosting = form.querySelector('[data-hosting]');
  var pick = form.querySelector('[data-domain-pick]');
  var price = form.querySelector('input[name="domain_price"]');
  var manages = form.querySelector('[data-client-manages]');
  var totalEl = form.querySelector('[data-total]');
  function num(v) { var n = parseFloat(String(v).replace(/[,\s₦]/g, '')); return isFinite(n) && n > 0 ? n : 0; }
  function mode(v) { var r = form.querySelector('input[name="domain_mode"][value="' + v + '"]'); if (r) { r.checked = true; } }
  function current() { var r = form.querySelector('input[name="domain_mode"]:checked'); return r ? r.value : 'none'; }
  function total() {
    var t = 0;
    lines.querySelectorAll('.line').forEach(function (row) {
      t += num(row.querySelector('input[name="amount[]"]').value) * (num(row.querySelector('input[name="qty[]"]').value) || 1);
    });
    if (current() === 'attached') { t += num(price.value); }
    if (current() === 'other') { t += num(form.querySelector('input[name="other_price"]').value); }
    totalEl.textContent = '₦' + t.toLocaleString('en-NG');
  }
  // Only the chosen client's accounts and domains are offered.
  function filter() {
    [hosting, pick].forEach(function (sel) {
      Array.prototype.forEach.call(sel.options, function (o) {
        if (!o.value) { return; }
        var other = o.getAttribute('data-client') !== client.value;
        o.hidden = other;
        o.disabled = other || o.getAttribute('data-mine') === '0';
        if (other && o.selected) { sel.value = ''; }
      });
    });
  }
  function chosenDomain(service) {
    return Array.prototype.filter.call(pick.options, function (o) { return o.getAttribute('data-service') === service; })[0];
  }
  client.addEventListener('change', function () { filter(); manages.hidden = true; if (!pick.value && current() === 'attached') { mode('none'); price.value = ''; } total(); });
  pick.addEventListener('change', function () {
    var o = pick.options[pick.selectedIndex];
    price.value = o && o.value ? o.getAttribute('data-price') : '';
    if (pick.value) { mode('attached'); manages.hidden = true; }
    total();
  });
  hosting.addEventListener('change', function () {
    var o = hosting.options[hosting.selectedIndex];
    var d = o && o.value ? chosenDomain(o.value) : null;
    manages.hidden = !(d && d.getAttribute('data-mine') === '0');
    if (d && !d.disabled) { pick.value = d.value; price.value = d.getAttribute('data-price'); mode('attached'); } else { pick.value = ''; price.value = ''; mode('none'); }
    var first = lines.querySelector('.line');
    if (o && o.value && first && !first.querySelector('input[name="desc[]"]').value) {
      first.querySelector('input[name="desc[]"]').value = o.getAttribute('data-desc');
      first.querySelector('input[name="amount[]"]').value = o.getAttribute('data-amount');
    }
    total();
  });
  form.addEventListener('input', total);
  form.addEventListener('change', total);
  lines.addEventListener('click', function () { setTimeout(total, 0); });
  filter();
  if (pick.value && !price.value) { price.value = pick.options[pick.selectedIndex].getAttribute('data-price'); }
  total();

  add.hidden = false;
  add.addEventListener('click', function () {
    var tpl = document.getElementById('line-tpl');
    lines.appendChild(tpl.content.cloneNode(true));
    if (window.RBCombo) { window.RBCombo.init(lines); }
    renumber();
    var rows = lines.querySelectorAll('.line');
    var f = rows[rows.length - 1].querySelector('.combo input, select');
    if (f) { f.focus(); }
  });
  renumber();

  function openIt() { if (!dlg.open) { dlg.showModal(); } else { dlg.close(); dlg.showModal(); } }
  document.querySelectorAll('[data-open-invoice]').forEach(function (a) {
    a.addEventListener('click', function (e) { e.preventDefault(); openIt(); });
  });
  dlg.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', function () { dlg.close(); }); });
  // Clicking the dark area around the popup closes it.
  dlg.addEventListener('click', function (e) { if (e.target === dlg) { dlg.close(); } });
  // The server sends the popup already open after a mistake, so the message is visible.
  if (dlg.hasAttribute('open')) { openIt(); }
})();