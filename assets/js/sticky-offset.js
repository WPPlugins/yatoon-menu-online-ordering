/* Keeps the sticky category bar and order summary below any header the theme pins to the top of the page. */
(function () {
	'use strict';
	var root = document.documentElement, last = -1, queued = false;
	function pinnedBottom() {
		var wrap = document.getElementById('yatoon-wrap');
		if (!wrap || !document.elementsFromPoint) { return 0; }
		var xs = [0.15, 0.5, 0.85], bottom = 0, vh = window.innerHeight || 800;
		xs.forEach(function (f) {
			var stack = document.elementsFromPoint(Math.round(window.innerWidth * f), 3);
			stack.forEach(function (el) {
				if (wrap.contains(el) || el.closest('#yatoon-app')) { return; }
				for (var n = el; n && n !== document.body && n !== root; n = n.parentElement) {
					var pos = window.getComputedStyle(n).position;
					if (pos === 'fixed' || pos === 'sticky') {
						var r = n.getBoundingClientRect();
						if (r.top <= 3 && r.height > 0 && r.height < vh * 0.4) { bottom = Math.max(bottom, Math.ceil(r.bottom)); }
						break;
					}
				}
			});
		});
		return bottom;
	}
	// A long order must show every line: when the summary card is taller than the screen it scrolls with the page instead of sticking.
	function fitOrder(px) {
		var wrap = document.getElementById('yatoon-wrap'), inner = wrap && wrap.querySelector(':scope > .yatoon-desktop-order .yatoon-desktop-order-inner');
		if (!inner) { return; }
		var h = inner.offsetHeight, tall = h > (window.innerHeight || 800) - px - 40;
		wrap.classList.toggle('yatoon-order-tall', tall);
		if (tall) { wrap.style.setProperty('--yt-order-h', (h + 48) + 'px'); } else { wrap.style.removeProperty('--yt-order-h'); }
	}
	function apply() {
		queued = false;
		var px = pinnedBottom();
		if (px !== last) { last = px; root.style.setProperty('--yt-sticky-top', px + 'px'); }
		fitOrder(px);
	}
	function queue() { if (!queued) { queued = true; window.requestAnimationFrame(apply); } }
	window.addEventListener('scroll', queue, { passive: true });
	window.addEventListener('resize', queue);
	window.addEventListener('load', function () { queue(); setTimeout(queue, 600); });
	if (window.MutationObserver) {
		var watch = function () {
			var w = document.getElementById('yatoon-wrap');
			if (w) { new MutationObserver(queue).observe(w, { childList: true, subtree: true }); }
		};
		if (document.readyState !== 'loading') { watch(); } else { document.addEventListener('DOMContentLoaded', watch); }
	}
	if (document.readyState !== 'loading') { queue(); } else { document.addEventListener('DOMContentLoaded', queue); }
})();
