// SPDX-License-Identifier: AGPL-3.0-or-later
// Animated "Test connection" buttons (installer and Settings). A form marked data-test-form is checked in the
// background and shows a spinner, then a tick or a cross. In the installer (a [data-status] box inside the form)
// it moves on by itself once the test passes; in Settings (shared box) it just reports. Without JavaScript the
// forms still work as plain page submissions.
(function () {
  var ICONS =
    '<svg class="spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M12 3a9 9 0 1 0 9 9" opacity=".9"/><path d="M12 3a9 9 0 0 1 9 9" opacity=".25"/></svg>' +
    '<svg class="tick" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" opacity=".35"/><path d="M7.5 12.5l3 3 6-7"/></svg>' +
    '<svg class="cross" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" opacity=".35"/><path d="M8.5 8.5l7 7M15.5 8.5l-7 7"/></svg>';

  document.querySelectorAll('form[data-test-form]').forEach(function (form) {
    var inline = form.querySelector('[data-status]');
    var box = inline || document.querySelector('[data-status-shared]');
    var btn = form.querySelector('[data-test]');
    var busy = false;

    function show(kind, text) {
      box.hidden = false;
      box.className = 'status ' + kind;
      box.innerHTML = '<span class="icon">' + ICONS + '</span><span class="msg"></span>';
      box.querySelector('.msg').textContent = text;
    }

    form.addEventListener('submit', function (ev) {
      // "Skip for now" and similar buttons must not be tested.
      if (ev.submitter && !ev.submitter.hasAttribute('data-test')) { return; }
      if (!box) { return; }
      if (form.dataset.verified === '1') { return; }
      ev.preventDefault();
      if (busy) { return; }
      busy = true;
      btn.classList.add('is-loading');
      show('testing', 'Testing connection...');
      var data = new FormData(form);
      data.append('ajax', '1');
      var started = Date.now();
      fetch(form.getAttribute('action'), { method: 'POST', body: data, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .catch(function () { return { ok: false, message: 'Could not reach the installer. Check your connection and try again.' }; })
        .then(function (res) {
          // Keep the spinner visible long enough to read, even when the check is instant.
          var wait = Math.max(0, 600 - (Date.now() - started));
          setTimeout(function () {
            btn.classList.remove('is-loading');
            busy = false;
            if (res.ok) {
              show('success', res.message);
              if (inline) {
                btn.disabled = true;
                setTimeout(function () { form.dataset.verified = '1'; btn.disabled = false; form.requestSubmit(btn); }, 1100);
              }
            } else {
              show('error', res.message);
            }
          }, wait);
        });
    });
    // Editing any field after a failed test clears the message.
    form.addEventListener('input', function () { if (!busy && box.classList.contains('error')) { box.hidden = true; } });
  });
})();
