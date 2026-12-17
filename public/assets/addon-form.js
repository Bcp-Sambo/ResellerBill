// SPDX-License-Identifier: AGPL-3.0-or-later
// Add-on form: show the price boxes that match the chosen payment type.
(function () {
  var form = document.querySelector('[data-addon-form]');
  if (!form) { return; }
  function sync() {
    var c = form.querySelector('[data-billing]:checked');
    var kind = c ? c.value : 'recurring';
    form.querySelectorAll('[data-prices]').forEach(function (box) { box.hidden = box.getAttribute('data-prices') !== kind; });
  }
  form.addEventListener('change', sync);
  sync();
})();
