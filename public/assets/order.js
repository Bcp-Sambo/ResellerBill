// SPDX-License-Identifier: AGPL-3.0-or-later
// Order page: keeps the price shown on each package, the summary and the pay button in step with the chosen cycle.
(function () {
  var form = document.querySelector('[data-order-form]');
  if (!form) { return; }
  var cards = form.querySelectorAll('.pkg');
  function cycle() { var c = form.querySelector('[data-cycle]:checked'); return c ? c.value : 'monthly'; }
  function update() {
    var y = cycle() === 'yearly', total = '-', name = '-';
    cards.forEach(function (card) {
      var amount = +card.getAttribute(y ? 'data-y' : 'data-m');
      var radio = card.querySelector('input[type=radio]');
      card.querySelector('[data-price]').textContent = amount > 0 ? card.getAttribute(y ? 'data-yt' : 'data-mt') : 'Not offered';
      card.querySelector('[data-unit]').textContent = amount > 0 ? (y ? ' /year' : ' /month') : '';
      radio.disabled = amount <= 0;
      if (radio.disabled && radio.checked) { radio.checked = false; }
      card.style.opacity = amount > 0 ? '' : '.55';
      card.style.borderColor = radio.checked ? 'var(--primary)' : 'var(--line)';
      if (radio.checked) { total = card.getAttribute(y ? 'data-yt' : 'data-mt'); name = card.getAttribute('data-name'); }
    });
    form.querySelector('[data-sum-name]').textContent = name;
    form.querySelector('[data-sum-cycle]').textContent = y ? 'Yearly' : 'Monthly';
    form.querySelector('[data-sum-total]').textContent = total;
    form.querySelector('[data-pay-btn]').textContent = total === '-' ? 'Pay and activate' : 'Pay ' + total + ' and activate';
  }
  form.addEventListener('change', update);
  form.addEventListener('submit', function () { var b = form.querySelector('[data-pay-btn]'); b.disabled = true; b.classList.add('is-loading'); });
  update();
})();
