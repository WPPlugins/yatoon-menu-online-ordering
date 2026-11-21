(function () {
  'use strict';
  function init() {
    var wrap = document.querySelector('#yatoon-wrap.yatoon-menu-only');
    if (!wrap) return;
    var nav = wrap.querySelector('#yatoon-cat-nav');
    var strip = wrap.querySelector('#yatoon-cat-nav-inner');
    var mobile = wrap.querySelector('#yatoon-mobile-cat-strip');
    var button = wrap.querySelector('#yatoon-cat-more');
    if (!nav || !strip || !button || !mobile) return;
    var expanded = false, timer;
    var hint = document.createElement('span');
    hint.className = 'yatoon-cat-scroll-hint';
    hint.setAttribute('aria-hidden', 'true');
    hint.textContent = '\u203a';
    nav.appendChild(hint);
    function updateHint() {
      var pills = Array.prototype.filter.call(mobile.children, function (item) { return item.offsetWidth > 0; });
      var last = pills[pills.length - 1];
      var box = mobile.getBoundingClientRect();
      var rtl = getComputedStyle(mobile).direction === 'rtl';
      var bounds = last && last.getBoundingClientRect();
      nav.classList.toggle('yatoon-cat-has-overflow', !!bounds && (rtl ? bounds.left < box.left - 2 : bounds.right > box.right + 2));
    }
    function layout() {
      var tabs = Array.prototype.slice.call(strip.querySelectorAll('.yatoon-cat-tab'));
      tabs.forEach(function (tab) { tab.classList.remove('yatoon-cat-extra'); });
      if (!window.matchMedia('(min-width: 783px)').matches || !strip.getClientRects().length) {
        button.hidden = true;
        updateHint();
        return;
      }
      var rows = [], extra = [];
      tabs.forEach(function (tab) {
        if (!tab.getClientRects().length) return;
        var top = tab.offsetTop;
        if (!rows.some(function (row) { return Math.abs(row - top) < 3; })) rows.push(top);
        if (rows.length > 2) extra.push(tab);
      });
      button.hidden = extra.length === 0;
      if (!extra.length) expanded = false;
      if (!expanded) extra.forEach(function (tab) { tab.classList.add('yatoon-cat-extra'); });
      button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      button.textContent = expanded ? button.dataset.less : button.dataset.more;
      updateHint();
    }
    function schedule() { clearTimeout(timer); timer = setTimeout(layout, 60); }
    button.addEventListener('click', function () { expanded = !expanded; layout(); });
    mobile.addEventListener('scroll', updateHint, { passive: true });
    window.addEventListener('resize', schedule);
    if (window.MutationObserver) new MutationObserver(schedule).observe(strip, { subtree: true, attributes: true, attributeFilter: ['style'] });
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(schedule);
    layout();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
}());
