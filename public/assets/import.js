// SPDX-License-Identifier: AGPL-3.0-or-later
// Small helpers for the import screen. The server recomputes everything, so the page still works without this.
(function () {
  var cycle = document.getElementById('bulk-cycle');
  if (cycle) {
    var update = function () {
      var key = cycle.value === 'yearly' ? 'yearly' : 'monthly';
      document.querySelectorAll('[data-monthly]').forEach(function (td) { td.textContent = td.getAttribute('data-' + key); });
    };
    cycle.addEventListener('change', update);
    update();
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
