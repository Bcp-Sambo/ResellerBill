// SPDX-License-Identifier: AGPL-3.0-or-later
// Order page: keeps the price shown on each package and extra, the summary and the pay button in step with the chosen cycle.
// The server works out the real prices; this only shows them.
(function () {
  var form = document.querySelector('[data-order-form]');
  if (!form) { return; }
  var cards = form.querySelectorAll('.pkg');
  var addons = form.querySelectorAll('.addon');
  function cycle() { var c = form.querySelector('[data-cycle]:checked'); return c ? c.value : 'monthly'; }
  function money(kobo) {
    var n = kobo / 100;
    return '\u20A6' + (n % 1 === 0 ? n.toLocaleString('en-NG') : n.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
  }
  function update() {
    var y = cycle() === 'yearly', total = 0, name = '-', haveOne = false;
    cards.forEach(function (card) {
      var amount = +card.getAttribute(y ? 'data-y' : 'data-m');
      var radio = card.querySelector('input[type=radio]');
      card.querySelector('[data-price]').textContent = amount > 0 ? card.getAttribute(y ? 'data-yt' : 'data-mt') : 'Not offered';
      card.querySelector('[data-unit]').textContent = amount > 0 ? (y ? ' /year' : ' /month') : '';
      radio.disabled = amount <= 0;
      if (radio.disabled && radio.checked) { radio.checked = false; }
      card.style.opacity = amount > 0 ? '' : '.55';
      card.style.borderColor = radio.checked ? 'var(--primary)' : 'var(--line)';
      if (radio.checked) { total += amount; name = card.getAttribute('data-name'); haveOne = true; }
    });
    var extras = form.querySelector('[data-sum-extras]');
    if (extras) { extras.textContent = ''; }
    var any = false;
    addons.forEach(function (a) {
      var once = +a.getAttribute('data-once') > 0;
      var amount = once ? +a.getAttribute('data-once') : +a.getAttribute(y ? 'data-y' : 'data-m');
      var box = a.querySelector('input');
      var ok = amount > 0;
      box.disabled = !ok;
      if (!ok && box.checked) { box.checked = false; }
      a.style.opacity = ok ? '' : '.55';
      a.querySelector('[data-addon-price]').textContent = ok ? money(amount) : 'Not offered';
      a.querySelector('[data-addon-unit]').textContent = ok ? (once ? 'one-time' : (y ? 'per year' : 'per month')) : 'with this cycle';
      if (ok && box.checked) {
        total += amount; any = true;
        var row = document.createElement('div');
        row.style.cssText = 'display:flex;justify-content:space-between;gap:12px';
        var l = document.createElement('span'); l.style.color = 'var(--muted)'; l.textContent = a.getAttribute('data-name');
        var r = document.createElement('b'); r.style.fontWeight = '500'; r.textContent = money(amount);
        row.appendChild(l); row.appendChild(r); extras.appendChild(row);
      }
    });
    if (extras) { extras.hidden = !any; }
    var vat = +form.getAttribute('data-vat') || 0, vatRow = form.querySelector('[data-sum-vat]');
    var vatKobo = haveOne && vat > 0 ? Math.round(total * vat / 100) : 0;
    if (vatRow) {
      vatRow.hidden = vatKobo <= 0;
      if (vatKobo > 0) { form.querySelector('[data-vat-label]').textContent = 'VAT ' + vat + '%'; form.querySelector('[data-vat-amount]').textContent = money(vatKobo); }
    }
    total += vatKobo;
    var shown = haveOne ? money(total) : '-';
    form.querySelector('[data-sum-name]').textContent = name;
    form.querySelector('[data-sum-cycle]').textContent = y ? 'Yearly' : 'Monthly';
    form.querySelector('[data-sum-total]').textContent = shown;
    form.querySelector('[data-pay-btn]').textContent = shown === '-' ? 'Pay and activate' : 'Pay ' + shown + ' and activate';
  }
  form.addEventListener('change', update);
  form.addEventListener('submit', function () { var b = form.querySelector('[data-pay-btn]'); b.disabled = true; b.classList.add('is-loading'); });
  update();
})();