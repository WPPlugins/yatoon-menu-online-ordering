(function(){
  var form = document.getElementById('yr-form');
  var btn = document.getElementById('yr-submit');
  var statusBox = document.getElementById('yr-status');
  if (!form || !btn || !window.yatoonMenu || !window.jQuery) return;
  function val(id) { var el = document.getElementById(id); return el ? String(el.value || '').trim() : ''; }
  function say(message, ok) {
    statusBox.className = 'yr-status ' + (ok ? 'is-ok' : 'is-error');
    statusBox.textContent = message;
  }
  function done() { btn.disabled = false; btn.textContent = wp.i18n.__("Request reservation","yatoon-menu-online-ordering"); }

  /* Grey out times that are full or already past so guests never pick a slot we cannot give them. */
  var timeSelect = document.getElementById('yr-time'), slotRequest = 0;
  function refreshSlots() {
    var date = val('yr-date');
    if (!timeSelect || !date) { return; }
    var ticket = ++slotRequest;
    window.jQuery.post(window.yatoonMenu.ajaxurl, {
      action: 'yatoon_reservation_slots',
      nonce: window.yatoonMenu.nonce,
      reservation_date: date,
      party_size: val('yr-party') || 1,
      location_key: val('yr-location')
    }).done(function (res) {
      if (ticket !== slotRequest || !res || !res.success) { return; }
      var open = {}, firstOpen = null;
      res.data.slots.forEach(function (slot) { open[slot.time] = slot.available; });
      Array.prototype.forEach.call(timeSelect.options, function (option) {
        var base = option.getAttribute('data-label') || option.textContent;
        option.setAttribute('data-label', base);
        var ok = open[option.value] !== false;
        option.disabled = !ok;
        option.textContent = ok ? base : base + ' — ' + wp.i18n.__("unavailable","yatoon-menu-online-ordering");
        if (ok && firstOpen === null) { firstOpen = option.value; }
      });
      var chosen = timeSelect.options[timeSelect.selectedIndex];
      if (!chosen || chosen.disabled) { timeSelect.value = firstOpen === null ? '' : firstOpen; }
      if (firstOpen === null) { say(wp.i18n.__("No times are available on that date for your party. Please try another date or call us.","yatoon-menu-online-ordering"), false); statusBox.className = 'yr-status is-error'; }
      else if (statusBox.classList.contains('is-error')) { statusBox.textContent = ''; statusBox.className = 'yr-status'; }
    });
  }
  ['yr-date', 'yr-party', 'yr-location'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) { el.addEventListener('change', refreshSlots); }
  });
  function send(retried) {
    var data = {
      action: 'yatoon_submit_reservation',
      nonce: window.yatoonMenu.nonce,
      customer_name: val('yr-name'),
      customer_phone: val('yr-phone'),
      customer_email: val('yr-email'),
      party_size: val('yr-party'),
      reservation_date: val('yr-date'),
      reservation_time: val('yr-time'),
      location_key: val('yr-location'),
      notes: val('yr-notes')
    };
    window.jQuery.post(window.yatoonMenu.ajaxurl, data).done(function (res) {
      done();
      if (res && res.success) {
        /* translators: %s: reservation number. */
        say(wp.i18n.sprintf(wp.i18n.__("Request sent. Your reservation number is %s. We will confirm shortly.","yatoon-menu-online-ordering"), res.data.reservation_number), true);
        if (res.data.manage_url) { var link = document.createElement('a'); link.href = res.data.manage_url; link.textContent = wp.i18n.__('Manage reservation','yatoon-menu-online-ordering'); link.rel = 'noreferrer'; statusBox.appendChild(document.createElement('br')); statusBox.appendChild(link); }
        ['yr-name', 'yr-phone', 'yr-email', 'yr-date', 'yr-notes'].forEach(function (id) { var el = document.getElementById(id); if (el) el.value = ''; });
        slotRequest++;
      } else {
        say((res && typeof res.data === 'string' && res.data) || wp.i18n.__("Could not send the request. Please try again.","yatoon-menu-online-ordering"), false);
      }
    }).fail(function (xhr) {
      // An expired nonce on a cached page comes back as plain -1 (HTTP 403): refresh it and retry once.
      if (!retried && xhr && xhr.status === 403 && String(xhr.responseText || '').trim() === '-1') {
        window.jQuery.get(window.yatoonMenu.ajaxurl, { action: 'yatoon_menu_refresh_nonce' }).done(function (n) {
          if (n && n.success && n.data && n.data.nonce) { window.yatoonMenu.nonce = n.data.nonce; }
          send(true);
        }).fail(function () { done(); say(wp.i18n.__("Could not send the request. Please try again.","yatoon-menu-online-ordering"), false); });
        return;
      }
      done();
      say(wp.i18n.__("Could not send the request. Please try again.","yatoon-menu-online-ordering"), false);
    });
  }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    statusBox.textContent = '';
    statusBox.className = 'yr-status';
    if (typeof form.reportValidity === 'function' && !form.reportValidity()) { return; }
    btn.disabled = true;
    btn.textContent = wp.i18n.__("Sending…","yatoon-menu-online-ordering");
    send(false);
  });
})();
