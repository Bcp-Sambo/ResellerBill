// SPDX-License-Identifier: AGPL-3.0-or-later
// Search-as-you-type for long <select> lists (clients, packages, services). The real <select> stays in the page and
// keeps the chosen value, so forms, validation and other scripts work as before. Add data-search to a select.
(function () {
  var uid = 0;

  function enhance(sel) {
    if (sel.getAttribute('data-enhanced')) { return; }
    sel.setAttribute('data-enhanced', '1');
    var id = 'combo-' + (++uid);
    var wrap = document.createElement('div');
    wrap.className = 'combo';
    var input = document.createElement('input');
    input.type = 'text';
    input.className = 'field';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', id);
    input.setAttribute('aria-label', sel.getAttribute('aria-label') || (sel.id && document.querySelector('label[for="' + sel.id + '"]') ? document.querySelector('label[for="' + sel.id + '"]').textContent : 'Search'));
    input.autocomplete = 'off';
    input.autocapitalize = 'none';
    if (sel.style.cssText) { input.style.cssText = sel.style.cssText; }
    var list = document.createElement('ul');
    list.className = 'combo-list';
    list.id = id;
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(input);
    wrap.appendChild(list);
    wrap.appendChild(sel);
    sel.classList.add('combo-native');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');

    var placeholder = sel.options.length && sel.options[0].value === '' ? sel.options[0].textContent : 'Search...';
    input.placeholder = placeholder;
    var active = -1, shown = [];

    function items() {
      var out = [];
      Array.prototype.forEach.call(sel.options, function (o) {
        if (o.value === '' || o.disabled) { return; }
        var g = o.parentNode && o.parentNode.tagName === 'OPTGROUP' ? o.parentNode.label : '';
        out.push({ opt: o, text: o.textContent, group: g });
      });
      return out;
    }
    function syncText() {
      var o = sel.options[sel.selectedIndex];
      input.value = o && o.value !== '' ? o.textContent : '';
    }
    function close() { list.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; }
    function render(filter) {
      var words = filter.toLowerCase().split(/\s+/).filter(Boolean);
      list.textContent = '';
      shown = items().filter(function (it) {
        var hay = (it.text + ' ' + it.group).toLowerCase();
        return words.every(function (w) { return hay.indexOf(w) !== -1; });
      }).slice(0, 60);
      var lastGroup = null;
      shown.forEach(function (it, i) {
        if (it.group && it.group !== lastGroup) {
          var h = document.createElement('li'); h.className = 'combo-group'; h.setAttribute('role', 'presentation'); h.textContent = it.group; list.appendChild(h);
        }
        lastGroup = it.group;
        var li = document.createElement('li');
        li.setAttribute('role', 'option');
        li.id = id + '-' + i;
        li.textContent = it.text;
        li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(i); });
        list.appendChild(li);
      });
      if (!shown.length) {
        var none = document.createElement('li'); none.className = 'combo-empty'; none.textContent = 'No match'; list.appendChild(none);
      }
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      active = -1;
    }
    function mark(i) {
      var opts = list.querySelectorAll('[role=option]');
      opts.forEach(function (o) { o.classList.remove('on'); });
      if (i >= 0 && opts[i]) { opts[i].classList.add('on'); opts[i].scrollIntoView({ block: 'nearest' }); input.setAttribute('aria-activedescendant', opts[i].id); }
      active = i;
    }
    function pick(i) {
      var it = shown[i];
      if (!it) { return; }
      sel.value = it.opt.value;
      syncText();
      close();
      sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
    input.addEventListener('focus', function () { input.select(); render(''); });
    input.addEventListener('input', function () {
      if (sel.value !== '') { sel.value = ''; sel.dispatchEvent(new Event('change', { bubbles: true })); }
      render(input.value);
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); if (list.hidden) { render(input.value); } mark(Math.min(active + 1, shown.length - 1)); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); mark(Math.max(active - 1, 0)); }
      else if (e.key === 'Enter') { if (!list.hidden && shown.length) { e.preventDefault(); pick(active >= 0 ? active : 0); } }
      else if (e.key === 'Escape') { if (!list.hidden) { e.stopPropagation(); e.preventDefault(); } close(); syncText(); }
    });
    input.addEventListener('blur', function () { close(); syncText(); });
    // A form reset or a script changing the select updates the visible text.
    sel.addEventListener('change', syncText);
    if (sel.required) { input.required = false; }
    syncText();
  }

  function init(root) { (root || document).querySelectorAll('select[data-search]').forEach(enhance); }
  window.RBCombo = { init: init, enhance: enhance };
  init(document);
})();
