/* Yatoon sidebar quick search: jump to a page by name or keyword, or search dishes. */
(function () {
  'use strict';
  function init() {
    var box = document.querySelector('.ys-search');
    if (!box) { return; }
    var input = box.querySelector('input'), list = box.querySelector('.ys-search-results'), targets = [], focused = -1;
    try { targets = JSON.parse(box.getAttribute('data-targets') || '[]'); } catch (e) { targets = []; }
    var dishUrl = box.getAttribute('data-dishes-url') || '', dishLabel = box.getAttribute('data-dish-label') || 'Find dish';
    function links() { return list.querySelectorAll('a'); }
    function setFocus(i) {
      var a = links(); if (!a.length) { focused = -1; return; }
      focused = (i + a.length) % a.length;
      for (var n = 0; n < a.length; n++) { a[n].classList.toggle('is-focused', n === focused); }
    }
    function close() { list.hidden = true; list.innerHTML = ''; input.setAttribute('aria-expanded', 'false'); focused = -1; }
    function item(label, url, cls) {
      var li = document.createElement('li'), a = document.createElement('a');
      li.setAttribute('role', 'option'); if (cls) { li.className = cls; }
      a.href = url; a.textContent = label; li.appendChild(a); list.appendChild(li);
    }
    function render() {
      var q = input.value.trim().toLowerCase();
      list.innerHTML = '';
      if (!q) { close(); return; }
      var words = q.split(/\s+/), shown = 0;
      targets.forEach(function (t) {
        if (shown >= 7) { return; }
        for (var i = 0; i < words.length; i++) { if (t.k.indexOf(words[i]) === -1) { return; } }
        item(t.l, t.u); shown++;
      });
      if (dishUrl) { item(dishLabel + ' “' + input.value.trim() + '”', dishUrl + encodeURIComponent(input.value.trim()), 'ys-search-dish'); }
      if (!list.children.length) { var e = document.createElement('li'); e.className = 'ys-search-empty'; e.textContent = '—'; list.appendChild(e); }
      list.hidden = false; input.setAttribute('aria-expanded', 'true'); setFocus(0);
    }
    input.addEventListener('input', render);
    input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); setFocus(focused + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); setFocus(focused - 1); }
      else if (e.key === 'Escape') { input.value = ''; close(); }
      else if (e.key === 'Enter') { var a = links(); if (a[focused]) { e.preventDefault(); window.location.href = a[focused].href; } }
    });
    document.addEventListener('click', function (e) { if (!box.contains(e.target)) { close(); } });
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
}());
