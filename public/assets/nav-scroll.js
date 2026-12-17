// SPDX-License-Identifier: AGPL-3.0-or-later
// Turns the top bar into a floating pill once the page is scrolled.
(function () {
  var b = document.body;
  function f() { b.classList.toggle('scrolled', window.scrollY > 24); }
  f();
  window.addEventListener('scroll', f, { passive: true });
})();
