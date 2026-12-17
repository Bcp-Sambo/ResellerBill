// SPDX-License-Identifier: AGPL-3.0-or-later
// Small helpers for the import screen. The server recomputes everything, so the page still works without this.
(function () {
  // Packages: typing a monthly price fills the yearly price with 12 x monthly, until you type your own yearly price.
  document.querySelectorAll('input[data-monthly-input]').forEach(function (m) {
    var row = m.closest('tr');
    var y = row && row.querySelector('input[data-yearly-input]');
    if (!y) { return; }
    y.addEventListener('input', function () { y.setAttribute('data-manual', y.value.trim() === '' ? '' : '1'); });
    m.addEventListener('input', function () {
      if (y.getAttribute('data-manual')) { return; }
      var n = parseFloat(m.value.replace(/[,\s₦]/g, ''));
      y.value = isFinite(n) && n > 0 ? String(Math.round(n * 12 * 100) / 100) : '';
    });
  });

  // Accounts: each row has its own cycle and due date.
  function rowOf(el) { return el.getAttribute('data-row'); }
  function cell(sel, row) { return document.querySelector(sel + '[data-row="' + row + '"]'); }
  function applyCycle(sel) {
    var row = rowOf(sel);
    var key = sel.value === 'monthly' ? 'monthly' : 'yearly';
    var price = cell('[data-price]', row);
    if (price) { price.textContent = price.getAttribute('data-' + key); }
    var due = cell('input[data-due]', row);
    if (due && !due.getAttribute('data-touched')) { due.value = due.getAttribute('data-due-' + key) || ''; }
  }
  document.querySelectorAll('select[data-cycle]').forEach(function (sel) {
    sel.addEventListener('change', function () { applyCycle(sel); });
  });
  document.querySelectorAll('input[data-due]').forEach(function (d) {
    d.addEventListener('input', function () { d.setAttribute('data-touched', '1'); });
  });
  var apply = document.getElementById('bulk-apply');
  if (apply) {
    apply.addEventListener('click', function () {
      var cyc = document.getElementById('bulk-cycle').value;
      var date = document.getElementById('bulk-due').value;
      document.querySelectorAll('input[name="selected[]"]:checked').forEach(function (box) {
        var tr = box.closest('tr');
        var sel = tr.querySelector('select[data-cycle]');
        var due = tr.querySelector('input[data-due]');
        if (sel && cyc) { sel.value = cyc; applyCycle(sel); }
        if (due && date) { due.value = date; due.setAttribute('data-touched', '1'); }
      });
    });
  }

  // Typing an email for an account that has none ticks its checkbox.
  document.querySelectorAll('input[data-needs-email]').forEach(function (input) {
    input.addEventListener('input', function () {
      var box = document.getElementById(input.getAttribute('data-box'));
      if (box) { box.checked = input.value.trim() !== ''; }
    });
  });
  var all = document.getElementById('select-all');
  if (all) {
    all.addEventListener('change', function () {
      document.querySelectorAll('input[name="selected[]"]').forEach(function (b) { if (!b.disabled) { b.checked = all.checked; } });
    });
  }
})();