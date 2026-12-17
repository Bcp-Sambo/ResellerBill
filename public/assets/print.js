// SPDX-License-Identifier: AGPL-3.0-or-later
document.addEventListener('click', function (e) {
  if (e.target.closest('[data-print]')) { window.print(); }
});
