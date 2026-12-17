// SPDX-License-Identifier: AGPL-3.0-or-later
// Service page: picking an add-on shows its catalog price in the price box, which can still be changed for this customer.
(function () {
  var form = document.querySelector('[data-addon-add]');
  if (!form) { return; }
  var sel = form.querySelector('select'), price = form.querySelector('input[name=price]');
  sel.addEventListener('change', function () {
    var o = sel.options[sel.selectedIndex];
    price.value = o && o.getAttribute('data-price') ? o.getAttribute('data-price') : '';
  });
})();