// SPDX-License-Identifier: AGPL-3.0-or-later
// Domain checking: the Domains page, and the "Domain expires" column on the import screen.
(function () {
  function ask(url, csrf, names, onBatch, onDone, onFail) {
    var body = new URLSearchParams();
    body.set('_csrf', csrf);
    body.set('domains', names.join('\n'));
    fetch(url, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.error) { onFail(data.error); return; }
        onBatch(data.results);
        if (data.rest && data.rest.length) { ask(url, csrf, data.rest, onBatch, onDone, onFail); } else { onDone(); }
      })
      .catch(function () { onFail('The check could not finish. Please try again.'); });
  }

  var box = document.querySelector('[data-lookup]');
  if (box) {
    var input = document.getElementById('domains-in');
    var button = document.getElementById('check-btn');
    var status = document.getElementById('lookup-status');
    var body = document.getElementById('results-body');
    var trackAll = document.getElementById('track-all');
    var all = [];

    var cell = function (tr, text) { var td = document.createElement('td'); td.textContent = text; tr.appendChild(td); return td; };
    var row = function (res) {
      var tr = document.createElement('tr');
      cell(tr, res.domain);
      cell(tr, res.registrar || '-');
      cell(tr, res.expires || '-');
      cell(tr, res.left || '-');
      var chip = document.createElement('span');
      chip.className = 'chip ' + res.tone;
      chip.textContent = res.label;
      if (res.error) { chip.title = res.error; }
      cell(tr, '').appendChild(chip);
      var last = cell(tr, '');
      if (res.tracked) {
        last.textContent = 'Tracked';
      } else if (res.free) {
        last.textContent = 'Available';
      } else if (res.valid) {
        var form = document.getElementById('track-tpl').content.firstElementChild.cloneNode(true);
        form.querySelector('input[name="domain[]"]').value = res.domain;
        last.appendChild(form);
        if (res.expires) { // "Track all new" only adds results with a known state
          var hidden = document.createElement('input');
          hidden.type = 'hidden';
          hidden.name = 'domain[]';
          hidden.value = res.domain;
          trackAll.appendChild(hidden);
        }
      }
      body.appendChild(tr);
    };

    button.addEventListener('click', function () {
      var names = input.value.split(/[\s,;]+/).filter(Boolean);
      if (!names.length) { status.textContent = 'Enter at least one domain.'; return; }
      body.textContent = '';
      trackAll.querySelectorAll('input[name="domain[]"]').forEach(function (n) { n.remove(); });
      all = [];
      button.disabled = true;
      status.textContent = 'Checking ' + names.length + '...';
      ask(box.getAttribute('data-url'), document.getElementById('lookup-csrf').value, names, function (results) {
        document.getElementById('results').hidden = false;
        results.forEach(function (r) { all.push(r); row(r); });
        status.textContent = 'Checked ' + all.length + ' of ' + names.length + '...';
      }, function () {
        button.disabled = false;
        status.textContent = all.length + ' checked.';
      }, function (message) {
        button.disabled = false;
        status.textContent = message;
      });
    });

    document.getElementById('csv-file').addEventListener('change', function () {
      var file = this.files && this.files[0];
      if (!file) { return; }
      var reader = new FileReader();
      reader.onload = function () {
        input.value = String(reader.result).split(/\r?\n/).map(function (line) {
          return line.split(/[,;]/)[0].replace(/^["']|["']$/g, '').trim();
        }).filter(function (v) { return v.indexOf('.') > 0; }).join('\n');
      };
      reader.readAsText(file);
    });

    document.getElementById('export-results').addEventListener('click', function () {
      var safe = function (v) {
        v = String(v || '');
        if (/^[=+\-@\t\r]/.test(v)) { v = "'" + v; } // never let a spreadsheet run it as a formula
        return '"' + v.replace(/"/g, '""') + '"';
      };
      var lines = ['domain,registrar,expires,time_left,status'].concat(all.map(function (r) {
        return [r.domain, r.registrar, r.expires, r.left, r.label].map(safe).join(',');
      }));
      var a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob([lines.join('\r\n')], { type: 'text/csv' }));
      a.download = 'domain-check.csv';
      document.body.appendChild(a);
      a.click();
      a.remove();
    });
  }

  // Import screen: fill in each account's expiry date after the page shows. Failures never block the import.
  var table = document.querySelector('[data-expiry-url]');
  if (table) {
    var cells = Array.prototype.slice.call(table.querySelectorAll('td[data-domain]'));
    var csrf = table.closest('form').querySelector('input[name="_csrf"]').value;
    var next = function () {
      var chunk = cells.splice(0, 100);
      if (!chunk.length) { return; }
      var byName = {};
      chunk.forEach(function (td) { var n = td.getAttribute('data-domain'); (byName[n] = byName[n] || []).push(td); });
      var show = function (name, text) { (byName[name] || []).forEach(function (td) { td.textContent = text; td.classList.toggle('muted', text === 'Not found'); }); };
      ask(table.getAttribute('data-expiry-url'), csrf, Object.keys(byName), function (results) {
        results.forEach(function (r) { show(r.input, r.expires || 'Not found'); });
      }, next, function () { chunk.concat(cells).forEach(function (td) { td.textContent = 'Not found'; td.classList.add('muted'); }); });
    };
    next();
  }
})();
