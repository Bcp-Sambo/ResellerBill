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