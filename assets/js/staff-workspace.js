(function ($) {
  'use strict';
  var root = document.getElementById('yatoon-staff-orders');
  if (!root || !window.yatoonStaff) return;
  var cfg = window.yatoonStaff, $root = $(root), $filters = $root.find('.ys-filters');
  var selected = Number(root.getAttribute('data-selected')) || 0;
  var request = null, serial = 0, mutating = false, dirty = false, searchTimer = null, lastSync = 0;
  var t = function (s) { return wp.i18n.__(s, 'yatoon-menu-online-ordering'); };

  function feedback(message, error) {
    $root.find('.ys-feedback').text(message || '').toggleClass('is-error', !!error).attr('role', error ? 'alert' : 'status');
  }
  function connection(ok, message) {
    $root.find('.ys-sync').toggleClass('is-stale', !ok);
    $root.find('.ys-sync-text').text(message);
  }
  function data() {
    var values = {};
    $filters.serializeArray().forEach(function (field) { values[field.name] = field.value; });
    values.order_id = selected;
    return values;
  }
  function remember() {
    if (!window.history || !window.history.replaceState) return;
    var url = new URL(window.location.href), values = data();
    ['page', 'q', 'view', 'date_from', 'date_to', 'location', 'paged', 'layout', 'order_id'].forEach(function (key) {
      if (values[key] && !(key === 'paged' && String(values[key]) === '1')) url.searchParams.set(key, values[key]);
      else url.searchParams.delete(key);
    });
    window.history.replaceState(null, '', url.toString());
  }
  function refreshNonce() {
    return $.ajax({url:cfg.url, type:'POST', dataType:'json', timeout:10000, data:{action:'yatoon_menu_refresh_nonce'}}).then(function (res) {
      if (!res || !res.success || !res.data || !res.data.adminNonce) throw new Error(t('Sign in again to restore order updates.'));
      cfg.nonce = res.data.adminNonce;
      if (window.yatoonWorkflow) window.yatoonWorkflow.nonce = cfg.nonce;
      if (window.yatoonAdmin) window.yatoonAdmin.nonce = cfg.nonce;
    });
  }
  function render(parts, options) {
    if (!parts || !parts.filters || typeof parts.list !== 'string' || typeof parts.detail !== 'string' || !parts.server_time) throw new Error(t('The server returned an incomplete order update.'));
    ['metrics', 'list', 'pagination'].forEach(function (name) {
      $root.find('[data-ys-fragment="' + name + '"]').html(parts[name]);
    });
    var detail = $root.find('[data-ys-fragment="detail"]')[0];
    // Never discard a cancellation note or payment checkbox while staff are editing.
    var editing = detail.contains(document.activeElement) && /INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName);
    if (options.forceDetail || (!dirty && !editing)) {
      if (detail.innerHTML !== parts.detail) detail.innerHTML = parts.detail;
      dirty = false;
    }
    selected = Number(parts.selected) || 0;
    Object.keys(parts.filters).forEach(function (key) { $filters.find('[name="' + key + '"]').val(parts.filters[key]); });
    $root.find('[data-ys-attention]').text(parts.attention);
    $root.find('[data-ys-layout]').each(function () {
      var active = this.getAttribute('data-ys-layout') === parts.filters.layout;
      $(this).toggleClass('is-active', active).attr('aria-pressed', String(active));
    });
    lastSync = Date.now();
    connection(true, t('Updated') + ' ' + new Date(lastSync).toLocaleTimeString());
    if (options.remember) remember();
    if (options.focusDetail) {
      var heading = detail.querySelector('h2');
      if (heading) { heading.setAttribute('tabindex', '-1'); heading.focus({preventScroll:true}); }
      if (window.matchMedia('(max-width:960px)').matches) detail.scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion:reduce)').matches?'auto':'smooth',block:'start'});
    }
  }
  function load(options) {
    options = options || {};
    if (mutating || (options.background && (request || document.hidden))) return;
    if (!navigator.onLine) { connection(false, t('Offline — orders may be out of date.')); return; }
    if (request) request.abort();
    var ticket = ++serial;
    var payload = $.extend({}, data(), {action:'yatoon_staff_orders',nonce:cfg.nonce});
    if (!options.background) connection(true, t('Updating orders…'));
    $root.find('.ys-results').attr('aria-busy','true');
    request = $.ajax({url:cfg.url,type:'POST',dataType:'json',timeout:15000,data:payload})
      .done(function (res) {
        if (ticket !== serial) return;
        if (!res || !res.success) { connection(false,t('Updates failed — showing the last loaded orders.')); if (!options.background) feedback((res && res.data) || t('Orders could not be loaded. Please retry.'),true); return; }
        try { render(res.data,options); } catch (error) { connection(false,t('Updates failed — showing the last loaded orders.')); feedback(error.message,true); }
      })
      .fail(function (xhr,status) {
        if (ticket !== serial || status === 'abort') return;
        connection(false,t('Updates failed — showing the last loaded orders.'));
        if ((xhr.status === 401 || xhr.status === 403) && !options.retried) {
          refreshNonce().then(function () { load($.extend({},options,{retried:true})); },function () { feedback(t('Sign in again to restore order updates.'),true); });
        } else if (!options.background) feedback(t('Could not reach the server. Your orders have been kept. Please retry.'),true);
      })
      .always(function () { if (ticket === serial) { request=null; $root.find('.ys-results').attr('aria-busy','false'); } });
  }
  function mutate(payload, message, $form) {
    if (mutating) return;
    mutating = true;
    if (request) { ++serial; request.abort(); request=null; }
    var $buttons = $root.find('.ys-action-form button, [data-ys-review]').prop('disabled',true);
    feedback(t('Saving order…'),false);
    $.ajax({url:cfg.url,type:'POST',dataType:'json',timeout:20000,data:$.extend({},payload,{nonce:cfg.nonce})})
      .done(function (res) {
        if (!res || !res.success) {
          feedback((res && res.data) || t('The order could not be updated.'),true);
          return;
        }
        dirty = false;
        if ($form && $form.length) $form[0].reset();
        feedback(message,false);
      })
      .fail(function (xhr) {
        // A timed-out write may have committed. Refresh state, never automatically replay it.
        feedback(xhr.status===401 || xhr.status===403 ? t('Your session expired. Refresh and check this order before trying again.') : t('The result could not be confirmed. Check the refreshed order before trying again.'),true);
      })
      .always(function () {
        mutating = false;
        $buttons.prop('disabled',false);
        load({forceDetail:!dirty,remember:true});
      });
  }
  $root.on('submit','.ys-filters',function (event) {
    event.preventDefault(); if (mutating) return;
    clearTimeout(searchTimer); $filters.find('[name=paged]').val('1'); selected=0; dirty=false;
    feedback('',false); load({forceDetail:true,remember:true});
  });
  $root.on('change','.ys-filters select, .ys-filters input[type=date]',function () { $filters.trigger('submit'); });
  $root.on('input','.ys-filters input[type=search]',function () { clearTimeout(searchTimer); searchTimer=setTimeout(function () { $filters.trigger('submit'); },350); });
  $root.on('click','[data-ys-view],[data-ys-page],[data-ys-select],[data-ys-layout]',function (event) {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault(); if (mutating) return;
    var $button=$(this), focus=false;
    if ($button.is('[data-ys-view]')) { $filters.find('[name=view]').val($button.attr('data-ys-view')); $filters.find('[name=paged]').val('1'); selected=0; }
    if ($button.is('[data-ys-page]')) { $filters.find('[name=paged]').val($button.attr('data-ys-page')); selected=0; }
    if ($button.is('[data-ys-select]')) { selected=Number($button.attr('data-ys-select')); focus=true; }
    if ($button.is('[data-ys-layout]')) $filters.find('[name=layout]').val($button.attr('data-ys-layout'));
    dirty=false; feedback('',false); load({forceDetail:true,remember:true,focusDetail:focus});
  });
  $root.on('click','[data-ys-refresh]',function () { load({forceDetail:!dirty}); });
  $root.on('input change','.ys-detail input,.ys-detail textarea,.ys-detail select',function () { dirty=true; });
  $root.on('submit','.ys-action-form',function (event) {
    event.preventDefault();
    var $form=$(this), values={};
    if (!this.checkValidity()) { this.reportValidity(); return; }
    $form.serializeArray().forEach(function (field) { values[field.name]=field.value; });
    var op=values.operation, action='yatoon_update_order_status', message=t('Order updated.');
    if (op==='cash') { action='yatoon_collect_cash'; message=t('Payment recorded.'); }
    else if (op==='cancel') {
      if (!window.confirm(t('Cancel this unpaid order? Its history will be kept.'))) return;
      action='yatoon_cancel_order'; message=t('Order cancelled.');
    } else values.status=op;
    values.action=action;
    mutate(values,message,$form);
  });
  $root.on('click','[data-ys-review]',function () {
    if (!window.confirm(t('Have you checked the payment and contacted the customer? Accept this order into the kitchen?'))) return;
    mutate({action:'yatoon_accept_reviewed_payment',order_id:this.getAttribute('data-ys-review')},t('Reviewed order accepted.'));
  });
  window.addEventListener('offline',function () { connection(false,t('Offline — orders may be out of date.')); });
  window.addEventListener('online',function () { load({background:true}); });
  document.addEventListener('visibilitychange',function () { if (!document.hidden) load({background:true}); });
  window.addEventListener('pagehide',function () { if (request) request.abort(); });
  setInterval(function () {
    if (lastSync && Date.now()-lastSync>2*(cfg.interval || 30000)) connection(false,t('Updates delayed — orders may be out of date.'));
    load({background:true});
  },cfg.interval || 30000);
  load({background:true});
})(jQuery);
