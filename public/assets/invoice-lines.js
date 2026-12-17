// SPDX-License-Identifier: AGPL-3.0-or-later
// Invoice form: choosing a package fills the line, and "Add another line" reveals the spare rows.
(function () {
  document.querySelectorAll('select[data-pkg]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var opt = sel.options[sel.selectedIndex];
      if (!opt || !opt.getAttribute('data-desc')) { return; }
      var box = sel.closest('.line');
      box.querySelector('input[name="desc[]"]').value = opt.getAttribute('data-desc');
      box.querySelector('input[name="amount[]"]').value = opt.getAttribute('data-amount');
      var qty = box.querySelector('input[name="qty[]"]');
      if (!qty.value) { qty.value = '1'; }
    });
  });
  var add = document.getElementById('add-line');
  if (add) {
    var spare = function () { return Array.prototype.slice.call(document.querySelectorAll('.line[hidden]')); };
    if (spare().length) { add.hidden = false; }
    add.addEventListener('click', function () {
      var next = spare()[0];
      if (next) { next.hidden = false; next.querySelector('input[name="desc[]"]').focus(); }
      if (!spare().length) { add.hidden = true; }
    });
  }
})();