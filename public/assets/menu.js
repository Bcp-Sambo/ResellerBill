// SPDX-License-Identifier: AGPL-3.0-or-later
// Phone menu: the button opens and closes the navigation. Escape, a tap outside, or choosing a link closes it.
(function () {
  var bar = document.getElementById('topbar'), btn = document.getElementById('menu-btn');
  if (!bar || !btn) { return; }
  function set(open) { bar.classList.toggle('open', open); btn.setAttribute('aria-expanded', open ? 'true' : 'false'); }
  btn.addEventListener('click', function () { set(!bar.classList.contains('open')); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { set(false); } });
  document.addEventListener('click', function (e) { if (!bar.contains(e.target)) { set(false); } });
  window.addEventListener('resize', function () { if (window.innerWidth > 760) { set(false); } });
})();