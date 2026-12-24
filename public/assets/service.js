// SPDX-License-Identifier: AGPL-3.0-or-later
// Service page: copy buttons and the cPanel password helpers. Nothing typed here leaves the page except by the form.
(function () {
  if (navigator.clipboard) {
    document.querySelectorAll('[data-copy]').forEach(function (b) {
      b.hidden = false;
      b.addEventListener('click', function () {
        navigator.clipboard.writeText(b.getAttribute('data-copy')).then(function () {
          b.textContent = 'Copied';
          setTimeout(function () { b.textContent = 'Copy'; }, 1500);
        });
      });
    });
  }
  var pw = document.getElementById('np');
  if (!pw) { return; }
  var confirm = document.getElementById('cp');
  var meter = document.getElementById('pw-meter');
  var show = document.getElementById('pw-show');
  var make = document.getElementById('pw-make');
  function rate() {
    var v = pw.value;
    var kinds = [/[a-z]/, /[A-Z]/, /\d/, /[^A-Za-z0-9]/].filter(function (re) { return re.test(v); }).length;
    var word = v.length < 12 ? 'too short' : (kinds < 3 ? 'fair. Add numbers and symbols' : (v.length >= 16 ? 'strong' : 'good'));
    meter.textContent = v ? 'Strength: ' + word + ' (' + v.length + ' characters)' : 'At least 12 characters, with a mix of letters, numbers and symbols.';
  }
  function reveal(on) {
    pw.type = confirm.type = on ? 'text' : 'password';
    show.textContent = on ? 'Hide' : 'Show';
  }
  pw.addEventListener('input', rate);
  show.hidden = false;
  show.addEventListener('click', function () { reveal(pw.type === 'password'); });
  make.hidden = false;
  make.addEventListener('click', function () {
    var set = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#$%^*-_=+';
    var out = '';
    var limit = 256 - (256 % set.length); // no character is more likely than another
    var buf = new Uint8Array(1);
    while (out.length < 18) {
      crypto.getRandomValues(buf);
      if (buf[0] < limit) { out += set[buf[0] % set.length]; }
    }
    pw.value = confirm.value = out;
    reveal(true);
    rate();
  });
})();
