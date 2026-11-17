(function(){
  var form = document.getElementById('yos-form');
  var btn = document.getElementById('yos-btn');
  var input = document.getElementById('yos-input');
  var contact = document.getElementById('yos-contact');
  var result = document.getElementById('yos-result');
  if (!form || !btn || !input || !result || !window.yatoonMenu) return;
  var STEPS = [['new', wp.i18n.__("Received","yatoon-menu-online-ordering")], ['preparing', wp.i18n.__("Preparing","yatoon-menu-online-ordering")], ['ready', wp.i18n.__("Ready","yatoon-menu-online-ordering")], ['done', wp.i18n.__("Picked up","yatoon-menu-online-ordering")]];
  var MESSAGES = {
    new: wp.i18n.__("Your order was received. It is awaiting restaurant acceptance.","yatoon-menu-online-ordering"),
    preparing: wp.i18n.__("Your order is being prepared.","yatoon-menu-online-ordering"),
    ready: wp.i18n.__("Your order is ready. Enjoy!","yatoon-menu-online-ordering"),
    done: wp.i18n.__("This order is complete. Thank you!","yatoon-menu-online-ordering"),
    cancelled: wp.i18n.__("This order was cancelled.","yatoon-menu-online-ordering")
  };
  var timer = null, polls = 0, busy = false;
  function esc(value) {
    var div = document.createElement('div');
    div.textContent = value == null ? '' : String(value);
    return div.innerHTML;
  }
  function label(status) {
    var s = String(status || '').replace(/[_-]+/g, ' ');
    return s.charAt(0).toUpperCase() + s.slice(1);
  }
  function showError(message) {
    result.innerHTML = '<div class="yos-error" role="alert">' + esc(message) + '</div>';
  }
  function render(o) {
    var idx = -1;
    STEPS.forEach(function (s, i) { if (s[0] === o.status) idx = i; });
    var steps = idx < 0 ? '' : '<ol class="yos-steps">' + STEPS.map(function (s, i) {
      return '<li class="' + (i < idx ? 'is-done' : (i === idx ? 'is-current' : '')) + '"><span aria-hidden="true"></span>' + esc(s[1]) + '</li>';
    }).join('') + '</ol>';
    var items = (o.items || []).map(function (it) {
      return '<li><span>' + esc(it.name) + '</span><b>&times;' + esc(it.qty) + '</b></li>';
    }).join('');
    var meta = [o.fulfillment, o.estimated_ready_at ? wp.i18n.sprintf(wp.i18n.__("Estimated ready: %s","yatoon-menu-online-ordering"), o.estimated_ready_display || o.estimated_ready_at) : (o.pickup_display || o.pickup_slot)].filter(Boolean).map(esc).join(' &middot; ');
    var courier = o.courier && o.courier.label ? '<div class="yos-courier"><strong>' + esc(o.courier.label) + '</strong>' +
      (o.courier.eta ? ' <span>' + esc(wp.i18n.sprintf(wp.i18n.__("Arrives around %s","yatoon-menu-online-ordering"), o.courier.eta)) + '</span>' : '') +
      (o.courier.tracking_url && /^https:\/\//.test(o.courier.tracking_url) ? ' <a href="' + esc(o.courier.tracking_url) + '" target="_blank" rel="noopener noreferrer">' + esc(wp.i18n.__("Track your courier","yatoon-menu-online-ordering")) + '</a>' : '') + '</div>' : '';
    result.innerHTML = '<div class="yos-card yos-state-' + esc(o.status) + '">' +
      ("<div class=\"yos-head\"><div><small>"+""+esc(wp.i18n.__("Order","yatoon-menu-online-ordering"))+""+"</small><strong>#") + esc(o.order_number) + '</strong></div><span class="yos-pill">' + esc(label(o.status)) + '</span></div>' +
      steps +
      '<p class="yos-message">' + esc(MESSAGES[o.status] || label(o.status)) + '</p>' + courier +
      (items ? '<ul class="yos-items">' + items + '</ul>' : '') +
      '<div class="yos-foot">' + (meta ? '<span>' + meta + '</span>' : '<span></span>') + '<strong>' + esc(o.total_label || o.total) + '</strong></div>' +
      '</div>';
    clearInterval(timer);
    if (o.status !== 'done' && o.status !== 'cancelled') {
      timer = setInterval(function () {
        polls++;
        if (polls > 120 || document.hidden) { return; }
        fetchStatus(false, true);
      }, 30000);
    }
  }
  // WordPress answers an expired nonce with plain text -1 (HTTP 403); read it safely.
  function readJson(r) {
    return r.text().then(function (t) {
      var s = String(t).trim();
      if (s === '-1') return -1;
      try { return JSON.parse(s); } catch (e) { return null; }
    });
  }
  function setBusy(on) {
    busy = on;
    btn.disabled = on;
    btn.textContent = on ? wp.i18n.__("Checking…","yatoon-menu-online-ordering") : wp.i18n.__("Track order","yatoon-menu-online-ordering");
  }
  function fetchStatus(isRetry, silent) {
    var order = input.value.trim().toUpperCase();
    var key = new URLSearchParams(window.location.search).get('key') || '';
    if (!order) { input.focus(); showError(wp.i18n.__("Please enter your order number.","yatoon-menu-online-ordering")); return; }
    if (busy && !silent) return;
    if (!silent) setBusy(true);
    fetch(window.yatoonMenu.ajaxurl + '?action=yatoon_order_status&nonce=' + encodeURIComponent(window.yatoonMenu.orderStatusNonce) + '&order_number=' + encodeURIComponent(order) + '&order_contact=' + encodeURIComponent(contact ? contact.value.trim() : '') + '&order_key=' + encodeURIComponent(key))
      .then(readJson)
      .then(function (res) {
        if (res === -1 && isRetry !== true) {
          return fetch(window.yatoonMenu.ajaxurl + '?action=yatoon_menu_refresh_nonce').then(readJson).then(function (n) {
            if (n && n.success && n.data && n.data.orderStatusNonce) { window.yatoonMenu.orderStatusNonce = n.data.orderStatusNonce; }
            return fetchStatus(true, silent);
          });
        }
        if (!silent) setBusy(false);
        if (!res || !res.success) {
          if (!silent) showError((res && res.data) || wp.i18n.__("Order not found.","yatoon-menu-online-ordering"));
          return;
        }
        render(res.data);
      })
      .catch(function () {
        if (!silent) { setBusy(false); showError(wp.i18n.__("Could not reach the server. Please try again.","yatoon-menu-online-ordering")); }
      });
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); polls = 0; fetchStatus(); });
  var params = new URLSearchParams(window.location.search);
  if (params.get('order')) {
    input.value = params.get('order');
    fetchStatus();
  }
})();
