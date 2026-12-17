// SPDX-License-Identifier: AGPL-3.0-or-later
// Order status page: asks the server every 3 seconds and reloads when the order moves on.
(function () {
  var box = document.querySelector('[data-status-url]');
  if (!box) { return; }
  var current = box.getAttribute('data-status'), url = box.getAttribute('data-status-url');
  if (current === 'complete') { return; }
  var timer = setInterval(function () {
    fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (d && d.status !== current) { clearInterval(timer); location.reload(); }
      })
      .catch(function () {});
  }, 3000);
})();
