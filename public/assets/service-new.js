// SPDX-License-Identifier: AGPL-3.0-or-later
// Add-service form: shows the chosen package's price for the chosen cycle as the placeholder of the price box.
(function () {
  var form = document.querySelector('[data-service-form]');
  if (!form) { return; }
  var pkg = form.querySelector('select[name=package_id]'), price = form.querySelector('input[name=price]');
  function update() {
    var o = pkg.options[pkg.selectedIndex], c = form.querySelector('[data-cycle]:checked');
    var v = o && o.value ? o.getAttribute(c && c.value === 'yearly' ? 'data-y' : 'data-m') : '';
    price.placeholder = v && v !== '0' ? 'Package price: ' + v : 'Package price';
  }
  form.addEventListener('change', update);
  update();
})();
