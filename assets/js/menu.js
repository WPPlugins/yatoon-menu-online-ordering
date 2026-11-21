(function ($) {
  'use strict';

  if (!window.yatoonMenu) {
    return;
  }

  if(document.querySelector('#yatoon-wrap[data-yatoon-theme="dark"]')){jQuery('#yatoon-modal-overlay,#yatoon-checkout-overlay,#yatoon-drawer,#yatoon-auth-overlay,#yatoon-success-overlay,#yatoon-confirm-overlay,#yatoon-cat-panel').addClass('yatoon-dark');}
  (function(){var wrap=document.getElementById('yatoon-wrap'),key=wrap&&wrap.getAttribute('data-yatoon-theme');if(key){jQuery('#yatoon-modal-overlay,#yatoon-checkout-overlay,#yatoon-drawer,#yatoon-auth-overlay,#yatoon-success-overlay,#yatoon-confirm-overlay,#yatoon-cat-panel').attr('data-yatoon-theme',key);}})();
  $.ajaxPrefilter(function(options){if(options.url===window.yatoonMenu.ajaxurl && typeof options.data==='string' && options.data.indexOf('yatoon_language=')===-1){options.data+='&yatoon_language='+encodeURIComponent(window.yatoonMenu.customer_language||'');}});
  var state = {
    cart: [],
    modalItem: null,
    auth: window.yatoonMenu.auth || { loggedIn: false, favorites: [], orders: [] },
    appliedCoupon: '',
    totals: {
      subtotal: '0.00',
      discount: '0.00',
      tax: '0.00',
      tip: '0.00',
      service: '0.00',
      total: '0.00'
    },
    otpToken: '',
    phoneVerified: !!(window.yatoonMenu.auth && window.yatoonMenu.auth.phoneVerified),
    otpSent: false,
    stripe: {
      client: null,
      elements: null,
      expressElement: null,
      paymentElement: null,
      paymentIntent: '',
      clientSecret: '',
      loading: null
    },
    square: {
      payments: null,
      card: null,
      applePay: null,
      loading: null,
      idempotencyKey: ''
    }
  };

  var storageKey = 'yatoonMenuCart:' + (window.yatoonMenu.location_key || 'main');
  var customerStorageKey = 'yatoonMenuCustomer';
  var layerStack = [];
  var paypalRendered = false;
  var focusOrigins = {};

  var analyticsConsent = {analytics:false, marketing:false};
  var analyticsCheckoutItems = [];
  var completedAnalyticsOrders = {};
  function analyticsItems(items) {
    return (items || []).slice(0,100).map(function(item) { return {item_id:String(item.id),item_name:String(item.name || ''),price:Math.max(0,Number(item.unitPrice == null ? item.price : item.unitPrice)||0),quantity:Math.max(1,parseInt(item.qty,10)||1)}; });
  }
  window.YatoonAnalytics = {
    setConsent:function(value){analyticsConsent={analytics:!!(value && value.analytics===true),marketing:!!(value && value.marketing===true)};window.yatoonAnalyticsConsent=analyticsConsent;document.dispatchEvent(new CustomEvent('yatoon:analytics-ready'));}
  };
  document.addEventListener('yatoon:analytics-consent',function(e){window.YatoonAnalytics.setConsent(e.detail);});
  function trackCommerce(event, items, detail) {
    if (!(window.yatoonCommerce || {}).analyticsEnabled || (!analyticsConsent.analytics && !analyticsConsent.marketing)) return;
    var products=analyticsItems(items), data={currency:(window.yatoonMenu.currency||{}).code || 'USD',value:products.reduce(function(sum,item){return sum+item.price*item.quantity;},0),items:products};
    if(detail && detail.transaction_id){data.transaction_id=String(detail.transaction_id);data.value=Math.max(0,Number(detail.value)||0);if(detail.currency)data.currency=String(detail.currency);}
    try {
      document.dispatchEvent(new CustomEvent('yatoon:ecommerce',{detail:{event:event,ecommerce:JSON.parse(JSON.stringify(data))}}));
      if(analyticsConsent.analytics){window.dataLayer=window.dataLayer||[];window.dataLayer.push({ecommerce:null});window.dataLayer.push({event:event,ecommerce:JSON.parse(JSON.stringify(data))});}
      var meta={view_item:'ViewContent',add_to_cart:'AddToCart',begin_checkout:'InitiateCheckout',purchase:'Purchase'}[event];
      if(analyticsConsent.marketing && typeof window.fbq==='function' && meta){window.fbq('track',meta,{currency:data.currency,value:data.value,content_type:'product',content_ids:products.map(function(item){return item.item_id;}),contents:products.map(function(item){return {id:item.item_id,quantity:item.quantity,item_price:item.price};})},data.transaction_id?{eventID:'yatoon-'+data.transaction_id}:undefined);}
    } catch(e) { /* Analytics must never interrupt ordering. */ }
  }
  function trackConfirmedOrder(data,total){
    if(!data.order_number || data.attention)return;
    var id=String(data.order_number),key='yatoon:tracked-order:'+id;
    if(completedAnalyticsOrders[id])return;
    try{if(sessionStorage.getItem(key))return;}catch(e){}
    if(!(window.yatoonCommerce||{}).analyticsEnabled || (!analyticsConsent.analytics&&!analyticsConsent.marketing))return;
    trackCommerce('purchase',analyticsCheckoutItems,{transaction_id:id,value:total,currency:data.currency});
    completedAnalyticsOrders[id]=true;try{sessionStorage.setItem(key,'1');}catch(e){}
  }
  function notifyCartChanged(){
    document.dispatchEvent(new CustomEvent('yatoon:cart-changed',{detail:{items:analyticsItems(state.cart)}}));
  }
  function reducedMotion(){return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;}
  function motionTime(ms){return reducedMotion()?0:ms;}

  var categoryScrollTarget = '';

  function money(value) {
    var currency = window.yatoonMenu.currency || {};
    var symbol = currency.symbol || '$';
    var decimals = currency.decimals == null ? 2 : parseInt(currency.decimals, 10);
    var count=isNaN(decimals)?2:decimals, amount;
    var numberLocale=String(currency.code||'').toUpperCase()==='USD'?'en-US':(window.yatoonMenu.locale||document.documentElement.lang||undefined);
    try { amount=new Intl.NumberFormat(numberLocale,{minimumFractionDigits:count,maximumFractionDigits:count}).format(parseFloat(value||0)); } catch(e) { amount=parseFloat(value||0).toFixed(count); }

    return currency.position === 'right' ? amount + symbol : symbol + amount;
  }

  function escHtml(value) {
    return $('<div>').text(value == null ? '' : String(value)).html();
  }

  function displayLabel(value) {
    return String(value || '').toLowerCase() === 'spice level' ? wp.i18n.__("Spicy Level","yatoon-menu-online-ordering") : value;
  }

  function fieldVal(selector) {
    var value = $(selector).val();
    return value == null ? '' : String(value).trim();
  }

  function parseJSON(value, fallback) {
    try {
      return JSON.parse(value || '');
    } catch (e) {
      return fallback;
    }
  }

  function safeStorage() {
    try {
      var key = '__yatoon_storage_test__';
      window.localStorage.setItem(key, '1');
      window.localStorage.removeItem(key);
      return window.localStorage;
    } catch (e) {
      return null;
    }
  }

  function saveCart() {
    var storage = safeStorage();
    if (!storage) return;
    if (!state.cart.length) {
      storage.removeItem(storageKey);
      return;
    }
    storage.setItem(storageKey, JSON.stringify({
      cart: state.cart,
      coupon: state.appliedCoupon || '',
      savedAt: Date.now()
    }));
  }

  function restoreCart() {
    var storage = safeStorage();
    if (!storage) return;
    var saved = parseJSON(storage.getItem(storageKey), null);
    if (!saved || !Array.isArray(saved.cart)) return;
    var maxAge = 12 * 60 * 60 * 1000;
    if (saved.savedAt && Date.now() - saved.savedAt > maxAge) {
      storage.removeItem(storageKey);
      return;
    }
    state.cart = saved.cart.filter(function (item) {
      return item && item.id && parseInt(item.qty || 0, 10) > 0;
    }).map(function (item) {
      item.qty = parseInt(item.qty || 1, 10);
      item.unitPrice = parseFloat(item.unitPrice || item.basePrice || 0);
      item.lineTotal = item.unitPrice * item.qty;
      item.modifiers = Array.isArray(item.modifiers) ? item.modifiers : [];
      item.key = item.key || cartItemKey(item);
      return item;
    });
    state.appliedCoupon = saved.coupon || '';
    if (state.appliedCoupon) $('#yatoon-coupon-code').val(state.appliedCoupon);
    if (state.cart.length) showToast(wp.i18n.__("Your saved order is ready.","yatoon-menu-online-ordering"));
  }

  function saveCustomerDraft() {
    var storage = safeStorage();
    if (!storage) return;
    storage.setItem(customerStorageKey, JSON.stringify({
      name: fieldVal('#yatoon-cust-name'),
      phone: contactPhoneValue(),
      email: fieldVal('#yatoon-cust-email'),
      fulfillment: currentFulfillment(),
      savedAt: Date.now()
    }));
  }

  function restoreCustomerDraft() {
    var storage = safeStorage();
    if (!storage || state.auth.loggedIn) return;
    var saved = parseJSON(storage.getItem(customerStorageKey), null);
    if (!saved) return;
    $('#yatoon-cust-name').val(saved.name || '');
    $('#yatoon-cust-phone').val(saved.phone || '');
    normalizePhoneInput();
    $('#yatoon-cust-email').val(saved.email || '');
  }

  function showToast(message) {
    var $toast = $('#yatoon-toast');
    if (!$toast.length) {
      $toast = $('<div id="yatoon-toast" class="yatoon-toast" role="status" aria-live="polite"></div>').appendTo($('#yatoon-app').length ? '#yatoon-app' : 'body');
    }
    $toast.text(message).addClass('is-visible');
    clearTimeout($toast.data('timer'));
    $toast.data('timer', setTimeout(function () {
      $toast.removeClass('is-visible');
    }, 2400));
  }

  function safeInit(name, fn) {
    try {
      fn();
    } catch (error) {
      if (window.console && window.console.error) {
        window.console.error('Yatoon init failed: ' + name, error);
      }
    }
  }

  function lockBody(layer,origin) {
    if(layer && layerStack.indexOf(layer)===-1){focusOrigins[layer]=origin || document.activeElement;layerStack.push(layer);}
    $('body').addClass('yatoon-layer-open').css('overflow','hidden');
  }
  function unlockBody(layer) {
    var origin=focusOrigins[layer];delete focusOrigins[layer];
    if(layer){var index=layerStack.indexOf(layer);if(index!==-1)layerStack.splice(index,1);}else{layerStack=[];focusOrigins={};}
    if(!layerStack.length)$('body').removeClass('yatoon-layer-open').css('overflow','');
    var scopes={drawer:'#yatoon-drawer',checkout:'#yatoon-checkout-overlay',modal:'#yatoon-modal-overlay',auth:'#yatoon-auth-overlay',confirm:'#yatoon-confirm-overlay',success:'#yatoon-success-overlay',categories:'#yatoon-cat-panel'};
    var top=layerStack[layerStack.length-1],scope=top?document.querySelector(scopes[top] || '#yatoon-wrap'):null;
    if(origin && origin.isConnected && $(origin).is(':visible') && (!scope || scope.contains(origin))){try{origin.focus({preventScroll:true});}catch(e){origin.focus();}}
    else if(scope){focusFirst($(scope));}
    else{var fallback=document.querySelector('#yatoon-wrap .yatoon-dish-details, #yatoon-search');if(fallback)fallback.focus({preventScroll:true});}
  }

  function focusFirst($scope) {
    var $focusable = $scope.find('button:not([disabled]), [href], input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])').filter(':visible').first();
    if ($focusable.length) window.setTimeout(function () {
      try { $focusable[0].focus({ preventScroll: true }); }
      catch (e) { $focusable.trigger('focus'); }
    }, 40);
  }

  function reviewRow(label, value) {
    return '<div class="yatoon-review-row"><span>' + escHtml(label) + '</span><span>' + value + '</span></div>';
  }
  // Delivery and service fees are separate lines; older responses only carry the combined amount.
  function feeRows(totals) {
    var combined = parseFloat(totals.service || 0), html = '';
    if (totals.delivery === undefined && totals.fees === undefined) {
      return combined > 0 ? reviewRow(wp.i18n.__("Fees","yatoon-menu-online-ordering"), money(totals.service)) : '';
    }
    if (parseFloat(totals.delivery || 0) > 0) { html += reviewRow(wp.i18n.__("Delivery fee","yatoon-menu-online-ordering"), money(totals.delivery)); }
    if (parseFloat(totals.fees || 0) > 0) { html += reviewRow(wp.i18n.__("Service fee","yatoon-menu-online-ordering"), money(totals.fees)); }
    return html;
  }

  function trapFocus(e, $scope) {
    if (e.key !== 'Tab' || !$scope.length) return;
    var $focusable = $scope.find('button:not([disabled]), [href], input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])').filter(':visible');
    if (!$focusable.length) return;
    var first = $focusable[0];
    var last = $focusable[$focusable.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  }

  function closeCheckout(returnToDrawer) {
    $('#yatoon-checkout-overlay').removeClass('open').attr('aria-hidden', 'true');
    unlockBody('checkout');
    if (returnToDrawer) {
      window.setTimeout(openDrawer, 30);
    }
  }

  function toggleCheckoutMore(expand) {
    var $section = $('#yatoon-checkout-more');
    var $button = $('#yatoon-checkout-more-toggle');
    var isOpen = expand == null ? !$section.hasClass('is-open') : !!expand;
    $section.toggleClass('is-open', isOpen);
    $button.attr('aria-expanded', isOpen ? 'true' : 'false');
  }

  /* Nonce refresh: cached pages can carry an expired nonce, and a login changes which nonce is valid. */
  var nonceRefreshing = false;
  var nonceLastRefresh = 0;
  function nonceIsStale() {
    var ts = parseInt(window.yatoonMenu && window.yatoonMenu.nonceTs, 10) || 0;
    return !ts || (Math.floor(Date.now() / 1000) - ts) > 3600;
  }
  var nonceRefreshTask = null;
  function refreshNonce(done, force) {
    if (!window.yatoonMenu || !window.yatoonMenu.ajaxurl) { if (done) done(); return; }
    if (nonceRefreshTask) { if (done) nonceRefreshTask.always(done); return nonceRefreshTask; }
    if (!force && !nonceIsStale() && Date.now() - nonceLastRefresh < 5000) { if (done) done(); return; }
    nonceRefreshing = true;
    var task = $.ajax({url:window.yatoonMenu.ajaxurl,type:'POST',dataType:'json',timeout:8000,data:{action:'yatoon_menu_refresh_nonce'}});
    nonceRefreshTask = task;
    task.done(function (res) {
      if (res && res.success && res.data && res.data.nonce) {
        window.yatoonMenu.nonce = res.data.nonce;
        if (res.data.orderStatusNonce) window.yatoonMenu.orderStatusNonce = res.data.orderStatusNonce;
        window.yatoonMenu.nonceTs = Math.floor(Date.now() / 1000);
      }
    }).always(function () {
      nonceRefreshing = false; nonceRefreshTask = null; nonceLastRefresh = Date.now();
    });
    if (done) task.always(done);
    return task;
  }
  function whenNonceFresh(fn) {
    if (nonceIsStale()) { refreshNonce(fn); } else { fn(); }
  }
  function initNonceWatch() {
    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'visible' && nonceIsStale()) refreshNonce();
    });
    $(document).ajaxComplete(function (e, xhr, settings) {
      var sent = String((settings && settings.data) || '') + String((settings && settings.url) || '');
      if (!xhr || !/action=yatoon_/.test(sent) || /action=yatoon_menu_refresh_nonce/.test(sent)) return;
      if (xhr.responseText === '-1' || xhr.status === 403) refreshNonce();
    });
  }

  function initLayerControls() {
    $(document).on('keydown', function (e) {
      if (e.key === 'Escape') {
        if(layerStack[layerStack.length-1]==='categories'){closeCategoryPanel();return;}
        if(layerStack[layerStack.length-1]==='success'){dismissSuccess();return;}
        if(layerStack[layerStack.length-1]==='auth'){$('#yatoon-auth-overlay').removeClass('open').attr('aria-hidden','true');unlockBody('auth');return;}
        if ($('#yatoon-confirm-overlay').hasClass('open')) {
          $('#yatoon-confirm-cancel').trigger('click');
          return;
        }
        if ($('#yatoon-modal-overlay').hasClass('open')) {
          closeModal();
          return;
        }
        if ($('#yatoon-checkout-overlay').hasClass('open')) {
          closeCheckout(true);
          return;
        }
        if ($('#yatoon-drawer').hasClass('open')) {
          closeDrawer();
          return;
        }
        if ($('#yatoon-auth-overlay').hasClass('open')) {
          $('#yatoon-auth-overlay').removeClass('open').attr('aria-hidden','true');
          unlockBody('auth');
        }
      }
      var scopes={modal:'#yatoon-modal-sheet',checkout:'#yatoon-checkout-overlay',drawer:'#yatoon-drawer',auth:'#yatoon-auth-overlay',confirm:'#yatoon-confirm-overlay',success:'#yatoon-success-overlay'};
      var top=layerStack[layerStack.length-1];
      if(top && scopes[top])trapFocus(e,$(scopes[top]));
    });
  }

  function initSheetDrag() {
    var drag = null;

    function canStart($sheet, event) {
      if (!window.matchMedia || !window.matchMedia('(max-width: 768px)').matches) return false;
      if ($(event.target).closest('input, textarea, select, button, a, .yatoon-cart-qty-wrap, #yatoon-stripe-payment-element, #yatoon-paypal-btn-wrap').length) return false;
      if ($sheet.scrollTop() > 0) return false;
      var rect = $sheet[0].getBoundingClientRect();
      var y = event.originalEvent.touches ? event.originalEvent.touches[0].clientY : event.clientY;
      return y - rect.top < 96;
    }

    function start($sheet, closeFn, event) {
      if (!canStart($sheet, event)) return;
      var point = event.originalEvent.touches ? event.originalEvent.touches[0] : event;
      drag = {
        sheet: $sheet,
        closeFn: closeFn,
        startY: point.clientY,
        lastY: point.clientY,
        startTime: Date.now(),
        moved: false
      };
      $sheet.addClass('is-dragging');
    }

    function move(event) {
      if (!drag) return;
      var point = event.originalEvent.touches ? event.originalEvent.touches[0] : event;
      var delta = Math.max(0, point.clientY - drag.startY);
      drag.lastY = point.clientY;
      if (delta > 4) drag.moved = true;
      if (!drag.moved) return;
      event.preventDefault();
      drag.sheet.css('transform', 'translateY(' + delta + 'px)');
    }

    function end() {
      if (!drag) return;
      var delta = Math.max(0, drag.lastY - drag.startY);
      var elapsed = Math.max(1, Date.now() - drag.startTime);
      var velocity = delta / elapsed;
      var shouldClose = delta > 92 || velocity > 0.55;
      var sheet = drag.sheet;
      var closeFn = drag.closeFn;
      drag = null;
      sheet.removeClass('is-dragging').css('transform', '');
      if (shouldClose) closeFn();
    }

    $(document).on('touchstart pointerdown', '#yatoon-drawer', function (e) {
      start($(this), closeDrawer, e);
    });
    $(document).on('touchstart pointerdown', '#yatoon-checkout-overlay .yatoon-checkout-sheet', function (e) {
      start($(this), function () { closeCheckout(true); }, e);
    });
    $(document).on('touchstart pointerdown', '#yatoon-modal-sheet', function (e) {
      start($(this), closeModal, e);
    });
    $(document).on('touchmove pointermove', move);
    $(document).on('touchend touchcancel pointerup pointercancel', end);
  }

  function cartItemKey(item) {
    return [
      item.id,
      item.special_instructions || '',
      JSON.stringify((item.modifiers || []).map(function (group) {
        return {
          group: group.group,
          options: (group.options || []).map(function (option) { return option.name; })
        };
      }))
    ].join(':');
  }

  function menuDataFromElement($item) {
    return {
      id: parseInt($item.attr('data-id'), 10),
      name: $item.attr('data-name') || '',
      bilingualName: $item.attr('data-bilingual-name') || '',
      price: parseFloat($item.attr('data-price') || '0'),
      description: $item.attr('data-desc') || '',
      bilingualDescription: $item.attr('data-bilingual-desc') || '',
      image: $item.attr('data-img') || '',
      modifiers: parseJSON($item.attr('data-modifiers'), []),
      stock: parseInt($item.attr('data-stock') || '-1', 10),
      max: parseInt($item.attr('data-max') || '10', 10)
    };
  }

  function initSearch() {
    var $search = $('#yatoon-search');
    if (!$search.length) return;
    var input = $search[0];
    var $clear = $('#yatoon-search-clear');
    var $results = $('#yatoon-search-results');
    var $list = $('#yatoon-search-list');
    var $body = $('#yatoon-menu-body');
    var userQuery = '', editUntil = 0, composing = false;

    function autofilled() {
      try { if (input.matches(':autofill')) return true; } catch (e) {}
      try { return input.matches(':-webkit-autofill'); } catch (e) { return false; }
    }
    var $dietary = $('#yatoon-dietary-preference');
    var $featured = $('#yatoon-featured-wrap');

    function renderSearch() {
      var normalizeSearch = function (value) {
        return String(value || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
      };
      var query = normalizeSearch(userQuery.trim());
      var preference = $dietary.val();
      var matched = [];
      var visibleCategories = new Set();
      function matchesPreference($dish) {
        return !preference || ($dish.attr('data-dietary') || '').split(' ').indexOf(preference) !== -1;
      }

      $clear.toggle(Boolean(query));
      $body.find('.yatoon-section').each(function () {
        var $section = $(this);
        var hasMatches = false;
        $section.find('.yatoon-item').each(function () {
          var $dish = $(this);
          var matchesDiet = matchesPreference($dish);
          $dish.prop('hidden', !matchesDiet);
          if (matchesDiet) {
            hasMatches = true;
            if (query && normalizeSearch($dish.attr('data-search')).indexOf(query) !== -1) {
              matched.push(this.outerHTML);
            }
          }
        });
        $section.prop('hidden', !hasMatches);
        if (hasMatches) visibleCategories.add(this.id);
      });
      $('.yatoon-cat-tab, .yatoon-mobile-cat-pill, .yatoon-cat-panel-item').each(function () {
        this.hidden = !visibleCategories.has(this.getAttribute('data-target'));
      });
      $('#yatoon-cat-nav').toggle(visibleCategories.size > 1);
      $featured.toggle(!query && !preference);
      $body.toggle(!query);
      $results.toggle(Boolean(query));
      $('#yatoon-dietary-empty').prop('hidden', Boolean(query) || visibleCategories.size > 0);

      $list.empty();
      if (query && matched.length) {
        $list.html(matched.join(''));
      } else if (query) {
        $('<p class="yatoon-menu-empty">').text(wp.i18n.__('No dishes match your search.', 'yatoon-menu-online-ordering')).appendTo($list);
      }
      if (!query) updateActiveCategory();
      markFavoriteButtons();
    }
    $dietary.on('change', renderSearch);

    function restoreQuery() {
      if (!composing && input.value !== userQuery) { input.value = userQuery; }
    }
    function userEdit(event) {
      var nativeEvent = event.originalEvent;
      if (!nativeEvent || !nativeEvent.isTrusted || document.activeElement !== input || autofilled()) return false;
      var type = nativeEvent.inputType || '';
      return composing || Date.now() < editUntil ||
        /^(insertText|insertCompositionText|insertFromComposition|insertFromPaste|insertFromDrop|insertFromYank|insertFromDictation|delete.*|historyUndo|historyRedo)$/.test(type) ||
        (type === 'insertReplacementText' && userQuery !== '') || input.value === '';
    }

    // A local menu filter must never restore customer/contact information.
    input.value = '';
    input.defaultValue = '';
    input.readOnly = false;
    renderSearch();
    $search.closest('form').on('submit', function (event) { event.preventDefault(); });
    $search.on('keydown paste cut drop compositionstart compositionupdate', function (event) {
      var nativeEvent = event.originalEvent;
      if (!nativeEvent || !nativeEvent.isTrusted) return;
      if (event.type === 'keydown') {
        var key = nativeEvent.key || '';
        if (key.length !== 1 && !/^(Backspace|Delete)$/.test(key)) return;
      }
      restoreQuery();
      editUntil = Date.now() + 1000;
      if (event.type === 'compositionstart') composing = true;
    });
    $search.on('input', function (event) {
      if (!userEdit(event)) { restoreQuery(); return; }
      userQuery = input.value;
      editUntil = 0;
      if (!composing) renderSearch();
    });
    $search.on('compositionend', function () {
      // Some engines mark the final composition event untrusted; require a native start.
      if (!composing || document.activeElement !== input) return;
      composing = false;
      userQuery = input.value;
      editUntil = Date.now() + 1000;
      renderSearch();
    });
    $search.on('focus change', restoreQuery);
    $(window).on('pageshow', function () { restoreQuery(); });
    $(document).on('visibilitychange', function () { if (!document.hidden) restoreQuery(); });
    // Some password managers write .value without firing an input event, even much later.
    window.setInterval(function () { if (!document.hidden) restoreQuery(); }, 500);
    $clear.on('click', function () {
      composing = false;
      userQuery = '';
      editUntil = 0;
      input.value = '';
      renderSearch();
      input.focus();
    });
  }

  function initKeyboardAvoidance() {
    function activeSheetFor(el) {
      return $(el).closest('.yatoon-auth-sheet, .yatoon-checkout-sheet');
    }

    function updateKeyboardSpace() {
      if (!window.visualViewport) return;
      var hidden = Math.max(0, window.innerHeight - window.visualViewport.height - window.visualViewport.offsetTop);
      document.documentElement.style.setProperty('--yatoon-keyboard-space', hidden + 'px');
      $('body').toggleClass('yatoon-keyboard-open', hidden > 80);
    }

    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', updateKeyboardSpace);
      window.visualViewport.addEventListener('scroll', updateKeyboardSpace);
    }

    $(document).on('focus', '.yatoon-auth-sheet input, .yatoon-auth-sheet textarea, .yatoon-checkout-sheet input, .yatoon-checkout-sheet textarea, .yatoon-checkout-sheet select', function () {
      var el = this;
      if ($(el).closest('.yatoon-auth-sheet').length) {
        $('body').addClass('yatoon-auth-input-focused');
      }
      updateKeyboardSpace();
      setTimeout(function () {
        var $sheet = activeSheetFor(el);
        if ($sheet.length) {
          var sheet = $sheet[0];
          var sheetRect = sheet.getBoundingClientRect();
          var fieldRect = el.getBoundingClientRect();
          var target = sheet.scrollTop + (fieldRect.top - sheetRect.top) - Math.max(48, (sheetRect.height - fieldRect.height) / 3);
          $sheet.stop(true).animate({ scrollTop: Math.max(0, target) }, motionTime(180));
        } else if (el && el.scrollIntoView) {
          el.scrollIntoView({ block: 'center', behavior: reducedMotion() ? 'auto' : 'smooth' });
        }
      }, 320);
    });

    $(document).on('blur', '.yatoon-auth-sheet input, .yatoon-auth-sheet textarea, .yatoon-checkout-sheet input, .yatoon-checkout-sheet textarea, .yatoon-checkout-sheet select', function () {
      setTimeout(function () {
        if (!$('.yatoon-auth-sheet input:focus, .yatoon-auth-sheet textarea:focus').length) {
          $('body').removeClass('yatoon-auth-input-focused');
        }
        updateKeyboardSpace();
      }, 80);
    });
  }

  function initCategoryNav() {
    var menuRoot = document.getElementById('yatoon-wrap');
    if (menuRoot) menuRoot.addEventListener('click', function (e) {
      var tab = e.target.closest && e.target.closest('.yatoon-cat-tab, .yatoon-mobile-cat-pill');
      if (!tab || !menuRoot.contains(tab)) return;
      // Handle our anchors before theme smooth-scroll handlers parse encoded category IDs as CSS selectors.
      e.preventDefault();
      e.stopPropagation();
      scrollToSection(tab.getAttribute('data-target'));
    }, true);

    function pageFeatured(direction) {
      var track = document.getElementById('yatoon-featured-track');
      if (!track) return;
      var gap = parseFloat(window.getComputedStyle(track).columnGap) || 12;
      track.scrollBy({ left: direction * (track.clientWidth + gap), behavior: reducedMotion() ? 'auto' : 'smooth' });
    }
    $('#yatoon-feat-prev').on('click', function () { pageFeatured(-1); });
    $('#yatoon-feat-next').on('click', function () { pageFeatured(1); });
    $('#yatoon-cat-hamburger').on('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      openCategoryPanel($(this));
    });
    $('#yatoon-cat-panel-close').on('click', function (e) {
      e.preventDefault();
      closeCategoryPanel();
    });
    $(document).on('click', '.yatoon-cat-panel-item', function () {
      closeCategoryPanel();
      scrollToSection($(this).attr('data-target'));
      $('#yatoon-cat-current').text($(this).attr('data-label'));
    });
    $(document).on('click touchstart', function (e) {
      var $panel = $('#yatoon-cat-panel');
      if (!$panel.is(':visible')) return;
      if ($(e.target).closest('#yatoon-cat-panel, #yatoon-cat-hamburger').length) return;
      closeCategoryPanel();
    });

    $(window).on('wheel touchstart keydown', function (e) {
      if (e.type !== 'keydown' || ['ArrowUp','ArrowDown','PageUp','PageDown','Home','End',' '].indexOf(e.key) !== -1) categoryScrollTarget = '';
    });
    updateActiveCategory();
    $(window).on('scroll resize', throttle(function () {
      updateActiveCategory();
      // A mobile sheet locks page scrolling; focus and viewport changes must not dismiss it.
      if (!$('#yatoon-cat-panel').hasClass('is-sheet') || !window.matchMedia('(max-width: 640px)').matches) closeCategoryPanel();
    }, 120));
  }

  function openCategoryPanel($trigger) {
    var $panel = $('#yatoon-cat-panel');
    var isMobile = window.matchMedia && window.matchMedia('(max-width: 640px)').matches;
    $panel.removeClass('is-popover is-sheet');

    if (isMobile) {
      syncCategoryPanelCurrent();
      $panel.addClass('is-sheet').css('display', 'flex').attr('aria-hidden', 'false');
      $('#yatoon-cat-hamburger').attr('aria-expanded', 'true');
      lockBody('categories',$trigger && $trigger[0]);focusFirst($panel);
      return;
    }

    var nav = document.getElementById('yatoon-cat-nav');
    var rect = (nav || ($trigger && $trigger[0])).getBoundingClientRect();
    var width = Math.min(380, Math.max(300, rect.width * 0.38));
    var left = Math.max(12, Math.min(rect.left, window.innerWidth - width - 12));
    var top = Math.min(window.innerHeight - 16, rect.bottom + 8);

    $panel
      .addClass('is-popover')
      .attr('aria-hidden', 'false')
      .css({
        display: 'flex',
        '--yatoon-cat-panel-left': left + 'px',
        '--yatoon-cat-panel-top': top + 'px',
        '--yatoon-cat-panel-width': width + 'px'
      });
    syncCategoryPanelCurrent();
    $('#yatoon-cat-hamburger').attr('aria-expanded', 'true');
    lockBody('categories',$trigger && $trigger[0]);focusFirst($panel);
  }

  function closeCategoryPanel() {
    var wasOpen=$('#yatoon-cat-panel').is(':visible');
    $('#yatoon-cat-panel').hide().removeClass('is-popover is-sheet').attr('aria-hidden', 'true');
    $('#yatoon-cat-hamburger').attr('aria-expanded', 'false');
    if(wasOpen)unlockBody('categories');
  }

  function syncCategoryPanelCurrent() {
    var active = $('.yatoon-cat-tab.active, .yatoon-mobile-cat-pill.active').first().attr('data-target') || '';
    $('.yatoon-cat-panel-item').removeClass('is-current');
    if (active) {
      $('.yatoon-cat-panel-item[data-target="' + active + '"]').addClass('is-current');
    }
  }

  function scrollToSection(id) {
    var $section = $(document.getElementById(id));
    if (!$section.length || $section.prop('hidden')) return;
    if ($('#yatoon-search-results').is(':visible')) $('#yatoon-search-clear').trigger('click');
    categoryScrollTarget = id;
    setActiveCategory(id);
    var navHeight = $('#yatoon-cat-nav').is(':visible') ? $('#yatoon-cat-nav').outerHeight() : 0;
    var headerHeight = parseFloat(window.getComputedStyle(document.documentElement).getPropertyValue('--yt-sticky-top')) || 0;
    var cushion = window.matchMedia && window.matchMedia('(max-width: 640px)').matches ? 38 : 14;
    $('html, body').animate({ scrollTop: Math.max(0, $section.offset().top - navHeight - headerHeight - cushion) }, motionTime(250));
  }

  function throttle(fn, wait) {
    var last = 0;
    var timer = null;
    return function () {
      var now = Date.now();
      var remaining = wait - (now - last);
      var context = this;
      var args = arguments;
      if (remaining <= 0) {
        clearTimeout(timer);
        timer = null;
        last = now;
        fn.apply(context, args);
      } else if (!timer) {
        timer = setTimeout(function () {
          last = Date.now();
          timer = null;
          fn.apply(context, args);
        }, remaining);
      }
    };
  }

  function updateActiveCategory() {
    var active = '';
    if (categoryScrollTarget && $(document.getElementById(categoryScrollTarget)).is(':visible')) { setActiveCategory(categoryScrollTarget); return; }
    categoryScrollTarget = '';
    var offset = ($(window).scrollTop() || 0) + ($('#yatoon-cat-nav').outerHeight() || 0) + 18;
    $('#yatoon-menu-body .yatoon-section:visible').each(function () {
      if ($(this).offset().top <= offset) {
        active = this.id;
      }
    });
    if (!active) active = $('#yatoon-menu-body .yatoon-section:visible').first().attr('id') || '';
    if (!active) return;
    setActiveCategory(active);
  }

  function setActiveCategory(active) {
    $('.yatoon-cat-tab, .yatoon-mobile-cat-pill').removeClass('active').attr('aria-current', 'false');
    $('.yatoon-cat-tab[data-target="' + active + '"], .yatoon-mobile-cat-pill[data-target="' + active + '"]').addClass('active').attr('aria-current', 'true');
    var $mobile = $('.yatoon-mobile-cat-pill[data-target="' + active + '"]');
    centerMobileCategoryPill($mobile);
    var desktopTab = $('.yatoon-cat-tab.active')[0];
    var desktopStrip = document.getElementById('yatoon-cat-nav-inner');
    if (desktopTab && desktopStrip && desktopStrip.clientHeight && desktopStrip.scrollHeight > desktopStrip.clientHeight) {
      var tabBounds = desktopTab.getBoundingClientRect();
      var stripBounds = desktopStrip.getBoundingClientRect();
      if (tabBounds.top < stripBounds.top) desktopStrip.scrollTop += tabBounds.top - stripBounds.top;
      if (tabBounds.bottom > stripBounds.bottom) desktopStrip.scrollTop += tabBounds.bottom - stripBounds.bottom;
    }
    $('#yatoon-cat-current').text($mobile.text() || $('.yatoon-cat-tab[data-target="' + active + '"]').text() || wp.i18n.__("Full Menu","yatoon-menu-online-ordering"));
  }

  function centerMobileCategoryPill($pill) {
    var strip = document.getElementById('yatoon-mobile-cat-strip');
    if (!$pill.length || !strip) return;
    var pill = $pill[0];
    if (window.getComputedStyle(strip).flexWrap === 'wrap') {
      var pillRect = pill.getBoundingClientRect();
      var stripRect = strip.getBoundingClientRect();
      if (pillRect.top < stripRect.top) strip.scrollTop += pillRect.top - stripRect.top;
      if (pillRect.bottom > stripRect.bottom) strip.scrollTop += pillRect.bottom - stripRect.bottom;
      return;
    }
    var target = pill.offsetLeft - (strip.clientWidth - pill.offsetWidth) / 2;
    var max = Math.max(0, strip.scrollWidth - strip.clientWidth);
    strip.scrollTo({
      left: Math.max(0, Math.min(max, target)),
      behavior: reducedMotion() ? 'auto' : 'smooth'
    });
  }

  function initOrdering() {
    if (!parseInt(window.yatoonMenu.ordering_enabled, 10)) {
      return;
    }
    buildFulfillmentOptions();
    initContactPreferences();
    restoreCustomerDraft();
    restoreCart();
    configureScheduleInput();
    updatePaymentFields();
    updateAuthState(state.auth);
    updatePhoneVerificationUI();

    $(document).on('click', '.yatoon-item, .yatoon-item-add-circle, .yatoon-feat-card, .yatoon-feat-add', function (e) {
      e.stopPropagation();
      var $item = $(this).closest('.yatoon-item, .yatoon-feat-card');
      if (!$item.length) return;
      if (parseInt(window.yatoonMenu.ordering_paused,10)) { showToast(wp.i18n.__("Online ordering is temporarily paused.","yatoon-menu-online-ordering")); return; }
      var data = menuDataFromElement($item);
      if (data.stock === 0) return;
      if($(e.target).closest('.yatoon-item-add-circle,.yatoon-feat-add').length && !(data.modifiers||[]).length){openModal(data);$('#yatoon-modal-special').val('');addModalItemToCart();return;}
      openModal(data);
    });

    $('#yatoon-modal-close, #yatoon-modal-overlay').on('click', function (e) {
      if (e.target === this) closeModal();
    });
    $('#yatoon-modal-minus').on('click', function () {
      if (!state.modalItem) return;
      state.modalItem.qty = Math.max(1, state.modalItem.qty - 1);
      renderModal();
    });
    $('#yatoon-modal-plus').on('click', function () {
      if (!state.modalItem) return;
      var max = state.modalItem.max > 0 ? state.modalItem.max : 99;
      if (state.modalItem.stock >= 0) max = Math.min(max, state.modalItem.stock);
      state.modalItem.qty = Math.min(max, state.modalItem.qty + 1);
      renderModal();
    });
    $('#yatoon-modal-add-btn').on('click', function () {
      if (!validateModalSelection()) {
        var $firstErr = $('#yatoon-modal-modifiers .yatoon-required-error').first().find('label').first();
        if ($firstErr.length) $firstErr[0].scrollIntoView({behavior:reducedMotion()?'auto':'smooth', block:'center'});
        return;
      }
      addModalItemToCart();
    });

    $('#yatoon-fab, #yatoon-cart-icon-btn').on('click', openDrawer);
    $(window).on('resize orientationchange', updateCartUI);
    $(document).on('click', '.yatoon-fab-cart', function (e) {
      e.preventDefault();
      e.stopPropagation();
      openDrawer();
    });
    $(document).on('click', '#yatoon-fab-checkout', function (e) {
      e.preventDefault();
      e.stopPropagation();
      openCheckout();
    });
    $('#yatoon-drawer-close, #yatoon-backdrop').on('click', closeDrawer);
    $('#yatoon-modal-share').on('click', shareDish);
    $('#yatoon-share-cart').on('click', shareOrder);
    $('#yatoon-clear-cart').on('click', function () {
      if (!state.cart.length) return;
      showConfirm({
        title: wp.i18n.__("Clear order?","yatoon-menu-online-ordering"),
        message: wp.i18n.__("This will remove all items from your cart.","yatoon-menu-online-ordering"),
        confirmText: wp.i18n.__("Clear all","yatoon-menu-online-ordering"),
        cancelText: wp.i18n.__("Keep order","yatoon-menu-online-ordering"),
        onConfirm: function () {
          clearPaymentRequestIds();
          state.cart = [];
          state.appliedCoupon = '';
          saveCart();
          resetStripePaymentElement();
          updateCartUI();
          refreshPreviewTotals();
          showToast(wp.i18n.__("Order cleared.","yatoon-menu-online-ordering"));
        }
      });
    });
    $('#yatoon-checkout-btn').on('click', openCheckout);
    $('#yatoon-checkout-close').on('click', function () {
      closeCheckout(true);
    });
    $(document).on('click', '#yatoon-checkout-signin-btn', function (e) {
      e.preventDefault();
      openAuthModal();
    });
    $('#yatoon-checkout-more-toggle').on('click', function () { toggleCheckoutMore(); });
    $(document).on('click touchend', '#yatoon-edit-cart-btn', function (e) {
      e.preventDefault();
      e.stopPropagation();
      closeCheckout(true);
    });
    $('#yatoon-new-order-btn').on('click', function () {
      clearPaymentRequestIds();
      state.cart = [];
      state.appliedCoupon = '';
      saveCart();
      $('#yatoon-success-overlay').hide().attr('aria-hidden','true');
      unlockBody('success');
      updateCartUI();
      if (!state.auth.loggedIn) {
        $('#yatoon-cust-name, #yatoon-cust-phone, #yatoon-cust-email, #yatoon-cust-notes, #yatoon-delivery-address, #yatoon-table-label').val('');
      }
    });

    $(document).on('click', '.yatoon-cart-qty-btn', function () {
      var idx = parseInt($(this).attr('data-index'), 10);
      var delta = parseInt($(this).attr('data-delta') || '0', 10);
      if (isNaN(idx) || !state.cart[idx] || !delta) return;
      stepCartLine(idx, delta);
    });

    $('input[name="yt_pickup_mode"]').on('change', function () {
      $('#yatoon-time-row').toggle($(this).val() === 'later');
      resetStripePaymentElement();
      refreshPreviewTotals();
    });
    $(document).on('change', 'input[name="yatoon_fulfillment"]', function () {
      resetStripePaymentElement();
      updateFulfillmentFields();
      $('#yatoon-checkout-asap-estimate').prop('hidden', currentFulfillment() === 'delivery' || $('input[name="yt_pickup_mode"]:checked').val() !== 'asap');
      refreshPreviewTotals();
    });
    $(document).on('change', 'input[name="yatoon_tip"]', function () {
      $('#yatoon-custom-tip-row').toggle($(this).val() === 'custom');
      resetStripePaymentElement();
      refreshPreviewTotals();
      if ($('input[name="yatoon_payment"]:checked').val() === 'card') initStripePaymentElement();
    });
    $('#yatoon-custom-tip').on('input', function () {
      resetStripePaymentElement();
      refreshPreviewTotals();
    });
    $('#yatoon-coupon-code').on('input', function () {
      var typed = ($(this).val() || '').trim().toUpperCase();
      if (state.appliedCoupon && typed !== state.appliedCoupon) {
        state.appliedCoupon = '';
        $('#yatoon-coupon-status').text(wp.i18n.__("Coupon removed. Tap Apply to check a new code.","yatoon-menu-online-ordering")).css('color', '#64748b').removeClass('applied');
        saveCart();
        resetStripePaymentElement();
        refreshPreviewTotals();
      }
    });
    // Gift cards are kept in memory only: a code is money and is never saved with the cart.
    $(document).on('click', '#yatoon-gift-card-apply', function () {
      var code = ($('#yatoon-gift-card-code').val() || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
      state.giftCard = code;
      $('#yatoon-gift-card-status').removeClass('is-error is-applied').text(code ? wp.i18n.__('Checking gift card…','yatoon-menu-online-ordering') : wp.i18n.__('Gift card removed.','yatoon-menu-online-ordering'));
      if (typeof resetStripePaymentElement === 'function') { resetStripePaymentElement(); }
      refreshPreviewTotals(true);
    });
    $(document).on('keydown', '#yatoon-gift-card-code', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); $('#yatoon-gift-card-apply').trigger('click'); }
    });
    $('#yatoon-coupon-apply').on('click', function () {
      state.appliedCoupon = ($('#yatoon-coupon-code').val() || '').trim().toUpperCase();
      if (!state.appliedCoupon) {
        $('#yatoon-coupon-status').text(wp.i18n.__("Enter a coupon code first.","yatoon-menu-online-ordering")).css('color', '#64748b').removeClass('applied');
        saveCart();
        resetStripePaymentElement();
        refreshPreviewTotals();
        return;
      }
      saveCart();
      resetStripePaymentElement();
      refreshPreviewTotals(true);
    });
    $('#yatoon-cust-name, #yatoon-cust-email').on('change', function () {
      if ($('input[name="yatoon_payment"]:checked').val() === 'card') initStripePaymentElement();
    });
    $('#yatoon-cust-phone').on('change', function () {
      state.otpToken = '';
      state.phoneVerified = !!state.auth.phoneVerified && String(state.auth.phone || '').replace(/\D/g, '') === String(contactPhoneValue()).replace(/\D/g, '');
      updatePhoneVerificationUI();
      if ($('input[name="yatoon_payment"]:checked').val() === 'card') initStripePaymentElement();
    });
    $('#yatoon-delivery-address, #yatoon-delivery-postal, #yatoon-table-label, #yatoon-time-val').on('change', function () {
      resetStripePaymentElement(); refreshPreviewTotals();
    });
    $('#yatoon-place-btn').on('click', placeOrder);
    $('input[name="yatoon_payment"]').on('change', function () {
      var method = $(this).val();
      syncBotBox();
      if (method === 'paypal') {
        $('#yatoon-place-btn').hide();
        $('#yatoon-paypal-btn-wrap').show();
        $('#yatoon-stripe-payment-wrap').hide();
        $('#yatoon-square-payment-wrap').hide();
        $('#yatoon-tip-section').show();
        initPayPalButton();
      } else if (method === 'card') {
        $('#yatoon-place-btn').show().text(wp.i18n.__("Pay & Place Order","yatoon-menu-online-ordering"));
        $('#yatoon-paypal-btn-wrap').hide();
        $('#yatoon-stripe-payment-wrap').show();
        $('#yatoon-square-payment-wrap').hide();
        $('#yatoon-tip-section').show();
        initStripePaymentElement();
      } else if (method === 'square') {
        $('#yatoon-place-btn').show().text(wp.i18n.__("Pay securely","yatoon-menu-online-ordering"));
        $('#yatoon-paypal-btn-wrap, #yatoon-stripe-payment-wrap').hide();
        $('#yatoon-square-payment-wrap').show();
        $('#yatoon-tip-section').show();
        initSquarePayment();
      } else {
        $('#yatoon-place-btn').show().text((window.yatoonMenu.texts && window.yatoonMenu.texts.place) || wp.i18n.__("Place Order","yatoon-menu-online-ordering"));
        $('#yatoon-paypal-btn-wrap').hide();
        $('#yatoon-stripe-payment-wrap').hide();
        $('#yatoon-square-payment-wrap').hide();
        $('#yatoon-tip-section').hide();
        $('input[name="yatoon_tip"][value="0"]').prop('checked', true);
        $('#yatoon-custom-tip-row').hide();
      }
      refreshPreviewTotals();
    });
    $('#yatoon-cust-name, #yatoon-cust-phone, #yatoon-cust-email, #yatoon-cust-notes').on('focus input', function () {
      saveCustomerDraft();
    });
    $('.yatoon-checkout-sheet').on('input change', 'input, textarea, select', function () {
      $(this).removeAttr('aria-invalid').closest('.yatoon-form-row').removeClass('is-invalid');
      if (!$('.yatoon-checkout-sheet [aria-invalid="true"]').length) clearCheckoutAlert();
    });

    if (parseInt(window.yatoonMenu.otp_enabled, 10) === 1) {
      $('#yatoon-send-otp-btn').show();
      $('#yatoon-send-otp-btn').on('click', sendOtp);
      $('#yatoon-verify-otp-btn').on('click', verifyOtp);
    }
  }

  function configureScheduleInput() { if (document.getElementById('yatoon-time-val')) refreshAvailableTimes(); }

  function estimatedPrepMinutes() {
    var base = Math.max(5, parseInt(window.yatoonMenu.prep_time_minutes || 20, 10));
    var different = Math.max(0, parseInt(window.yatoonMenu.prep_extra_unique_minutes || 0, 10));
    var same = Math.max(0, parseInt(window.yatoonMenu.prep_extra_same_minutes || 0, 10));
    var unique = 0;
    var total = 0;

    state.cart.forEach(function (item) {
      var qty = Math.max(0, parseInt(item.qty || 0, 10));
      if (qty > 0) {
        unique += 1;
        total += qty;
      }
    });

    if (total <= 1) return Math.min(480, base + Math.max(0, parseInt(window.yatoonMenu.busy_delay_minutes || 0, 10)));
    return Math.min(480, base + Math.max(0, unique - 1) * different + Math.max(0, total - unique) * same + Math.max(0, parseInt(window.yatoonMenu.busy_delay_minutes || 0, 10)));
  }

  function updatePrepEstimateUI() {
    // Availability owns both ASAP and scheduled estimates. Cart repainting must not replace a scheduled pickup with a local ASAP guess.
    configureScheduleInput();
  }

  function toDateTimeLocal(date) {
    function pad(num) { return String(num).padStart(2, '0'); }
    return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
  }

  function initAIFoodAssistant() {
    var $aiNeed = $('#yatoon-ai-food-need');
    function unlockAiNeed() {
      $aiNeed.prop('readonly', false).removeAttr('readonly');
    }
    $aiNeed.val('');
    setTimeout(function () { if (!$aiNeed.is(':focus')) $aiNeed.val(''); }, motionTime(250));
    setTimeout(function () { if (!$aiNeed.is(':focus')) $aiNeed.val(''); }, 900);
    $(document).on('pointerdown focus touchstart', '#yatoon-ai-food-need', unlockAiNeed);

    $(document).on('click', '.yatoon-ai-food-toggle', function (e) {
      e.preventDefault();
      var $helper = $(this).closest('.yatoon-ai-food-helper');
      $helper.removeClass('is-collapsed').addClass('is-expanded');
      $(this).attr('aria-expanded', 'true').hide();
    });

    $(document).on('click', '.yatoon-ai-food-collapse', function (e) {
      e.preventDefault();
      var $helper = $(this).closest('.yatoon-ai-food-helper');
      $helper.removeClass('is-expanded').addClass('is-collapsed');
      var $toggle = $helper.children('.yatoon-ai-food-toggle');
      if (!$toggle.length) {
        var label = $.trim($helper.find('.yatoon-ai-food-header strong').first().text()) || 'AI Food Assistant';
        $toggle = $('<button type="button" class="yatoon-ai-food-toggle" aria-expanded="false"></button>').text(label);
        $helper.children('.yatoon-ai-food-header').after($toggle);
      }
      $toggle.attr('aria-expanded', 'false').show();
    });

    $(document).on('click', '#yatoon-ai-food-submit', function (e) {
      e.preventDefault();
      var ai = window.yatoonMenu.ai || {};
      var $btn = $(this);
      var $need = $('#yatoon-ai-food-need');
      var $status = $('#yatoon-ai-food-status');
      var $result = $('#yatoon-ai-food-result');
      var need = ($need.val() || '').trim();

      if (!ai.helperEnabled || !ai.available) {
        $status.text(ai.status || wp.i18n.__("AI is not available yet.","yatoon-menu-online-ordering"));
        return;
      }
      if (need.length < 3) {
        $status.text(wp.i18n.__("Tell us what you feel like eating first.","yatoon-menu-online-ordering"));
        $need.trigger('focus');
        return;
      }

      $btn.prop('disabled', true).text(wp.i18n.__("Finding dishes...","yatoon-menu-online-ordering"));
      $status.text('');
      $result.hide().empty();

      $.post(window.yatoonMenu.ajaxurl, {
        action: 'yatoon_menu_ai_recommendations',
        nonce: window.yatoonMenu.nonce,
        need: need
      }).done(function (resp) {
        if (resp && resp.success && resp.data && resp.data.answer) {
          var recHtml = '';
          var recs = Array.isArray(resp.data.recommendations) ? resp.data.recommendations : [];
          if (recs.length) {
            recHtml += ("<div class=\"yatoon-ai-food-picks\"><strong>"+""+escHtml(wp.i18n.__("Recommended dishes","yatoon-menu-online-ordering"))+""+"</strong><div class=\"yatoon-ai-food-pick-list\">");
            recs.forEach(function (rec) {
              var name = escHtml(rec.name || wp.i18n.__("Dish","yatoon-menu-online-ordering"));
              var meta = [rec.category ? escHtml(rec.category) : '', rec.price ? money(rec.price) : ''].filter(Boolean).join(' - ');
              recHtml += '<button type="button" class="yatoon-ai-pick-item" data-item-id="' + parseInt(rec.id, 10) + '"><span>' + name + '</span>';
              if (meta) recHtml += '<small>' + meta + '</small>';
              recHtml += '</button>';
            });
            recHtml += '</div></div>';
          }
          $result.html(recHtml + resp.data.answer).show();
        } else {
          $status.text(resp && resp.data && resp.data.message ? resp.data.message : wp.i18n.__("AI could not help right now.","yatoon-menu-online-ordering"));
        }
      }).fail(function () {
        $status.text(wp.i18n.__("AI could not help right now.","yatoon-menu-online-ordering"));
      }).always(function () {
        $btn.prop('disabled', false).text(wp.i18n.__("Ask AI for Dish Recommendations","yatoon-menu-online-ordering"));
      });
    });

    $(document).on('click', '.yatoon-ai-pick-item', function (e) {
      e.preventDefault();
      var itemId = parseInt($(this).attr('data-item-id'), 10);
      if (!itemId) return;
      var $item = $('.yatoon-item[data-id="' + itemId + '"]').first();
      if (!$item.length) {
        $item = $('.yatoon-feat-card[data-id="' + itemId + '"]').first();
      }
      if (!$item.length) {
        $('#yatoon-ai-food-status').text(wp.i18n.__("This recommended item is not visible on the menu right now.","yatoon-menu-online-ordering"));
        return;
      }
      $('html, body').animate({ scrollTop: Math.max(0, $item.offset().top - 90) }, motionTime(280), function () {
        $item.trigger('click');
        $item.addClass('yatoon-ai-food-picked');
        setTimeout(function () { $item.removeClass('yatoon-ai-food-picked'); }, 900);
      });
    });
  }

  function openModal(item) {
    trackCommerce('view_item',[item]);
    state.modalItem = {
      id: item.id,
      name: item.name,
      basePrice: item.price,
      description: item.description,
      image: item.image,
      modifiers: item.modifiers || [],
      selectedModifiers: [],
      qty: 1,
      stock: item.stock,
      max: item.max || 10
    };
    renderModal();
    $('#yatoon-modal-overlay').addClass('open').attr('aria-hidden', 'false');
    lockBody('modal');
    focusFirst($('#yatoon-modal-sheet'));
  }

  function closeModal() {
    $('#yatoon-modal-overlay').removeClass('open').attr('aria-hidden', 'true');
    unlockBody('modal');
  }

  function renderModal() {
    if (!state.modalItem) return;
    var item = state.modalItem;
    var nameMarkup = escHtml(item.name);
    if (item.bilingualName && item.bilingualName !== item.name) { nameMarkup += '<span class="yatoon-bilingual-secondary">' + escHtml(item.bilingualName) + '</span>'; }
    $('#yatoon-modal-name').html(nameMarkup);
    var descriptionMarkup = escHtml(item.description || '');
    if (item.bilingualDescription && item.bilingualDescription !== item.description) { descriptionMarkup += '<span class="yatoon-bilingual-secondary">' + escHtml(item.bilingualDescription) + '</span>'; }
    $('#yatoon-modal-desc').html(descriptionMarkup);
    var labels=((window.yatoonCommerce||{}).allergens||{})[item.id] || [];
    var $allergy=$('#yatoon-modal-allergens').empty();
    var tagChips=((window.yatoonCommerce||{}).tagChips||{})[item.id];
    if(tagChips)$('<div class="yatoon-modal-tags">').html(tagChips).appendTo($allergy);
    if(labels.length)$('<strong>').text(wp.i18n.sprintf(wp.i18n.__('Contains: %s','yatoon-menu-online-ordering'),labels.join(' · '))).appendTo($allergy);
    $('<p>').text((window.yatoonCommerce||{}).allergyNotice || '').appendTo($allergy);
    $('#yatoon-modal-qty').text(item.qty);

    var $img = $('#yatoon-modal-img-wrap').empty();
    if (item.image) {
      $img.removeClass('no-img').html('<img src="' + escHtml(item.image) + '" alt="' + escHtml(item.name) + '">');
    } else {
      $img.addClass('no-img');
    }

    var html = '';
    item.modifiers.forEach(function (group, index) {
      var max = parseInt(group.max || 1, 10);
      var isRequired = !!group.required;
      html += '<details open class="yatoon-form-row yatoon-modifier-group' + (isRequired ? ' yatoon-required' : '') + '" data-modifier-group-index="' + index + '">';
      html += '<summary>' + escHtml(displayLabel(group.display_name || group.name)) + '<span class="yatoon-mod-badge' + (isRequired ? ' is-required' : '') + '">' + (isRequired ? wp.i18n.__("Required","yatoon-menu-online-ordering") : (max > 1 ? wp.i18n.__("Optional · up to ","yatoon-menu-online-ordering") + max : wp.i18n.__("Optional","yatoon-menu-online-ordering"))) + '</span><small class="yatoon-selection-count"></small></summary>';
      html += '<div class="yatoon-time-row" style="flex-wrap:wrap">';
      (group.options || []).forEach(function (option) {
        var type = max > 1 ? 'checkbox' : 'radio';
        html += '<label class="yatoon-time-opt" style="min-width:120px">';
        var isPref = (group.type === 'pref') ? ' data-pref="1"' : '';
        html += '<input type="' + type + '" name="yatoon_modifier_' + index + '"' + isPref + ' data-group-index="' + index + '" data-group-name="' + escHtml(group.name) + '" data-group-label="' + escHtml(displayLabel(group.display_name || group.name)) + '" data-option-label="' + escHtml(option.display_name || option.name) + '" data-option-name="' + escHtml(option.name) + '" data-option-price="' + escHtml(option.price || 0) + '">';
        html += '<span><i class="yatoon-opt-name">' + escHtml(option.display_name || option.name) + '</i>' + ((option.price || 0) > 0 ? '<i class="yatoon-opt-price">+' + money(option.price) + '</i>' : '') + '</span>';
        html += '</label>';
      });
      html += '</div></details>';
    });
    $('#yatoon-modal-modifiers').html(html);
    updateModalButton();
  }

  function collectModalModifiers() {
    var selected = [];
    $('#yatoon-modal-modifiers input:checked').each(function () {
      var $input = $(this);
      var groupName = $input.attr('data-group-name');
      var optionName = $input.attr('data-option-name');
      var optionPrice = parseFloat($input.attr('data-option-price') || '0');
      var existing = selected.find(function (group) { return group.group === groupName; });
      if (!existing) {
        existing = { group: groupName, display_group: $input.attr('data-group-label') || groupName, options: [] };
        selected.push(existing);
      }
      existing.options.push({ name: optionName, display_name: $input.attr('data-option-label') || optionName, price: optionPrice });
    });
    return selected;
  }

  $(document).on('change', '#yatoon-modal-modifiers input', function () {
    updateModalButton();
  });

  function validateModalSelection() {
    var valid = true;
    (state.modalItem.modifiers || []).forEach(function (group, index) {
      if (!group.required) return;
      var $group = $('#yatoon-modal-modifiers').find('[data-modifier-group-index="' + index + '"]');
      if (!$('#yatoon-modal-modifiers input[data-group-index="' + index + '"]:checked').length) {
        valid = false;
        $group.addClass('yatoon-required-error').prop('open',true);
      } else {
        $group.removeClass('yatoon-required-error');
      }
    });
    return valid;
  }

  function modalUnitPrice() {
    var extra = 0;
    collectModalModifiers().forEach(function (group) {
      (group.options || []).forEach(function (option) {
        extra += parseFloat(option.price || 0);
      });
    });
    return state.modalItem.basePrice + extra;
  }

  function updateModalButton() {
    if (!state.modalItem) return;
    (state.modalItem.modifiers||[]).forEach(function(group,index){var $group=$('#yatoon-modal-modifiers [data-modifier-group-index="'+index+'"]'),selected=$group.find('input:checked').length,max=parseInt(group.max||1,10);$group.find('.yatoon-selection-count').text(selected+' / '+max);$group.find('input[type=checkbox]:not(:checked)').prop('disabled',selected>=max);if(selected)$group.removeClass('yatoon-required-error');});
    var unit = modalUnitPrice();
    var total = unit * state.modalItem.qty;
    $('#yatoon-modal-price').text(money(unit));
    $('#yatoon-modal-add-btn')
      .prop('disabled', false)
      .text((window.yatoonMenu.texts && window.yatoonMenu.texts.add || wp.i18n.__("Add {qty} to order - ${total}","yatoon-menu-online-ordering"))
        .replace('{qty}', state.modalItem.qty)
        .replace('${total}', '{total}').replace('{total}', money(total)));
  }

  function addModalItemToCart() {
    if (!state.modalItem || !validateModalSelection()) return;
    if (accountRequiredForCheckout() && !state.auth.loggedIn) {
      closeModal();
      openAuthModal();
      showAuthMessage(wp.i18n.__("Please sign in or create an account before adding items to your order.","yatoon-menu-online-ordering"), true);
      showToast(wp.i18n.__("Please sign in to start your order.","yatoon-menu-online-ordering"));
      return;
    }
    // Keep the high-intent menu flow uninterrupted. Optional account prompts
    // belong at account entry points, never between choosing and adding food.
    var modifiers = collectModalModifiers();
    var unitPrice = modalUnitPrice();
    var item = {
      id: state.modalItem.id,
      name: state.modalItem.name,
      qty: state.modalItem.qty,
      basePrice: state.modalItem.basePrice,
      unitPrice: unitPrice,
      lineTotal: unitPrice * state.modalItem.qty,
      modifiers: modifiers,
      special_instructions: fieldVal('#yatoon-modal-special')
    };
    item.key = cartItemKey(item);
    var existing = state.cart.find(function (cartItem) { return cartItem.key === item.key; });
    if (existing) {
      existing.qty += item.qty;
      existing.lineTotal = existing.unitPrice * existing.qty;
    } else {
      state.cart.push(item);
    }
    trackCommerce('add_to_cart',[item]);
    document.dispatchEvent(new CustomEvent('yatoon:item-added',{detail:{id:item.id}}));
    resetStripePaymentElement();
    closeModal();
    saveCart();
    updateCartUI();
    refreshPreviewTotals();
    showToast(wp.i18n.sprintf(wp.i18n.__('%1$d × %2$s added to your order.','yatoon-menu-online-ordering'),item.qty,item.name));
  }

  function applyCartDelta(idx, delta) {
    var line = state.cart[idx];
    if (!line) return;
    line.qty += delta;
    line.lineTotal = line.unitPrice * line.qty;
    if (line.qty <= 0) state.cart.splice(idx, 1);
    saveCart();
    resetStripePaymentElement();
    updateCartUI();
    refreshPreviewTotals();
  }

  /** Going below one asks first, so a stray tap never drops a dish from the order. */
  function stepCartLine(idx, delta) {
    var line = state.cart[idx];
    if (!line) return;
    if (line.qty + delta > 0) { applyCartDelta(idx, delta); return; }
    showConfirm({
      title: wp.i18n.__("Remove this item?","yatoon-menu-online-ordering"),
      message: wp.i18n.sprintf(wp.i18n.__('%s will be removed from your order.','yatoon-menu-online-ordering'), line.name),
      confirmText: wp.i18n.__("Remove","yatoon-menu-online-ordering"),
      cancelText: wp.i18n.__("Keep","yatoon-menu-online-ordering"),
      onConfirm: function () { var i = state.cart.indexOf(line); if (i >= 0) applyCartDelta(i, -1); }
    });
  }

  function cartQtyForItem(id) {
    var n = 0;
    state.cart.forEach(function (line) { if (String(line.id) === String(id)) n += line.qty; });
    return n;
  }

  function lastCartIndexForItem(id) {
    for (var i = state.cart.length - 1; i >= 0; i--) { if (String(state.cart[i].id) === String(id)) return i; }
    return -1;
  }

  /** Dishes already in the order show a "- 1 +" control in place of the plain "+". */
  function syncCardSteppers() {
    $('.yatoon-item, .yatoon-feat-card').each(function () {
      var $card = $(this), $add = $card.find('.yatoon-item-add-circle, .yatoon-feat-add').first();
      if (!$add.length) return;
      var id = $card.attr('data-id'), qty = cartQtyForItem(id), $pill = $card.find('.yatoon-qty-pill').first();
      if (!qty) { $pill.remove(); $card.removeClass('yatoon-has-qty'); return; }
      if (!$pill.length) {
        $pill = $('<div class="yatoon-qty-pill"><button type="button" class="yatoon-qty-minus"></button><span class="yatoon-qty-num" aria-live="polite"></span></div>');
        $pill.on('click', function (e) { e.stopPropagation(); });
        $pill.find('.yatoon-qty-minus').attr('aria-label', wp.i18n.__("Decrease quantity","yatoon-menu-online-ordering")).text('−').on('click', function (e) {
          e.stopPropagation();
          var i = lastCartIndexForItem(id);
          if (i >= 0) stepCartLine(i, -1);
        });
        var cs = window.getComputedStyle($add[0]);
        $pill.css({ right: cs.right, bottom: cs.bottom });
        $add.before($pill);
      }
      $pill.find('.yatoon-qty-num').text(qty);
      $card.addClass('yatoon-has-qty');
    });
  }

  function updateCartUI() {
    notifyCartChanged();
    renderDesktopOrder();
    syncCardSteppers();
    var count = 0;
    var total = 0;
    state.cart.forEach(function (item) {
      count += item.qty;
      total += item.unitPrice * item.qty;
    });
    var showMobileCartBar = count > 0 && window.matchMedia && window.matchMedia('(max-width: 768px)').matches;
    $('#yatoon-fab').toggleClass('is-visible', showMobileCartBar).attr('aria-hidden', showMobileCartBar ? 'false' : 'true');
    $('body').toggleClass('yatoon-cart-active', count > 0);
    $('#yatoon-cart-icon-wrap').toggle(count > 0);
    $('#yatoon-fab-count, #yatoon-cart-icon-count').text(count);
    $('#yatoon-fab-items').text(count + ' ' + (count === 1 ? wp.i18n.__("item","yatoon-menu-online-ordering") : wp.i18n.__("items","yatoon-menu-online-ordering")));
    $('#yatoon-cart-icon-items').text(count + ' ' + (count === 1 ? wp.i18n.__("item","yatoon-menu-online-ordering") : wp.i18n.__("items","yatoon-menu-online-ordering")));
    $('#yatoon-fab-subtitle').text(state.cart.length ? wp.i18n.__("Review order","yatoon-menu-online-ordering") : wp.i18n.__("Cart empty","yatoon-menu-online-ordering"));
    $('#yatoon-cart-icon-total').text(money(total));
    $('#yatoon-fab-total, #yatoon-drawer-total').text(money(total));
    $('#yatoon-checkout-btn').prop('disabled', count === 0);
    $('#yatoon-fab-checkout').prop('disabled', count === 0);
    $('#yatoon-clear-cart').toggle(count > 0);
    $('#yatoon-share-cart').toggle(count > 0);
    $('.yatoon-drawer-foot').toggle(count > 0);

    var html = '';
    if (!state.cart.length) {
      html = ("<div class=\"yatoon-empty-state\"><div class=\"yatoon-empty-icon\">+</div><strong>"+""+escHtml(wp.i18n.__("Your order is empty","yatoon-menu-online-ordering"))+""+"</strong><p>"+""+escHtml(wp.i18n.__("Add dishes from the menu to start checkout.","yatoon-menu-online-ordering"))+""+"</p></div>");
    } else {
      state.cart.forEach(function (item, idx) {
        var modifiers = (item.modifiers || []).map(function (group) {
          return escHtml((group.display_group || group.group) + ': ' + group.options.map(function (option) { return option.display_name || option.name; }).join(', '));
        }).join('<br>');
        html += '<div class="yatoon-cart-row">';
        html += '<div><div class="yatoon-cart-name">' + escHtml(item.name) + '</div>';
        html += '<div class="yatoon-cart-price-sm">' + money(item.unitPrice) + ' each</div>';
        if (modifiers) html += '<div class="yatoon-cart-price-sm">' + modifiers + '</div>';
        if (item.special_instructions) html += '<div class="yatoon-cart-price-sm"><strong>' + escHtml(item.special_instructions) + '</strong></div>';
        html += '</div>';
        html += '<div class="yatoon-cart-qty-wrap"><button class="yatoon-cart-qty-btn" data-index="' + idx + ("\" data-delta=\"-1\" type=\"button\" aria-label=\""+""+escHtml(wp.i18n.__("Decrease quantity","yatoon-menu-online-ordering"))+""+"\">-</button><span>") + item.qty + '</span><button class="yatoon-cart-qty-btn" data-index="' + idx + ("\" data-delta=\"1\" type=\"button\" aria-label=\""+""+escHtml(wp.i18n.__("Increase quantity","yatoon-menu-online-ordering"))+""+"\">+</button></div>");
        html += '</div>';
      });
    }
    $('#yatoon-drawer-body').html(html);
    renderOrderReview();
    markFavoriteButtons();
    updatePrepEstimateUI();
    saveCart();
  }

  function cartSubtotal() {
    return state.cart.reduce(function (sum, item) {
      return sum + (parseFloat(item.unitPrice || 0) * parseInt(item.qty || 0, 10));
    }, 0);
  }

  function selectedTipAmount() {
    if (!$('#yatoon-tip-section').length || $('#yatoon-tip-section').is(':hidden')) {
      return '0';
    }
    var value = $('input[name="yatoon_tip"]:checked').val() || '0';
    if (value.indexOf('pct:') === 0) {
      var percent = parseFloat(value.replace('pct:', '')) || 0;
      return ((cartSubtotal() * percent) / 100).toFixed(2);
    }
    if (value === 'custom') {
      return Math.max(0, parseFloat(fieldVal('#yatoon-custom-tip') || '0') || 0).toFixed(2);
    }
    return '0';
  }

  function openDrawer() {
    $('#yatoon-checkout-overlay').removeClass('open').attr('aria-hidden', 'true');
    $('#yatoon-backdrop').addClass('open');
    $('#yatoon-drawer').addClass('open').attr('aria-hidden', 'false');
    lockBody('drawer');
    focusFirst($('#yatoon-drawer'));
  }

  function closeDrawer() {
    $('#yatoon-backdrop').removeClass('open');
    $('#yatoon-drawer').removeClass('open').attr('aria-hidden', 'true');
    unlockBody('drawer');
  }

  function showConfirm(options) {
    options = options || {};
    var $overlay = $('#yatoon-confirm-overlay');
    if (!$overlay.length) {
      if (options.onConfirm) options.onConfirm();
      return;
    }
    $('#yatoon-confirm-title').text(options.title || wp.i18n.__("Are you sure?","yatoon-menu-online-ordering"));
    $('#yatoon-confirm-message').text(options.message || '');
    $('#yatoon-confirm-ok').text(options.confirmText || wp.i18n.__("Confirm","yatoon-menu-online-ordering"));
    $('#yatoon-confirm-cancel').text(options.cancelText || wp.i18n.__("Cancel","yatoon-menu-online-ordering"));
    $overlay.addClass('open').attr('aria-hidden', 'false');
    lockBody('confirm');focusFirst($overlay);

    function close() {
      $overlay.removeClass('open').attr('aria-hidden', 'true');
      unlockBody('confirm');
      $('#yatoon-confirm-ok, #yatoon-confirm-cancel, #yatoon-confirm-overlay').off('.yatoonConfirm');
    }

    $('#yatoon-confirm-ok').on('click.yatoonConfirm', function () {
      close();
      if (options.onConfirm) options.onConfirm();
    });
    $('#yatoon-confirm-cancel').on('click.yatoonConfirm', function () {
      close();
      if (options.onCancel) options.onCancel();
    });
    $overlay.on('click.yatoonConfirm', function (e) {
      if (e.target === this) close();
    });
  }

  var bot = { token: '', widgetId: null, rendered: false, scriptAdded: false, failed: false };

  function botConfig() {
    var b = window.yatoonMenu && window.yatoonMenu.bot;
    return b && b.provider && b.siteKey ? b : null;
  }

  function botApi() {
    var cfg = botConfig();
    if (!cfg) return null;
    return cfg.provider === 'hcaptcha' ? window.hcaptcha : window.turnstile;
  }

  // Pay at pickup and every online payment (cards, wallets, PayPal) need the check.
  function botNeeded() {
    return !!botConfig();
  }

  function loadBotScript(done, failed) {
    var cfg = botConfig();
    var api = botApi();
    if (api && api.render) { done(); return; }
    if (!bot.scriptAdded) {
      bot.scriptAdded = true;
      var s = document.createElement('script');
      s.src = cfg.provider === 'hcaptcha'
        ? 'https://js.hcaptcha.com/1/api.js?render=explicit'
        : 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
      s.async = true;
      s.defer = true;
      document.head.appendChild(s);
    }
    var tries = 0;
    var timer = setInterval(function () {
      tries++;
      var a = botApi();
      if (a && a.render) { clearInterval(timer); done(); }
      else if (tries > 50) { clearInterval(timer); failed(); }
    }, motionTime(200));
  }

  function syncBotBox() {
    var $box = $('#yatoon-bot-box');
    if (!$box.length) return;
    if (!botNeeded()) { $box.hide(); return; }
    $box.show();
    if (bot.rendered) return;
    bot.rendered = true;
    loadBotScript(function () {
      var cfg = botConfig();
      var api = botApi();
      try {
        bot.widgetId = api.render($box.find('.yatoon-bot-widget')[0], {
          sitekey: cfg.siteKey,
          callback: function (t) {
            bot.token = t; bot.failed = false; $('#yatoon-bot-box .yatoon-bot-retry').remove();
            // The card form was waiting for this check: load it now.
            if (state.stripe && state.stripe.waitingForBot && $('input[name="yatoon_payment"]:checked').val() === 'card') { state.stripe.waitingForBot = false; initStripePaymentElement(); }
          },
          'expired-callback': function () { bot.token = ''; },
          'error-callback': function () { botUnavailable(); }
        });
      } catch (e) { bot.rendered = false; botUnavailable(); }
    }, function () { bot.rendered = false; botUnavailable(); });
  }

  // Configured verification is required, including when its script fails to load.
  function botUnavailable() {
    bot.token = '';
    if (!bot.failed) {
      bot.failed = true;
      var $retry = $('#yatoon-bot-box .yatoon-bot-retry');
      if (!$retry.length) {
        $retry = $('<button type="button" class="yatoon-bot-retry">').text(wp.i18n.__('Retry security check','yatoon-menu-online-ordering')).appendTo('#yatoon-bot-box');
        $retry.on('click',function(){ var api=botApi(); try { if(api&&api.remove&&bot.widgetId!==null)api.remove(bot.widgetId); } catch(err){} $('#yatoon-bot-box .yatoon-bot-widget').empty(); bot.widgetId=null; bot.rendered=false; bot.scriptAdded=false; bot.failed=false; $retry.remove(); syncBotBox(); });
      }
      showCheckoutAlert(wp.i18n.__("The security check could not load. Retry the check or contact the restaurant before ordering.","yatoon-menu-online-ordering"), true);
    }
  }

  function resetBot() {
    bot.token = '';
    var api = botApi();
    try { if (api && bot.widgetId !== null) api.reset(bot.widgetId); } catch (e) {}
  }

  function openCheckout() {
    refreshAvailableTimes();
    if (!state.cart.length) return;
    analyticsCheckoutItems=state.cart.map(function(item){return Object.assign({},item);});
    trackCommerce('begin_checkout',analyticsCheckoutItems);
    if (nonceIsStale()) refreshNonce();
    closeDrawer();
    renderOrderReview();
    refreshPreviewTotals();
    clearCheckoutAlert();
    $('#yatoon-toast').removeClass('is-visible');
    $('#yatoon-checkout-overlay').addClass('open').attr('aria-hidden', 'false');
    syncBotBox();
    lockBody('checkout');
    updateCheckoutAuthPrompt();
    focusFirst($('#yatoon-checkout-overlay'));
  }

  function accountRequiredForCheckout() {
    return parseInt(window.yatoonMenu.require_login_checkout, 10) === 1;
  }

  function customerAccountsEnabled() {
    return parseInt(window.yatoonMenu.account_enabled, 10) === 1 || accountRequiredForCheckout();
  }

  function updateCheckoutAuthPrompt() {
    var $prompt = $('#yatoon-checkout-auth-prompt');
    if (!$prompt.length) return;
    var shouldShow = accountRequiredForCheckout() && !state.auth.loggedIn;
    $prompt.toggleClass('is-visible', shouldShow);
    $('#yatoon-place-btn').prop('disabled', (shouldShow && accountRequiredForCheckout()) || state.previewStatus !== 'ready');
  }

  function renderOrderReview() {
    var html = '';
    state.cart.forEach(function (item) {
      html += '<div class="yatoon-review-row"><span>' + escHtml(item.name) + ' x' + item.qty + (item.special_instructions ? '<br><strong>' + escHtml(item.special_instructions) + '</strong>' : '') + '</span><span>' + money(item.unitPrice * item.qty) + '</span></div>';
    });
    $('#yatoon-order-review').html(html);
  }

  function buildFulfillmentOptions() {
    var html = '';
    var keys = Object.keys(window.yatoonMenu.fulfillment || {});
    keys.forEach(function (key, index) {
      html += '<label class="yatoon-time-opt"><input type="radio" name="yatoon_fulfillment" value="' + escHtml(key) + '"' + (index === 0 ? ' checked' : '') + '><span>' + escHtml(window.yatoonMenu.fulfillment[key]) + '</span></label>';
    });
    $('#yatoon-fulfillment-row').html(html);
    $('#yatoon-fulfillment-section').toggle(keys.length > 1);
    if (window.yatoonMenu.table_label && keys.indexOf('dinein') !== -1) {
      $('input[name="yatoon_fulfillment"][value="dinein"]').prop('checked', true);
      $('#yatoon-table-label').val(window.yatoonMenu.table_label);
    }
    updateFulfillmentFields();
  }

  function currentFulfillment() {
    return $('input[name="yatoon_fulfillment"]:checked').val() || Object.keys(window.yatoonMenu.fulfillment || {})[0] || 'pickup';
  }

  function updateFulfillmentFields() {
    var type = currentFulfillment();
    $('#yatoon-delivery-row').toggle(type === 'delivery');
    $('#yatoon-table-row').toggle(type === 'dinein');
    $('#yatoon-table-label').prop('required', type === 'dinein' && !!window.yatoonMenu.table_required);
    $('#yatoon-table-help').text(window.yatoonMenu.table_label
      ? wp.i18n.__('Please confirm your table number. You can change it if needed.', 'yatoon-menu-online-ordering')
      : (window.yatoonMenu.table_required
        ? wp.i18n.__('Enter the number shown on your table.', 'yatoon-menu-online-ordering')
        : wp.i18n.__('Table number is optional.', 'yatoon-menu-online-ordering')));
  }

  function updatePaymentFields() {
    syncContactFields();
    var $methods = $('input[name="yatoon_payment"]');
    $('#yatoon-payment-section').toggle($methods.length > 1);
  }

  function checkoutRequestId(provider) {
    var storage = safeStorage();
    var key = 'yatoonPaymentAttempt:' + provider + ':' + (window.yatoonMenu.location_key || 'main');
    var signature = JSON.stringify([(window.yatoonMenu.currency || {}).code, state.cart, state.appliedCoupon, currentFulfillment(), ($('input[name="yt_pickup_mode"]:checked').val() === 'later' ? fieldVal('#yatoon-time-val') : 'ASAP'), fieldVal('#yatoon-delivery-address'), fieldVal('#yatoon-delivery-postal'), fieldVal('#yatoon-table-label'), selectedTipAmount()]);
    var saved = storage ? parseJSON(storage.getItem(key), null) : null;
    if (saved && saved.signature === signature && saved.createdAt && Date.now() - saved.createdAt < (provider === 'cash' ? 24 * 60 * 60 * 1000 : 14 * 60 * 1000)) return saved.id;
    var id = window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : String(Date.now()) + '-' + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2);
    if (storage) storage.setItem(key, JSON.stringify({id: id, signature: signature, createdAt: Date.now()}));
    return id;
  }

  function clearPaymentRequestIds() {
    var storage = safeStorage();
    if (storage) ['cash', 'stripe', 'square', 'paypal'].forEach(function (provider) {
      storage.removeItem('yatoonPaymentAttempt:' + provider + ':' + (window.yatoonMenu.location_key || 'main'));
    });
  }

  function buildOrderPayload() {
    normalizePhoneInput();
    return {
      nonce: window.yatoonMenu.nonce,
      yatoon_language: window.yatoonMenu.customer_language || '',
      analytics_consent: analyticsConsent.analytics ? '1' : '0',
      analytics_session: window.yatoonMetricSession || '',
      analytics_device: window.matchMedia('(max-width:640px)').matches ? 'mobile' : 'desktop',
      items: JSON.stringify(state.cart.map(function (item) {
        return {
          id: item.id,
          qty: item.qty,
          special_instructions: item.special_instructions || '',
          modifiers: (item.modifiers || []).map(function (group) {
            return {
              group: group.group,
              options: group.options.map(function (option) { return option.name; })
            };
          })
        };
      })),
      customer_name: fieldVal('#yatoon-cust-name'),
      customer_phone: contactPhoneValue(),
      phone_country: fieldVal('#yatoon-phone-country'),
      customer_email: fieldVal('#yatoon-cust-email'),
      notes: fieldVal('#yatoon-cust-notes'),
      fulfillment_type: currentFulfillment(),
      pickup_time: $('input[name="yt_pickup_mode"]:checked').val() === 'later' ? $('#yatoon-time-val').val() : 'ASAP',
      delivery_address: fieldVal('#yatoon-delivery-address'),
      delivery_postal_code: fieldVal('#yatoon-delivery-postal'),
      table_label: currentFulfillment() === 'dinein' ? fieldVal('#yatoon-table-label') : '',
      location_key: window.yatoonMenu.location_key || '',
      payment_method: $('input[name="yatoon_payment"]:checked').val() || 'cash',
      bot_token: bot.token,
      yt_website: $('#yatoon-hp-website').val() || '',
      tip_amount: selectedTipAmount(),
      coupon_code: state.appliedCoupon,
      gift_card_code: state.giftCard || '',
      otp_token: state.otpToken,
      checkout_request_id: checkoutRequestId(({paypal:'paypal',square:'square',card:'stripe'})[$('input[name="yatoon_payment"]:checked').val()] || 'cash')
    };
  }

  function isValidEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email || '');
  }

  function showFieldError(selector, message) {
    var $field = $(selector);
    $('.yatoon-checkout-sheet [aria-invalid="true"]').removeAttr('aria-invalid');
    $('.yatoon-checkout-sheet .is-invalid').removeClass('is-invalid');
    $field.attr('aria-invalid', 'true').closest('.yatoon-form-row').addClass('is-invalid');
    showCheckoutAlert(message);
    $field.trigger('focus');
    if ($field[0] && typeof $field[0].scrollIntoView === 'function') {
      $field[0].scrollIntoView({ behavior: reducedMotion() ? 'auto' : 'smooth', block: 'center' });
    }
  }

  function validateCheckoutPayload(payload) {
    if (state.previewStatus !== 'ready') { showCheckoutAlert(wp.i18n.__('Confirm the order total before continuing.','yatoon-menu-online-ordering')); refreshPreviewTotals(); return false; }
    if ($('input[name="yt_pickup_mode"]:checked').val() === 'later' && !payload.pickup_time) { showCheckoutAlert(wp.i18n.__("Choose an available pickup time.","yatoon-menu-online-ordering")); $('#yatoon-slot-date').trigger('focus'); return false; }
    if (!state.cart.length) {
      $('#yatoon-coupon-status').text(wp.i18n.__("Your cart is empty.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
      return false;
    }
    if (accountRequiredForCheckout() && !state.auth.loggedIn) {
      updateCheckoutAuthPrompt();
      showCheckoutAlert(wp.i18n.__("Please sign in or create an account before placing this order.","yatoon-menu-online-ordering"));
      openAuthModal();
      showAuthMessage(wp.i18n.__("Please sign in or create an account before placing this order.","yatoon-menu-online-ordering"), true);
      return false;
    }
    if (!payload.customer_name) {
      showFieldError('#yatoon-cust-name', wp.i18n.__("Please enter your name.","yatoon-menu-online-ordering"));
      return false;
    }
    var contact=contactRequirements();
    if ((contact.email && !payload.customer_email) || (payload.customer_email && !isValidEmail(payload.customer_email))) {
      showFieldError('#yatoon-cust-email', wp.i18n.__("Please enter a valid email address.","yatoon-menu-online-ordering"));
      return false;
    }
    if (contact.phone && !payload.customer_phone) {
      showFieldError('#yatoon-cust-phone', wp.i18n.__("Please enter your phone number.","yatoon-menu-online-ordering"));
      return false;
    }
    if (!payload.customer_phone&&!payload.customer_email){showFieldError('#yatoon-cust-phone',wp.i18n.__("Provide a phone number or email so the restaurant can contact you.","yatoon-menu-online-ordering"));return false;}
    if (payload.customer_phone && !/^\+?[0-9 ()\-.]{7,25}$/.test(payload.customer_phone)){showFieldError('#yatoon-cust-phone',wp.i18n.__("Please enter a valid phone number.","yatoon-menu-online-ordering"));return false;}
    if (parseInt(window.yatoonMenu.otp_enabled, 10) === 1 && !payload.customer_phone) {
      $('#yatoon-cust-phone').focus();
      $('#yatoon-otp-status').text(wp.i18n.__("Please enter your phone number for SMS pickup updates.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
      return false;
    }
    return true;
  }

  var quoteRequest = null, quoteRevision = 0;
  function setQuoteState(status, message) {
    state.previewStatus = status;
    $('.yatoon-price-breakdown').attr('aria-busy',status === 'pending' ? 'true' : 'false');
    var $feedback = $('#yatoon-total-feedback').empty().prop('hidden',true);
    if (status !== 'ready') $('#yatoon-place-btn').removeAttr('data-total');
    if (status === 'pending') $('#yatoon-price-summary-total').text(wp.i18n.__('Checking…','yatoon-menu-online-ordering'));
    if (status === 'error' || status === 'waiting') {
      $('#yatoon-price-summary-total').text(status === 'error' ? wp.i18n.__('Unavailable','yatoon-menu-online-ordering') : wp.i18n.__('Select time','yatoon-menu-online-ordering'));
      $('<span>').text(message).appendTo($feedback);
      if (status === 'error') $('<button type="button" id="yatoon-retry-total"></button>').text(wp.i18n.__('Retry total','yatoon-menu-online-ordering')).appendTo($feedback);
      $feedback.prop('hidden',false);
    }
    var needsLogin = accountRequiredForCheckout() && !state.auth.loggedIn;
    $('#yatoon-place-btn').prop('disabled',needsLogin || (state.cart.length > 0 && status !== 'ready'));
  }

  function refreshPreviewTotals(showStatus) {
    var revision = ++quoteRevision;
    if (quoteRequest) { quoteRequest.abort(); quoteRequest = null; }
    if (!state.cart.length) { $('#yatoon-order-totals').empty(); setQuoteState('idle'); return; }
    if ($('input[name="yt_pickup_mode"]:checked').val() === 'later' && !fieldVal('#yatoon-time-val')) {
      setQuoteState('waiting',wp.i18n.__('Choose an available pickup time to calculate your total.','yatoon-menu-online-ordering')); return;
    }
    if (!window.yatoonMenu || !window.yatoonMenu.ajaxurl) {
      setQuoteState('error',wp.i18n.__('Checkout is not ready. Please refresh the page.','yatoon-menu-online-ordering')); return;
    }
    setQuoteState('pending');
    var $couponBtn = $('#yatoon-coupon-apply');
    $couponBtn.prop('disabled',!!showStatus).text(showStatus ? wp.i18n.__('Checking...','yatoon-menu-online-ordering') : wp.i18n.__('Apply','yatoon-menu-online-ordering'));
    function sendPreview(retried) {
      if (revision !== quoteRevision) return;
      quoteRequest = $.ajax({url:window.yatoonMenu.ajaxurl,type:'POST',dataType:'json',timeout:8000,data:$.extend({action:'yatoon_preview_order'},buildOrderPayload())})
      .done(function (res) {
        if (revision !== quoteRevision) return;
        if (!res || !res.success || !res.data || !res.data.totals || !isFinite(Number(res.data.totals.total))) {
          var error = res && typeof res.data === 'string' ? res.data : wp.i18n.__('Could not calculate the total. Please try again.','yatoon-menu-online-ordering');
          if (showStatus) $('#yatoon-coupon-status').text(error).css('color','#e53e3e').removeClass('applied');
          if (state.appliedCoupon) { state.appliedCoupon=''; saveCart(); refreshPreviewTotals(false); return; }
          setQuoteState('error',error); return;
        }
        setQuoteState('ready');
      state.totals = res.data.totals;
      $('#yatoon-price-summary-total').text(money(res.data.totals.total));
      if ($('input[name="yatoon_payment"]:checked').val() === 'square') {
        resetSquarePayment();
        initSquarePayment().catch(function () {});
      }
      saveCart();
      var deliveryInfo = '';
      if (res.data.delivery && res.data.delivery.zone) {
        deliveryInfo = ("<div class=\"yatoon-review-row\"><span>"+""+escHtml(wp.i18n.__("Delivery Zone","yatoon-menu-online-ordering"))+""+"</span><span>") + escHtml(res.data.delivery.zone + (res.data.delivery.eta ? ' (' + res.data.delivery.eta + ')' : '')) + '</span></div>';
      }
      var taxIncluded = !!Number(res.data.totals.tax_inclusive || 0);
      var giftUsed = parseFloat(res.data.totals.gift_card || 0);
      var giftCovers = giftUsed > 0 && parseFloat(res.data.totals.total || 0) <= 0;
      var giftState = res.data.gift_card;
      if (giftState && giftState.status === 'error') {
        state.giftCard = '';
        $('#yatoon-gift-card-status').removeClass('is-applied').addClass('is-error').text(giftState.message || '');
      } else if (giftState && giftState.status === 'applied') {
        $('#yatoon-gift-card-status').removeClass('is-error').addClass('is-applied').text(giftState.message || '');
      }
      $('#yatoon-payment-section').prop('hidden', giftCovers);
      if (giftCovers) { $('input[name="yatoon_payment"][value="cash"]').prop('checked', true); }
      var tipInfo = parseFloat(res.data.totals.tip || 0) > 0
        ? ("<div class=\"yatoon-review-row\"><span>"+""+escHtml(wp.i18n.__("Tip","yatoon-menu-online-ordering"))+""+"</span><span>") + money(res.data.totals.tip) + '</span></div>'
        : '';
      $('#yatoon-order-totals').html(
        ("<div class=\"yatoon-review-row\"><span>"+""+escHtml(wp.i18n.__("Subtotal","yatoon-menu-online-ordering"))+""+"</span><span>") + money(res.data.totals.subtotal) + '</span></div>' +
        (parseFloat(res.data.totals.discount || 0) > 0 ? ("<div class=\"yatoon-review-row\"><span>"+""+escHtml(wp.i18n.__("Discount","yatoon-menu-online-ordering"))+""+"</span><span>-") + money(res.data.totals.discount) + '</span></div>' : '') +
        feeRows(res.data.totals) +
        (!taxIncluded && parseFloat(res.data.totals.tax || 0) > 0 ? reviewRow(wp.i18n.__("Tax","yatoon-menu-online-ordering"), money(res.data.totals.tax)) : '') +
        tipInfo +
        (giftUsed > 0 ? '<div class="yatoon-review-row yatoon-review-gift"><span>' + escHtml(wp.i18n.__("Gift card","yatoon-menu-online-ordering")) + '</span><span>-' + money(res.data.totals.gift_card) + '</span></div>' : '') +
        deliveryInfo +
        ("<div class=\"yatoon-review-total\"><span>"+""+escHtml(wp.i18n.__("Total","yatoon-menu-online-ordering"))+""+"</span><span>") + money(res.data.totals.total) + '</span></div>' +
        (taxIncluded && parseFloat(res.data.totals.tax || 0) > 0 ? '<div class="yatoon-review-row yatoon-review-tax-included"><span>' + escHtml(wp.i18n.__("Includes tax","yatoon-menu-online-ordering")) + '</span><span>' + money(res.data.totals.tax) + '</span></div>' : '')
      );
      $('#yatoon-place-btn').attr('data-total', money(res.data.totals.total));
      if (showStatus) {
        if (res.data.coupon_code) {
          $('#yatoon-coupon-status').text(res.data.coupon_code + wp.i18n.__(" applied","yatoon-menu-online-ordering")).css('color', '').addClass('applied');
        } else if (state.appliedCoupon) {
          $('#yatoon-coupon-status').text(wp.i18n.__("No discount matched that code.","yatoon-menu-online-ordering")).css('color', '#64748b').removeClass('applied');
        }
      }
      if (!showStatus && state.appliedCoupon && res.data.coupon_code) {
        $('#yatoon-coupon-status').text(res.data.coupon_code + wp.i18n.__(" applied","yatoon-menu-online-ordering")).css('color', '').addClass('applied');
      }

      })
      .fail(function (xhr, status) {
        if (revision !== quoteRevision || status === 'abort') return;
        if (!retried && (xhr.status === 403 || String(xhr.responseText).trim() === '-1')) {
          refreshNonce(function () { sendPreview(true); },true); return;
        }
        var message = ajaxFailureMessage(xhr,wp.i18n.__('Could not calculate the total. Check your connection and retry.','yatoon-menu-online-ordering'));
        setQuoteState('error',message);
        if (showStatus) $('#yatoon-coupon-status').text(message).css('color','#e53e3e').removeClass('applied');
      })
      .always(function () {
        if (revision !== quoteRevision) return;
        quoteRequest = null;
        $couponBtn.prop('disabled',false).text(wp.i18n.__('Apply','yatoon-menu-online-ordering'));
      });
    }
    whenNonceFresh(function () { sendPreview(false); });
  }

  function ajaxFailureMessage(xhr, fallback) {
    if (xhr && xhr.responseJSON && xhr.responseJSON.data) {
      return xhr.responseJSON.data;
    }
    if (xhr && xhr.responseText) {
      var text = String(xhr.responseText).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
      if (text === '-1') return wp.i18n.__("Checkout session expired. Please try again.","yatoon-menu-online-ordering");
      if (text === '0') return wp.i18n.__("The checkout request did not reach the order handler. Please refresh and try again.","yatoon-menu-online-ordering");
      if (text && text !== '0' && text !== '-1') return text.substring(0, 180);
    }
    if (xhr && xhr.status) {
      if (xhr.status === 403) return wp.i18n.__("Checkout session expired or was blocked. Please try again, or refresh the page if it keeps happening.","yatoon-menu-online-ordering");
      if (xhr.status >= 500) return wp.i18n.__("The server hit an error while placing the order. Please check the site error log or try again.","yatoon-menu-online-ordering");
      return (fallback || wp.i18n.__("Something went wrong. Please try again.","yatoon-menu-online-ordering")) + ' (HTTP ' + xhr.status + ')';
    }
    return fallback || wp.i18n.__("Something went wrong. Please try again.","yatoon-menu-online-ordering");
  }

  function showCheckoutAlert(message, info) {
    var $alert = $('#yatoon-checkout-alert');
    if (!$alert.length) return;
    $alert.toggleClass('is-info', !!info).text(message).show();
  }

  function clearCheckoutAlert() {
    $('#yatoon-checkout-alert').hide().removeClass('is-info').text('');
  }

  function showOrderSuccess(data, detail) {
    clearPaymentRequestIds();
    if (data.attention) detail = wp.i18n.__("Payment received. Your order needs restaurant review. Please contact the restaurant and do not pay again.","yatoon-menu-online-ordering");
    data = data || {};
    var total = data.total != null ? data.total : (state.totals && state.totals.total);
    trackConfirmedOrder(data,total);
    var pickup = data.pickup_display || data.pickup_time || wp.i18n.__('ASAP','yatoon-menu-online-ordering');
    var number = data.order_number || '--';
    $('#yatoon-success-msg').text(data.attention ? wp.i18n.__("Payment received — restaurant review needed.","yatoon-menu-online-ordering") : wp.i18n.sprintf(wp.i18n.__('Order #%s received.','yatoon-menu-online-ordering'),number));
    $('#yatoon-success-order').text('#' + number);
    $('#yatoon-success-pickup').text(pickup);
    var currentCurrency = (window.yatoonMenu.currency || {}).code;
    var successTotal = data.currency && data.currency !== currentCurrency ? (data.total_label || String(total) + ' ' + data.currency) : money(total);
    $('#yatoon-success-total').text(successTotal);
    state.cart = []; state.appliedCoupon = ''; state.giftCard = ''; $('#yatoon-gift-card-code').val(''); $('#yatoon-gift-card-status').removeClass('is-error is-applied').text(''); saveCart(); updateCartUI();
    $('#yatoon-success-detail').text(detail || wp.i18n.__("Order received. Please keep this number and check the tracking page for restaurant updates.","yatoon-menu-online-ordering"));
    if (data.status_url) {
      $('#yatoon-status-link').attr('href', data.status_url).css('display', 'inline-flex');
    } else {
      $('#yatoon-status-link').hide();
    }
    $('#yatoon-checkout-overlay').removeClass('open').attr('aria-hidden', 'true');
    unlockBody('checkout');
    $('#yatoon-success-overlay').show().attr('aria-hidden','false');
    lockBody('success');
    focusFirst($('#yatoon-success-overlay'));
  }

  function resetStripePaymentElement() {
    if (state.stripe.paymentElement) {
      try { state.stripe.paymentElement.unmount(); } catch (err) {}
    }
    if (state.stripe.expressElement) {
      try { state.stripe.expressElement.unmount(); } catch (err) {}
    }
    state.stripe.elements = null;
    state.stripe.expressElement = null;
    state.stripe.paymentElement = null;
    state.stripe.paymentIntent = '';
    state.stripe.clientSecret = '';
    $('#yatoon-stripe-payment-element').empty();
    $('#yatoon-express-checkout-element').empty();
    $('#yatoon-express-checkout-wrap').hide();
  }

  function storePendingStripePayment(method) {
    return $.post(window.yatoonMenu.ajaxurl, $.extend({
      action: 'yatoon_store_pending_payment',
      payment_intent_id: state.stripe.paymentIntent,
      payment_method: method || 'card'
    }, buildOrderPayload()));
  }

  var paymentSdkLoads={};
  function loadPaymentSdk(name){
    if((name==='stripe'&&window.Stripe)||(name==='square'&&window.Square))return $.Deferred().resolve().promise();
    if(paymentSdkLoads[name])return paymentSdkLoads[name];
    var deferred=$.Deferred(),url=(window.yatoonMenu.payment_sdks||{})[name];paymentSdkLoads[name]=deferred.promise();
    if(!url){deferred.reject(new Error(wp.i18n.__("The selected payment service is unavailable.","yatoon-menu-online-ordering")));return paymentSdkLoads[name];}
    var script=document.createElement('script'),done=false,timer=setTimeout(function(){finish(new Error(wp.i18n.__("Payment service timed out. Please retry.","yatoon-menu-online-ordering")));},20000);
    function finish(err){if(done)return;done=true;clearTimeout(timer);if(err){delete paymentSdkLoads[name];deferred.reject(err);}else deferred.resolve();}
    script.src=url;script.async=true;script.onload=function(){finish();};script.onerror=function(){finish(new Error(wp.i18n.__("Payment service could not load. Please retry.","yatoon-menu-online-ordering")));};document.head.appendChild(script);return paymentSdkLoads[name];
  }

  function initStripePaymentElement() {
    if ($('input[name="yatoon_payment"]:checked').val() !== 'card') {
      return $.Deferred().reject().promise();
    }
    if (!window.yatoonMenu.stripe_pub_key) {
      $('#yatoon-stripe-status').text(wp.i18n.__("Stripe is not configured yet.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
      return $.Deferred().reject().promise();
    }
    if (!paymentContactReady()) {
      $('#yatoon-stripe-status').text(wp.i18n.__("Enter your contact details and complete phone verification to load secure payment.","yatoon-menu-online-ordering"));
      return $.Deferred().reject().promise();
    }
    if (botNeeded() && !bot.token) {
      state.stripe.waitingForBot = true;
      $('#yatoon-stripe-status').text(wp.i18n.__("Complete the security check below to load secure payment.","yatoon-menu-online-ordering")).css('color', '#64748b');
      syncBotBox();
      return $.Deferred().reject().promise();
    }
    if(!window.Stripe){return loadPaymentSdk('stripe').then(initStripePaymentElement,function(error){$('#yatoon-stripe-status').text(error.message);return $.Deferred().reject(error).promise();});}
    if (state.stripe.elements && state.stripe.paymentElement) {
      return $.Deferred().resolve().promise();
    }
    if (state.stripe.loading) return state.stripe.loading;

    var deferred = $.Deferred();
    state.stripe.loading = deferred.promise();
    $('#yatoon-stripe-status').text(wp.i18n.__("Loading secure payment...","yatoon-menu-online-ordering")).css('color', '#64748b');
    state.stripe.client = state.stripe.client || window.Stripe(window.yatoonMenu.stripe_pub_key);

    $.post(window.yatoonMenu.ajaxurl, $.extend({ action: 'yatoon_stripe_intent' }, buildOrderPayload()))
      .done(function (res) {
        if (!res || !res.success) {
          $('#yatoon-stripe-status').text((res && res.data) || wp.i18n.__("Could not load secure payment.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
          // The check may have expired: get one fresh token and retry once, never in a loop.
          if (botNeeded() && !state.stripe.botRetried) { state.stripe.botRetried = true; state.stripe.waitingForBot = true; resetBot(); }
          deferred.reject();
          return;
        }
        state.stripe.botRetried = false;
        resetStripePaymentElement();
        state.stripe.clientSecret = res.data.client_secret;
        state.stripe.paymentIntent = res.data.payment_intent;
        state.stripe.elements = state.stripe.client.elements({
          clientSecret: state.stripe.clientSecret,
          appearance: {
            theme: 'stripe',
            variables: {
              colorPrimary: '#111827',
              borderRadius: '14px',
              fontFamily: wp.i18n.__("Nunito, system-ui, sans-serif","yatoon-menu-online-ordering")
            }
          }
        });
        state.stripe.paymentElement = state.stripe.elements.create('payment', {
          layout: 'accordion',
          wallets: {
            applePay: parseInt(window.yatoonMenu.stripe_wallets, 10) === 0 ? 'never' : 'auto',
            googlePay: parseInt(window.yatoonMenu.stripe_wallets, 10) === 0 ? 'never' : 'auto'
          },
          defaultValues: {
            billingDetails: {
              name: fieldVal('#yatoon-cust-name'),
              email: fieldVal('#yatoon-cust-email'),
              phone: contactPhoneValue()
            }
          }
        });
        if ($('#yatoon-express-checkout-element').length && state.stripe.elements.create) {
          state.stripe.expressElement = state.stripe.elements.create('expressCheckout', {
            buttonTheme: {
              applePay: 'black',
              googlePay: 'black'
            },
            buttonType: {
              applePay: 'plain',
              googlePay: 'plain'
            },
            wallets: {
              applePay: 'auto',
              googlePay: 'auto'
            }
          });
          state.stripe.expressElement.on('ready', function (event) {
            if (event && event.availablePaymentMethods) {
              $('#yatoon-express-checkout-wrap').show();
            }
          });
          state.stripe.expressElement.on('confirm', function (event) {
            var walletMethod = (event && event.expressPaymentType) || 'card';
            $('#yatoon-stripe-status').text(wp.i18n.__("Processing secure wallet payment...","yatoon-menu-online-ordering")).css('color', '#64748b');
            storePendingStripePayment(walletMethod).done(function (res) {
              if (!res || !res.success) {
                var prepMessage = (res && res.data) || wp.i18n.__("Could not prepare your order for payment.","yatoon-menu-online-ordering");
                $('#yatoon-stripe-status').text(prepMessage).css('color', '#e53e3e');
                showCheckoutAlert(prepMessage);
                return;
              }
              state.stripe.client.confirmPayment({
                elements: state.stripe.elements,
                confirmParams: {
                  return_url: window.location.href
                },
                redirect: 'if_required'
              }).then(function (result) {
                if (result.error) {
                  var paymentMessage = result.error.message || wp.i18n.__("Payment was not completed.","yatoon-menu-online-ordering");
                  $('#yatoon-stripe-status').text(paymentMessage).css('color', '#e53e3e');
                  showCheckoutAlert(paymentMessage);
                  return;
                }
                var intent = result.paymentIntent || {};
                if (intent.status === 'succeeded') {
                  finishPaidOrder(intent.id, walletMethod, $('#yatoon-place-btn'), wp.i18n.__("Pay & Place Order","yatoon-menu-online-ordering"));
                } else {
                  $('#yatoon-stripe-status').text(wp.i18n.__("Payment status: ","yatoon-menu-online-ordering") + (intent.status || wp.i18n.__("processing","yatoon-menu-online-ordering")) + wp.i18n.__(". Please wait a moment.","yatoon-menu-online-ordering")).css('color', '#64748b');
                }
              });
            }).fail(function (xhr) {
              var message = ajaxFailureMessage(xhr, wp.i18n.__("Could not prepare your order for payment.","yatoon-menu-online-ordering"));
              $('#yatoon-stripe-status').text(message).css('color', '#e53e3e');
              showCheckoutAlert(message);
            });
          });
          state.stripe.expressElement.mount('#yatoon-express-checkout-element');
        }
        state.stripe.paymentElement.mount('#yatoon-stripe-payment-element');
        $('#yatoon-stripe-status').text('').css('color', '');
        deferred.resolve();
      })
      .fail(function (xhr) {
        $('#yatoon-stripe-status').text(ajaxFailureMessage(xhr, wp.i18n.__("Could not load secure payment.","yatoon-menu-online-ordering"))).css('color', '#e53e3e');
        deferred.reject();
      })
      .always(function () {
        state.stripe.loading = null;
      });

    return deferred.promise();
  }

  function finishPaidOrder(paymentIntentId, method, $btn, placeText) {
    $.post(window.yatoonMenu.ajaxurl, {
      action: 'yatoon_stripe_confirm',
      nonce: window.yatoonMenu.nonce,
      payment_intent_id: paymentIntentId,
      payment_method: method || 'card'
    })
      .done(function (res) {
        if (!res || !res.success) {
          var confirmMessage = (res && res.data) || wp.i18n.__("Payment completed, but order confirmation failed. Please contact the restaurant.","yatoon-menu-online-ordering");
          $('#yatoon-stripe-status').text(confirmMessage).css('color', '#e53e3e');
          showCheckoutAlert(confirmMessage);
          return;
        }
        showOrderSuccess(res.data, wp.i18n.__("Payment received. Estimated pickup: ","yatoon-menu-online-ordering") + (res.data.pickup_display || res.data.pickup_time || wp.i18n.__('ASAP','yatoon-menu-online-ordering')));
        state.cart = [];
        state.appliedCoupon = '';
        resetStripePaymentElement();
        updateCartUI();
        if (state.auth.loggedIn) fetchAccountData();
      })
      .fail(function (xhr) {
        var message = ajaxFailureMessage(xhr, wp.i18n.__("Payment completed, but order confirmation failed. Please contact the restaurant.","yatoon-menu-online-ordering"));
        $('#yatoon-stripe-status').text(message).css('color', '#e53e3e');
        showCheckoutAlert(message);
      })
      .always(function () {
        $btn.prop('disabled', false).text(placeText);
      });
  }

  function placeStripeOrder() {
    var payload = buildOrderPayload();
    if (!validateCheckoutPayload(payload)) return;
    if ($('input[name="yt_pickup_mode"]:checked').val() === 'later' && !$('#yatoon-time-val').val()) {
      $('#yatoon-coupon-status').text(wp.i18n.__("Please choose a requested time.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
      showCheckoutAlert(wp.i18n.__("Please choose a requested time before placing the order.","yatoon-menu-online-ordering"));
      return;
    }
    if (parseInt(window.yatoonMenu.otp_enabled, 10) === 1 && !state.phoneVerified) {
      $('#yatoon-otp-status').text(wp.i18n.__("Please verify your phone number first.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
      showCheckoutAlert(wp.i18n.__("Please verify your phone number first.","yatoon-menu-online-ordering"));
      return;
    }

    var placeText = wp.i18n.__("Pay & Place Order","yatoon-menu-online-ordering");
    var $btn = $('#yatoon-place-btn').prop('disabled', true).text(wp.i18n.__("Processing payment...","yatoon-menu-online-ordering"));
    initStripePaymentElement().done(function () {
      storePendingStripePayment('card')
        .done(function (res) {
          if (!res || !res.success) {
            var prepMessage = (res && res.data) || wp.i18n.__("Could not prepare your order for payment.","yatoon-menu-online-ordering");
            $('#yatoon-stripe-status').text(prepMessage).css('color', '#e53e3e');
            showCheckoutAlert(prepMessage);
            $btn.prop('disabled', false).text(placeText);
            return;
          }
          state.stripe.client.confirmPayment({
            elements: state.stripe.elements,
            confirmParams: {
              return_url: window.location.href
            },
            redirect: 'if_required'
          }).then(function (result) {
            if (result.error) {
              var paymentMessage = result.error.message || wp.i18n.__("Payment was not completed.","yatoon-menu-online-ordering");
              $('#yatoon-stripe-status').text(paymentMessage).css('color', '#e53e3e');
              showCheckoutAlert(paymentMessage);
              $btn.prop('disabled', false).text(placeText);
              return;
            }
            var intent = result.paymentIntent || {};
            if (intent.status === 'succeeded') {
              finishPaidOrder(intent.id, 'card', $btn, placeText);
            } else {
              $('#yatoon-stripe-status').text(wp.i18n.__("Payment status: ","yatoon-menu-online-ordering") + (intent.status || wp.i18n.__("processing","yatoon-menu-online-ordering")) + wp.i18n.__(". Please wait a moment.","yatoon-menu-online-ordering")).css('color', '#64748b');
              $btn.prop('disabled', false).text(placeText);
            }
          });
        })
        .fail(function (xhr) {
          var message = ajaxFailureMessage(xhr, wp.i18n.__("Could not prepare your order for payment.","yatoon-menu-online-ordering"));
          $('#yatoon-stripe-status').text(message).css('color', '#e53e3e');
          showCheckoutAlert(message);
          $btn.prop('disabled', false).text(placeText);
        });
    }).fail(function () {
      $btn.prop('disabled', false).text(placeText);
    });
  }



  function squareRequestKey() { return false; }


  function resetSquarePayment() {
    ['card', 'applePay'].forEach(function (name) {
      var method = state.square[name];
      if (method && typeof method.destroy === 'function') {
        try { method.destroy(); } catch (error) {}
      }
      state.square[name] = null;
    });
    state.square.generation = (state.square.generation || 0) + 1;
    state.square.payments = null;
    state.square.loading = null;
    state.square.idempotencyKey = '';
    $('#yatoon-square-card').empty();
    $('#yatoon-square-apple-pay, #yatoon-square-divider').hide();
  }

  async function initSquarePayment() {
    var config = window.yatoonMenu.square || {};
    if (!config.enabled || !window.Square || !config.applicationId || !config.locationId) {
      throw new Error(wp.i18n.__("Square is not configured yet.","yatoon-menu-online-ordering"));
    }
    if (state.square.card) return state.square;
    if (state.square.loading) return state.square.loading;

    $('#yatoon-square-status').text(wp.i18n.__("Loading secure Square checkout...","yatoon-menu-online-ordering")).css('color', '#64748b');
    var generation = state.square.generation = (state.square.generation || 0) + 1;
    var stale = function () { return state.square.generation !== generation; };
    state.square.loading = (async function () {
      var payments = window.Square.payments(config.applicationId, config.locationId);
      var card = await payments.card();
      if (stale()) { try { card.destroy(); } catch (error) {} return state.square; }
      state.square.payments = payments;
      state.square.card = card;
      await state.square.card.attach('#yatoon-square-card');
      if (stale()) { return state.square; }

      var currency = window.yatoonMenu.currency || {};
      var request = state.square.payments.paymentRequest({
        countryCode: config.countryCode || "US",
        currencyCode: currency.code || 'USD',
        total: {
          amount: String((state.totals && state.totals.total) || '0.00'),
          label: wp.i18n.__("Order total","yatoon-menu-online-ordering")
        }
      });
      try {
        var applePay = await state.square.payments.applePay(request);
        if (stale()) { try { applePay.destroy(); } catch (error) {} return state.square; }
        state.square.applePay = applePay;
        $('#yatoon-square-apple-pay, #yatoon-square-divider').show();
      } catch (error) {
        if (!stale()) state.square.applePay = null;
      }
      $('#yatoon-square-status').text('').css('color', '');
      return state.square;
    })();

    try {
      return await state.square.loading;
    } catch (error) {
      if (!stale()) {
        resetSquarePayment();
        $('#yatoon-square-status').text(error.message || wp.i18n.__("Square checkout could not load.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
      }
      throw error;
    } finally {
      if (!stale()) state.square.loading = null;
    }
  }

  function squareVerificationToken() { return false; }


  function placeSquareOrder() { return false; }


  $(document).on('click', '#yatoon-square-apple-pay', function () {
    placeSquareOrder('applePay');
  });

  function placeOrder() {
    var paidByGiftCard = state.giftCard && state.totals && parseFloat(state.totals.gift_card || 0) > 0 && parseFloat(state.totals.total || 0) <= 0;
    if (paidByGiftCard) { $('input[name="yatoon_payment"][value="cash"]').prop('checked', true); }
    if (!paidByGiftCard && $('input[name="yatoon_payment"]:checked').val() === 'card') {
      placeStripeOrder();
      return;
    }
    if (!paidByGiftCard && $('input[name="yatoon_payment"]:checked').val() === 'square') {
      placeSquareOrder('card');
      return;
    }
    var payload = buildOrderPayload();
    if (!validateCheckoutPayload(payload)) return;
    if (($('#yatoon-coupon-code').val() || '').trim() && !state.appliedCoupon) {
      $('#yatoon-coupon-status').text(wp.i18n.__("Coupon was not applied. Continuing without a discount.","yatoon-menu-online-ordering")).css('color', '#64748b').removeClass('applied');
      showCheckoutAlert(wp.i18n.__("Coupon was not applied, so this order will continue without a discount.","yatoon-menu-online-ordering"), true);
    }
    if ($('input[name="yt_pickup_mode"]:checked').val() === 'later' && !$('#yatoon-time-val').val()) {
      $('#yatoon-coupon-status').text(wp.i18n.__("Please choose a requested time.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
      showCheckoutAlert(wp.i18n.__("Please choose a requested time before placing the order.","yatoon-menu-online-ordering"));
      return;
    }
    if (parseInt(window.yatoonMenu.otp_enabled, 10) === 1 && !state.phoneVerified) {
      $('#yatoon-otp-status').text(wp.i18n.__("Please verify your phone number first.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
      showCheckoutAlert(wp.i18n.__("Please verify your phone number first.","yatoon-menu-online-ordering"));
      return;
    }
    if (!window.yatoonMenu || !window.yatoonMenu.ajaxurl) {
      $('#yatoon-coupon-status').text(wp.i18n.__("Checkout is not ready. Please refresh the page.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
      showCheckoutAlert(wp.i18n.__("Checkout is not ready. Please refresh the page and try again.","yatoon-menu-online-ordering"));
      return;
    }
    if (botNeeded() && !bot.token) {
      showCheckoutAlert(wp.i18n.__("Please complete the security check above before placing your order.","yatoon-menu-online-ordering"));
      return;
    }
    var placeText = (window.yatoonMenu.texts && window.yatoonMenu.texts.place) || wp.i18n.__("Place Order","yatoon-menu-online-ordering");
    var $btn = $('#yatoon-place-btn').prop('disabled', true).text(wp.i18n.__("Placing order...","yatoon-menu-online-ordering"));
    $.post(window.yatoonMenu.ajaxurl, $.extend({ action: 'yatoon_place_order' }, payload))
      .done(function (res) {
      if (!res.success) {
        $('#yatoon-coupon-status').text(res.data || wp.i18n.__("Could not place your order.","yatoon-menu-online-ordering")).css('color', '#e53e3e');
        showCheckoutAlert(res.data || wp.i18n.__("Could not place your order. Please review the details and try again.","yatoon-menu-online-ordering"));
        return;
      }
      showOrderSuccess(res.data, wp.i18n.__("Estimated pickup: ","yatoon-menu-online-ordering") + (res.data.pickup_display || res.data.pickup_time || wp.i18n.__('ASAP','yatoon-menu-online-ordering')));
      state.cart = [];
      state.appliedCoupon = '';
      saveCart();
      updateCartUI();
      if (state.auth.loggedIn) {
        fetchAccountData();
      }
      })
      .fail(function (xhr) {
        var message = ajaxFailureMessage(xhr, wp.i18n.__("Could not place your order. Please try again.","yatoon-menu-online-ordering"));
        $('#yatoon-coupon-status').text(message).css('color', '#e53e3e');
        showCheckoutAlert(message);
      })
      .always(function () {
        $btn.prop('disabled', false).text(placeText);
        if (botNeeded()) resetBot();
      });
  }

  function sendOtp() { return false; }


  function verifyOtp() { return false; }


  function updatePhoneVerificationUI() {
    $('#yatoon-phone-verified').toggle(state.phoneVerified);
    $('#yatoon-otp-row').toggle(!state.phoneVerified && state.otpSent);
    if (state.phoneVerified) {
      $('#yatoon-send-otp-btn').hide();
      $('#yatoon-otp-row').hide();
      $('#yatoon-otp-status').text(wp.i18n.__("Phone verified.","yatoon-menu-online-ordering")).css('color', '#2d7a00');
    } else if (parseInt(window.yatoonMenu.otp_enabled, 10) === 1) {
      $('#yatoon-send-otp-btn').show();
    }
  }

  function initAuth() {
    if (!$('#yatoon-auth-overlay').length) return;

    $(document).on('click', '#yatoon-account-btn', function () {
      openAuthModal();
    });
    $('#yatoon-auth-close, #yatoon-auth-overlay').on('click', function (e) {
      if (e.target === this) {
        $('#yatoon-auth-overlay').removeClass('open').attr('aria-hidden','true');
        $('body').removeClass('yatoon-auth-input-focused yatoon-keyboard-open');
        unlockBody('auth');
      }
    });

    $(document).on('click', '.yatoon-auth-tab', function () {
      var tab = $(this).attr('data-tab');
      $('.yatoon-auth-tab').removeClass('active');
      $(this).addClass('active');
      $('.yatoon-auth-panel').removeClass('active').filter('[data-panel="' + tab + '"]').addClass('active');
      showAuthMessage('', false, true);
      initGoogleSignIn();
    });

    $(document).on('click', '.yatoon-dash-tab', function () {
      var tab = $(this).attr('data-tab');
      $('.yatoon-dash-tab').removeClass('active');
      $(this).addClass('active');
      $('.yatoon-dash-panel').removeClass('active').filter('[data-panel="' + tab + '"]').addClass('active');
    });

    $(document).on('click', '#yatoon-login-submit', function (e) {
      e.preventDefault();
      var email = $('#yatoon-login-email').val().trim();
      var password = $('#yatoon-login-password').val();
      if (!email || !password) {
        showAuthMessage(wp.i18n.__("Please enter your email and password.","yatoon-menu-online-ordering"), true);
        return;
      }
      if (!isValidEmail(email)) {
        showAuthMessage(wp.i18n.__("Please enter a valid email address, for example name@example.com.","yatoon-menu-online-ordering"), true);
        return;
      }
      submitAuth($(this), wp.i18n.__("Signing in...","yatoon-menu-online-ordering"), {
        action: 'yatoon_auth_login',
        nonce: window.yatoonMenu.nonce,
        email: email,
        password: password
      });
    });

    $(document).on('click', '#yatoon-register-submit', function (e) {
      e.preventDefault();
      var name = $('#yatoon-register-name').val().trim();
      var email = $('#yatoon-register-email').val().trim();
      var phone = authPhoneValue('#yatoon-register-phone');
      var password = $('#yatoon-register-password').val();
      if (!name || !isValidEmail(email) || password.length < 6) {
        showAuthMessage(wp.i18n.__("Enter your name, a valid email, and a password with at least 6 characters.","yatoon-menu-online-ordering"), true);
        return;
      }
      if (accountConfig().phone_mode === 'required' && !phone) {
        showAuthMessage(wp.i18n.__("Please enter your phone number.","yatoon-menu-online-ordering"), true);
        return;
      }
      submitAuth($(this), wp.i18n.__("Creating account...","yatoon-menu-online-ordering"), {
        action: 'yatoon_auth_register',
        nonce: window.yatoonMenu.nonce,
        name: name,
        email: email,
        phone: phone,
        password: password
      });
    });

    initAuthSteps();

    $(document).on('keydown', '#yatoon-login-email, #yatoon-login-password', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        $('#yatoon-login-submit').trigger('click');
      }
    });

    $(document).on('keydown', '#yatoon-register-name, #yatoon-register-email, #yatoon-register-phone, #yatoon-register-password', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        $('#yatoon-register-submit').trigger('click');
      }
    });

    $(document).on('click', '#yatoon-logout-btn', function () {
      $.post(window.yatoonMenu.ajaxurl, {
        action: 'yatoon_auth_logout',
        nonce: window.yatoonMenu.nonce
      }, function () {
        saveCart();
        window.location.reload();
      });
    });

    $(document).on('click', '.yatoon-order-again-btn', function () { var order=state.auth.orders[parseInt($(this).attr('data-order-index'),10)]; if(order) reorderFromCurrentMenu(order, $(this)); });

    renderAuthPanels();
    markFavoriteButtons();
    document.dispatchEvent(new CustomEvent('yatoon:auth-updated'));
    initGoogleSignIn();
    initFacebookSignIn();
    initAppleSignIn();
  }

  function openAuthModal() {
    if (!$('#yatoon-auth-overlay').length) return;
    $('#yatoon-auth-overlay').addClass('open').attr('aria-hidden','false');
    lockBody('auth');
    renderAuthPanels();
    focusFirst($('#yatoon-auth-overlay'));
    initGoogleSignIn();
    if (window.yatoonMenu.apple_client_id) loadAppleSdk();
  }

  var authSdkLoads = {};
  function loadAuthSdk(name, url, ready) {
    if (ready()) return $.Deferred().resolve().promise();
    if (authSdkLoads[name]) return authSdkLoads[name];
    var task = $.Deferred(), script = document.createElement('script');
    authSdkLoads[name] = task.promise();
    var timer = window.setTimeout(function () { finish(false); }, 15000);
    function finish(ok) {
      if (task.state() !== 'pending') return;
      window.clearTimeout(timer); script.onload = script.onerror = null;
      if (ok && ready()) task.resolve();
      else { delete authSdkLoads[name]; script.remove(); task.reject(); }
    }
    script.async = true; script.src = url;
    script.onload = function () { finish(true); }; script.onerror = function () { finish(false); };
    document.head.appendChild(script);
    return task.promise();
  }
  function appleSdkReady() { return !!(window.AppleID && window.AppleID.auth); }
  function loadAppleSdk() {
    return loadAuthSdk('apple', 'https://appleid.cdn-apple.com/appleauth/static/jsapi/appleid/1/en_US/appleid.auth.js', appleSdkReady);
  }
  var googleSdkReady = false;
  function googleButtonWidth($el) {
    var width = $el.is(':visible') ? Math.floor($el[0].getBoundingClientRect().width) : 0;
    if (!width) {
      var $sheet = $('.yatoon-auth-sheet').first();
      width = Math.floor(($sheet.innerWidth() || 0) - (parseFloat($sheet.css('padding-left')) || 0) - (parseFloat($sheet.css('padding-right')) || 0));
    }
    /* Google accepts 200–400px; stay a little inside the container so the border is never clipped. */
    return Math.max(200, Math.min(400, (width || 280) - 2));
  }
  function renderGoogleButtons() {
    if (!window.google || !window.google.accounts || !window.google.accounts.id) return;
    var dark = $('#yatoon-auth-overlay').hasClass('yatoon-dark');
    $('.yatoon-google-login').each(function () {
      var $el = $(this);
      if (!$el.is(':visible')) return;
      var width = googleButtonWidth($el);
      if ($el.data('gsiWidth') === width && $el.data('gsiDark') === dark && $el.children().length) return;
      $el.empty();
      window.google.accounts.id.renderButton(this, {
        type: 'standard',
        theme: dark ? 'filled_black' : 'outline',
        size: 'large',
        text: 'continue_with',
        shape: 'pill',
        logo_alignment: 'left',
        width: width
      });
      $el.data('gsiWidth', width).data('gsiDark', dark);
    });
  }
  function initGoogleSignIn() {
    var clientId = (window.yatoonMenu && window.yatoonMenu.google_client_id) || '';
    if (!clientId || !$('.yatoon-google-login').length || !$('#yatoon-auth-overlay').hasClass('open')) return;
    if (googleSdkReady) { renderGoogleButtons(); return; }

    function onCredential(response) {
      if (!response || !response.credential) {
        showAuthMessage(wp.i18n.__("Google sign-in did not return a credential.","yatoon-menu-online-ordering"), true);
        return;
      }
      submitAuth($('.yatoon-google-login:visible').first(), wp.i18n.__("Signing in with Google...","yatoon-menu-online-ordering"), {
        action: 'yatoon_auth_google',
        nonce: window.yatoonMenu.nonce,
        credential: response.credential
      });
    }

    loadAuthSdk('google', 'https://accounts.google.com/gsi/client', function () {
      return !!(window.google && window.google.accounts && window.google.accounts.id);
    }).done(function () {
      if (!googleSdkReady) {
        googleSdkReady = true;
        window.google.accounts.id.initialize({
          client_id: clientId,
          callback: onCredential,
          auto_select: false,
          cancel_on_tap_outside: true
        });
        $(window).on('resize', throttle(function () { if ($('#yatoon-auth-overlay').hasClass('open')) renderGoogleButtons(); }, 300));
      }
      renderGoogleButtons();
    }).fail(function () {
      showAuthMessage(wp.i18n.__("Google sign-in is still loading. Please try again in a moment.","yatoon-menu-online-ordering"), true);
    });
  }

  function initFacebookSignIn() {
    var appId = (window.yatoonMenu && window.yatoonMenu.facebook_app_id) || '';
    if (!appId || !$('.yatoon-facebook-login').length) return;

    function ensureSdk(callback) {
      if (window.FB) {
        callback();
        return;
      }
      window.fbAsyncInit = function () {
        window.FB.init({
          appId: appId,
          cookie: true,
          xfbml: false,
          version: 'v20.0'
        });
        callback();
      };
      if (!document.getElementById('facebook-jssdk')) {
        var js = document.createElement('script');
        js.id = 'facebook-jssdk';
        js.async = true;
        js.defer = true;
        js.src = 'https://connect.facebook.net/en_US/sdk.js';
        document.body.appendChild(js);
      }
    }

    $(document).on('click', '.yatoon-facebook-login', function (e) {
      e.preventDefault();
      var $btn = $(this);
      ensureSdk(function () {
        if (!window.FB) {
          showAuthMessage(wp.i18n.__("Facebook Login is still loading. Please try again in a moment.","yatoon-menu-online-ordering"), true);
          return;
        }
        window.FB.login(function (response) {
          if (!response || !response.authResponse || !response.authResponse.accessToken) {
            showAuthMessage(wp.i18n.__("Facebook sign-in was cancelled or did not return access.","yatoon-menu-online-ordering"), true);
            return;
          }
          submitAuth($btn, wp.i18n.__("Signing in with Facebook...","yatoon-menu-online-ordering"), {
            action: 'yatoon_auth_facebook',
            nonce: window.yatoonMenu.nonce,
            access_token: response.authResponse.accessToken
          });
        }, { scope: 'email,public_profile', return_scopes: true });
      });
    });
  }

  function initAppleSignIn() {
    var clientId = (window.yatoonMenu && window.yatoonMenu.apple_client_id) || '';
    if (!clientId || !$('.yatoon-apple-login').length) return;

    function configureApple() {
      if (!window.AppleID || !window.AppleID.auth) return false;
      window.AppleID.auth.init({
        clientId: clientId,
        scope: 'name email',
        redirectURI: (window.yatoonMenu && window.yatoonMenu.apple_redirect_uri) || window.location.origin + '/',
        usePopup: true
      });
      return true;
    }

    $(document).on('click', '.yatoon-apple-login', function (e) {
      e.preventDefault();
      var $btn = $(this);
      if (!configureApple()) {
        loadAppleSdk();
        showAuthMessage(wp.i18n.__("Apple Sign In is still loading. Please try again in a moment.","yatoon-menu-online-ordering"), true);
        return;
      }
      window.AppleID.auth.signIn().then(function (response) {
        var auth = response && response.authorization ? response.authorization : {};
        if (!auth.id_token) {
          showAuthMessage(wp.i18n.__("Apple did not return an identity token.","yatoon-menu-online-ordering"), true);
          return;
        }
        var user = response && response.user ? response.user : {};
        var name = '';
        if (user.name) {
          name = [user.name.firstName || '', user.name.lastName || ''].join(' ').trim();
        }
        submitAuth($btn, wp.i18n.__("Signing in with Apple...","yatoon-menu-online-ordering"), {
          action: 'yatoon_auth_apple',
          nonce: window.yatoonMenu.nonce,
          id_token: auth.id_token,
          name: name
        });
      }).catch(function () {
        showAuthMessage(wp.i18n.__("Apple sign-in was cancelled or could not complete.","yatoon-menu-online-ordering"), true);
      });
    });
  }

  function initFavorites() {
    $(document).on('click', '.yatoon-fav-btn', function (e) {
      e.preventDefault();
      e.stopPropagation();

      if (!state.auth.loggedIn || state.auth.isManager) {
        markFavoriteButtons();
        return;
      }

      var $btn = $(this);
      var itemId = parseInt($btn.attr('data-item-id'), 10) || parseInt($btn.closest('[data-id]').attr('data-id'), 10);
      if (!itemId || $btn.hasClass('is-loading')) return;

      $btn.addClass('is-loading');
      $.post(window.yatoonMenu.ajaxurl, {
        action: 'yatoon_toggle_favorite',
        nonce: window.yatoonMenu.nonce,
        item_id: itemId
      }, function (res) {
        if (!res.success) {
          return;
        }
        state.auth.favorites = res.data.favorites || [];
        markFavoriteButtons();
        renderFavorites();
      }).always(function () {
        $btn.removeClass('is-loading');
      });
    });
  }

  function submitAuth($button, loadingText, payload) {
    if (!window.yatoonMenu || !window.yatoonMenu.ajaxurl || !window.yatoonMenu.nonce) {
      showAuthMessage(wp.i18n.__("Account sign-in is not ready. Please refresh the page and try again.","yatoon-menu-online-ordering"), true);
      return;
    }
    var originalText = $button.text();
    var isGoogleButton = $button.hasClass('yatoon-google-login');
    showAuthMessage('', false, true);
    $button.addClass('is-loading');
    if (!isGoogleButton) {
      $button.prop('disabled', true).text(loadingText);
    } else {
      showAuthMessage(loadingText, false);
    }
    $.post(window.yatoonMenu.ajaxurl, payload)
      .done(handleAuthResponse)
      .fail(function (xhr) {
        showAuthMessage(ajaxFailureMessage(xhr, wp.i18n.__("Could not reach account services. Please try again.","yatoon-menu-online-ordering")), true);
      })
      .always(function () {
        $button.removeClass('is-loading');
        if (!isGoogleButton) {
          $button.prop('disabled', false).text(originalText);
        }
      });
  }

  function showAuthMessage(message, isError, hide) {
    var $msg = $('#yatoon-auth-msg');
    if (hide || !message) {
      $msg.removeClass('is-visible error success').text('');
      return;
    }
    $msg.attr('role', isError ? 'alert' : 'status').text(message).addClass('is-visible').toggleClass('error', !!isError).toggleClass('success', !isError);
    var sheet = $msg.closest('.yatoon-auth-sheet')[0];
    if (sheet) { $(sheet).stop(true); sheet.scrollTop = 0; }
  }

  // ── Account sign-up steps: email/SMS code and the social "one more step" phone panel ──
  var authFlow = { email: '', ticket: '', method: 'email', timer: 0 };

  function accountConfig() {
    return $.extend({ phone_mode: 'optional', verify: 'email', resend_seconds: 45 }, (window.yatoonMenu && window.yatoonMenu.account) || {});
  }

  // Canonical international number from a country selector plus a national number field.
  function authPhoneValue(inputSelector) {
    var value = ($(inputSelector).val() || '').trim();
    if (!value || !/^\+?[0-9\s().-]+$/.test(value)) return value;
    if (value.indexOf('00') === 0) value = '+' + value.slice(2);
    var digits = value.replace(/\D/g, '');
    if (value[0] === '+') return '+' + digits;
    var country = $(inputSelector + '-country').val();
    var entry = ((window.yatoonMenu.contact || {}).phone_countries || {})[country];
    if (!entry || !entry[1]) return digits;
    if (entry[1] === '1' && digits.length === 11 && digits[0] === '1') digits = digits.slice(1);
    if (['IT', 'US', 'CA'].indexOf(country) === -1) digits = digits.replace(/^0+/, '');
    return '+' + entry[1] + digits;
  }

  function showAuthStep(panel) {
    $('.yatoon-auth-tabs').hide();
    $('.yatoon-auth-panel').removeClass('active').filter('[data-panel="' + panel + '"]').addClass('active');
  }

  function leaveAuthStep(tab) {
    clearInterval(authFlow.timer);
    authFlow.ticket = '';
    $('.yatoon-auth-tabs').show();
    $('.yatoon-auth-tab').removeClass('active').filter('[data-tab="' + tab + '"]').addClass('active');
    $('.yatoon-auth-panel').removeClass('active').filter('[data-panel="' + tab + '"]').addClass('active');
    showAuthMessage('', false, true);
    initGoogleSignIn();
  }

  function startResendTimer($btn, seconds) {
    var baseLabel = wp.i18n.__("Resend code","yatoon-menu-online-ordering");
    clearInterval(authFlow.timer);
    seconds = parseInt(seconds, 10) || 0;
    function paint() {
      if (seconds > 0) {
        $btn.prop('disabled', true).text(baseLabel + ' (' + seconds + 's)');
      } else {
        clearInterval(authFlow.timer);
        $btn.prop('disabled', false).text(baseLabel);
      }
    }
    paint();
    if (seconds > 0) authFlow.timer = setInterval(function () { seconds -= 1; paint(); }, 1000);
  }

  function focusCode(selector) {
    var el = $(selector)[0];
    if (el && el.focus) { try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); } }
  }

  function showVerifyStep(data) {
    authFlow.email = data.email || authFlow.email;
    authFlow.method = data.method === 'sms' ? 'sms' : 'email';
    showAuthStep('verify');
    $('#yatoon-verify-code').val('');
    $('#yatoon-verify-sub').text((data.message || '') + ' ' + (data.destination ? wp.i18n.__("Sent to","yatoon-menu-online-ordering") + ' ' + data.destination + '.' : ''));
    startResendTimer($('#yatoon-verify-resend'), data.resendIn);
    showAuthMessage('', false, true);
    focusCode('#yatoon-verify-code');
  }

  function showSocialPhoneStep(data) {
    authFlow.ticket = data.ticket || '';
    authFlow.method = data.method === 'sms' ? 'sms' : 'email';
    showAuthStep('social-phone');
    var sms = authFlow.method === 'sms';
    $('#yatoon-social-sub').text(sms
      ? wp.i18n.__("Add your mobile number. We will text you a code to confirm it.","yatoon-menu-online-ordering")
      : wp.i18n.__("Add your phone number so the restaurant can reach you about your orders.","yatoon-menu-online-ordering"));
    $('#yatoon-social-phone').val(data.phone || '');
    $('#yatoon-social-code').val('');
    $('#yatoon-social-code-field, #yatoon-social-resend').prop('hidden', true);
    $('#yatoon-social-submit').text(sms ? wp.i18n.__("Send code","yatoon-menu-online-ordering") : wp.i18n.__("Continue","yatoon-menu-online-ordering")).data('stage', 'phone');
    showAuthMessage('', false, true);
  }

  function initAuthSteps() {
    $(document).on('click', '#yatoon-verify-submit', function (e) {
      e.preventDefault();
      var code = ($('#yatoon-verify-code').val() || '').replace(/\D/g, '');
      if (code.length !== 6) {
        showAuthMessage(wp.i18n.__("Please enter the 6-digit verification code.","yatoon-menu-online-ordering"), true);
        return;
      }
      submitAuth($(this), wp.i18n.__("Verifying...","yatoon-menu-online-ordering"), {
        action: 'yatoon_auth_verify_code',
        nonce: window.yatoonMenu.nonce,
        email: authFlow.email,
        code: code
      });
    });

    $(document).on('click', '#yatoon-verify-resend', function (e) {
      e.preventDefault();
      var $btn = $(this);
      $btn.prop('disabled', true);
      $.post(window.yatoonMenu.ajaxurl, { action: 'yatoon_auth_resend_code', nonce: window.yatoonMenu.nonce, email: authFlow.email }).done(function (res) {
        if (!res || !res.success) {
          showAuthMessage((res && res.data) || wp.i18n.__("Could not send the code. Please try again.","yatoon-menu-online-ordering"), true);
          startResendTimer($btn, 0);
          return;
        }
        startResendTimer($btn, res.data.resendIn);
        showAuthMessage(res.data.resent ? wp.i18n.__("A new code is on its way.","yatoon-menu-online-ordering") : wp.i18n.__("A code was just sent. Please wait a moment before requesting another.","yatoon-menu-online-ordering"), !res.data.resent);
      }).fail(function (xhr) {
        showAuthMessage(ajaxFailureMessage(xhr, wp.i18n.__("Could not reach account services. Please try again.","yatoon-menu-online-ordering")), true);
        startResendTimer($btn, 0);
      });
    });

    $(document).on('click', '#yatoon-verify-back', function (e) { e.preventDefault(); leaveAuthStep('register'); });
    $(document).on('click', '#yatoon-social-back', function (e) { e.preventDefault(); leaveAuthStep('login'); });

    $(document).on('click', '#yatoon-social-submit', function (e) {
      e.preventDefault();
      var phone = authPhoneValue('#yatoon-social-phone');
      var stage = $(this).data('stage') || 'phone';
      var payload = { action: 'yatoon_auth_social_phone', nonce: window.yatoonMenu.nonce, ticket: authFlow.ticket, phone: phone };
      if (!phone) {
        showAuthMessage(wp.i18n.__("Please enter your phone number.","yatoon-menu-online-ordering"), true);
        return;
      }
      if (stage === 'code') {
        payload.code = ($('#yatoon-social-code').val() || '').replace(/\D/g, '');
        if (payload.code.length !== 6) {
          showAuthMessage(wp.i18n.__("Please enter the 6-digit verification code.","yatoon-menu-online-ordering"), true);
          return;
        }
      }
      var $btn = $(this);
      var original = $btn.text();
      $btn.prop('disabled', true);
      showAuthMessage('', false, true);
      $.post(window.yatoonMenu.ajaxurl, payload).done(function (res) {
        if (res && res.success && res.data && res.data.codeSent) {
          $('#yatoon-social-code-field').prop('hidden', false);
          $('#yatoon-social-resend').prop('hidden', false);
          $btn.data('stage', 'code').text(wp.i18n.__("Verify and continue","yatoon-menu-online-ordering"));
          startResendTimer($('#yatoon-social-resend'), res.data.resendIn);
          showAuthMessage(wp.i18n.__("We sent a verification code by text message.","yatoon-menu-online-ordering") + ' ' + (res.data.destination || ''), false);
          focusCode('#yatoon-social-code');
          return;
        }
        if (res && !res.success) $btn.text(original);
        handleAuthResponse(res);
      }).fail(function (xhr) {
        $btn.text(original);
        showAuthMessage(ajaxFailureMessage(xhr, wp.i18n.__("Could not reach account services. Please try again.","yatoon-menu-online-ordering")), true);
      }).always(function () { $btn.prop('disabled', false); });
    });

    $(document).on('click', '#yatoon-social-resend', function (e) {
      e.preventDefault();
      var phone = authPhoneValue('#yatoon-social-phone');
      var $btn = $(this);
      $btn.prop('disabled', true);
      $.post(window.yatoonMenu.ajaxurl, { action: 'yatoon_auth_social_phone', nonce: window.yatoonMenu.nonce, ticket: authFlow.ticket, phone: phone }).done(function (res) {
        if (!res || !res.success) {
          showAuthMessage((res && res.data) || wp.i18n.__("Could not send the code. Please try again.","yatoon-menu-online-ordering"), true);
          startResendTimer($btn, 0);
          return;
        }
        startResendTimer($btn, res.data.resendIn);
      }).fail(function () { startResendTimer($btn, 0); });
    });

    $(document).on('keydown', '#yatoon-verify-code', function (e) { if (e.key === 'Enter') { e.preventDefault(); $('#yatoon-verify-submit').trigger('click'); } });
    $(document).on('keydown', '#yatoon-social-phone, #yatoon-social-code', function (e) { if (e.key === 'Enter') { e.preventDefault(); $('#yatoon-social-submit').trigger('click'); } });
    $(document).on('input', '.yatoon-auth-code', function () { this.value = this.value.replace(/\D/g, '').slice(0, 6); });
  }

  function handleAuthResponse(res) {
    if (!res || !res.success) {
      showAuthMessage((res && res.data) || wp.i18n.__("Could not sign you in.","yatoon-menu-online-ordering"), true);
      return;
    }
    if (res.data && res.data.verificationRequired) { showVerifyStep(res.data); return; }
    if (res.data && res.data.phoneRequired) { showSocialPhoneStep(res.data); return; }
    saveCart();
    saveCustomerDraft();
    window.location.reload();
  }

  function updateAuthState(auth) {
    state.auth = $.extend({ loggedIn: false, isManager: false, favorites: [], orders: [], addresses: [], orderCount: 0, totalSpend: '0.00', loyaltyPoints: 0, loyaltyNext: 0 }, auth || {});
    window.yatoonAuth = state.auth;

    if (state.auth.loggedIn) {
      $('#yatoon-account-dash').addClass('active');
      $('#yatoon-auth-guest').hide();
      $('#yatoon-dash-name').text(state.auth.name || '');
      $('#yatoon-dash-email').text(state.auth.email || '');
      $('#yatoon-stat-orders').text(state.auth.orderCount || 0);
      $('#yatoon-stat-spend').text(state.auth.totalSpendLabel || money(state.auth.totalSpend));
      $('#yatoon-stat-points').text(state.auth.loyaltyPoints || 0);
      $('#yatoon-profile-name').val(state.auth.name || '');
      $('#yatoon-profile-phone').val(state.auth.phone || '');
      $('#yatoon-profile-phone-badge').toggle(!!state.auth.phoneVerified);
      if (state.auth.name)  $('#yatoon-cust-name').val(state.auth.name);
      if (state.auth.email) $('#yatoon-cust-email').val(state.auth.email);
      if (state.auth.phone) { $('#yatoon-cust-phone').val(state.auth.phone); normalizePhoneInput(); }
      state.phoneVerified = !!state.auth.phoneVerified;
      updatePhoneVerificationUI();
      renderOrderHistory();
      renderFavorites();
      renderAddresses();
      updateCheckoutAuthPrompt();
    } else {
      $('#yatoon-account-dash').removeClass('active');
      $('#yatoon-auth-guest').show();
      state.phoneVerified = false;
      state.otpToken = '';
      state.otpSent = false;
      updatePhoneVerificationUI();
      updateCheckoutAuthPrompt();
    }
    renderAuthPanels();
    markFavoriteButtons();
  }

  function renderAuthPanels() {
    if (state.auth.loggedIn) {
      $('#yatoon-auth-guest').hide();
      $('#yatoon-account-dash').addClass('active');
    } else {
      $('#yatoon-auth-guest').show();
      $('#yatoon-account-dash').removeClass('active');
    }
  }

  function fetchAccountData() {
    $.post(window.yatoonMenu.ajaxurl, {
      action: 'yatoon_account_data',
      nonce: window.yatoonMenu.nonce
    }, function (res) {
      if (!res.success) return;
      updateAuthState(res.data);
    });
  }

  function renderOrderHistory() {
    var html = '';
    if (!state.auth.orders || !state.auth.orders.length) {
      html = ("<p class=\"yatoon-auth-sub\" style=\"padding:12px 0\">"+""+escHtml(wp.i18n.__("No orders yet.","yatoon-menu-online-ordering"))+""+"</p>");
    } else {
      state.auth.orders.forEach(function (order, index) {
        var statusLabel = { new:wp.i18n.__("New","yatoon-menu-online-ordering"), preparing:wp.i18n.__("Preparing","yatoon-menu-online-ordering"), ready:wp.i18n.__("Ready","yatoon-menu-online-ordering"), done:wp.i18n.__("Done","yatoon-menu-online-ordering") }[order.status] || order.status;
        var items = (order.items || []);
        var firstImg = '';
        items.forEach(function(item){ if (!firstImg && item.image_url) firstImg = item.image_url; });
        var itemNames = items.map(function(i){ return i.name + (i.qty > 1 ? ' x'+i.qty : ''); }).join(', ');
        var dateStr = order.created_at ? order.created_at.replace('T',' ').substring(0,16) : '';
        var fulfillLabel = { pickup:wp.i18n.__("Pickup","yatoon-menu-online-ordering"), delivery:wp.i18n.__("Delivery","yatoon-menu-online-ordering"), dine_in:wp.i18n.__("Dine-in","yatoon-menu-online-ordering") }[order.fulfillment_type] || order.fulfillment_type || wp.i18n.__("Pickup","yatoon-menu-online-ordering");

        html += '<div class="yatoon-order-hist-item">';
        if (firstImg) {
          html += '<img src="'+escHtml(firstImg)+'" alt="" class="yatoon-order-hist-img" loading="lazy">';
        }
        html += '<div class="yatoon-order-hist-body">';
        html += '<div class="yatoon-order-hist-head">';
        html += '<span class="yatoon-order-hist-num">#'+escHtml(order.order_number)+'</span>';
        html += '<span class="yatoon-order-status-badge '+escHtml(order.status)+'">'+escHtml(statusLabel)+'</span>';
        html += '</div>';
        html += '<div class="yatoon-order-hist-items">'+escHtml(itemNames)+'</div>';
        if (order.notes) html += ("<div class=\"yatoon-order-hist-note\">"+""+escHtml(wp.i18n.__("Note:","yatoon-menu-online-ordering"))+" "+"")+escHtml(order.notes)+'</div>';
        html += '<div class="yatoon-order-hist-meta">';
        html += '<span>'+escHtml(dateStr)+'</span>';
        html += '<span>'+escHtml(fulfillLabel)+'</span>';
        html += '<span style="font-weight:600">'+escHtml(order.total_label || money(order.total))+'</span>';
        html += '</div>';
        html += '<button class="yatoon-order-again-btn" data-order-index="'+index+("\" type=\"button\">"+""+escHtml(wp.i18n.__("Order again","yatoon-menu-online-ordering"))+""+"</button>");
        html += '</div></div>';
      });
    }
    $('#yatoon-order-history').html(html);
  }

  function renderFavorites() {
    var html = '';
    if (!state.auth.favorites || !state.auth.favorites.length) {
      html = ("<p class=\"yatoon-auth-sub\" style=\"padding:12px 0\">"+""+escHtml(wp.i18n.__("No favorites saved yet. Tap + on any item to save it.","yatoon-menu-online-ordering"))+""+"</p>");
    } else {
      state.auth.favorites.forEach(function (id) {
        var $item = $('[data-id="' + id + '"]').first();
        if (!$item.length) return;
        var img   = $item.attr('data-img') || '';
        var name  = $item.attr('data-name') || '';
        var price = $item.attr('data-price') || '0';
        html += '<div class="yatoon-fav-row" data-id="'+escHtml(id)+'">';
        if (img) {
          html += '<img src="'+escHtml(img)+'" alt="" class="yatoon-fav-row-img" loading="lazy">';
        } else {
          html += '<div class="yatoon-fav-row-img yatoon-fav-no-img"></div>';
        }
        html += '<div class="yatoon-fav-row-info"><span class="yatoon-fav-row-name">'+escHtml(name)+'</span><span class="yatoon-fav-row-price">'+escHtml(money(parseFloat(price) || 0))+'</span></div>';
        html += '<button class="yatoon-fav-add-btn" data-item-id="'+escHtml(id)+("\" type=\"button\" title=\""+""+escHtml(wp.i18n.__("Add to order","yatoon-menu-online-ordering"))+""+"\">+</button>");
        html += '</div>';
      });
    }
    $('#yatoon-favorites-list').html(html);
    $('#yatoon-stat-favs').text(state.auth.favorites ? state.auth.favorites.length : 0);
  }

  function markFavoriteButtons() {
    $('.yatoon-fav-btn').each(function () {
      if (!state.auth.loggedIn || state.auth.isManager) {
        $(this).removeClass('is-visible favorited is-loading').text('\u2661');
        return;
      }
      var itemId = parseInt($(this).attr('data-item-id') || $(this).closest('[data-id]').attr('data-id'), 10);
      var favorited = state.auth.loggedIn && (state.auth.favorites || []).indexOf(itemId) !== -1;
      $(this).addClass('is-visible').toggleClass('favorited', favorited).text(favorited ? '\u2665' : '\u2661');
    });
  }

  function renderAddresses() {
    var addrs = state.auth.addresses || [];
    var html = '';
    if (!addrs.length) {
      html = ("<p class=\"yatoon-auth-sub\" style=\"font-size:12px;padding:4px 0\">"+""+escHtml(wp.i18n.__("No saved addresses yet.","yatoon-menu-online-ordering"))+""+"</p>");
    } else {
      addrs.forEach(function(a, i){
        html += '<div class="yatoon-addr-row">';
        html += '<span class="yatoon-addr-label">'+escHtml(a.label||a.address)+'</span>';
        html += '<span class="yatoon-addr-value">'+escHtml(a.address)+'</span>';
        html += '<button class="yatoon-addr-del" data-index="'+i+("\" type=\"button\" title=\""+""+escHtml(wp.i18n.__("Remove","yatoon-menu-online-ordering"))+""+"\">x</button>");
        html += '</div>';
      });
    }
    $('#yatoon-address-list').html(html);
  }

  // Profile save
  $(document).on('click', '#yatoon-profile-save', function(){
    var $btn = $(this).text(wp.i18n.__("Saving...","yatoon-menu-online-ordering")).prop('disabled', true);
    $.post(window.yatoonMenu.ajaxurl, {
      action: 'yatoon_update_profile',
      nonce:  window.yatoonMenu.nonce,
      name:   $('#yatoon-profile-name').val().trim(),
      phone:  $('#yatoon-profile-phone').val().trim()
    }, function(res){
      $btn.text(wp.i18n.__("Save changes","yatoon-menu-online-ordering")).prop('disabled', false);
      if (res.success) {
        updateAuthState(res.data);
        $('#yatoon-profile-msg').text(wp.i18n.__("Saved!","yatoon-menu-online-ordering")).show().delay(2000).fadeOut();
      } else {
        $('#yatoon-profile-msg').text(res.data || wp.i18n.__("Error","yatoon-menu-online-ordering")).show();
      }
    });
  });

  // Address save
  $(document).on('click', '#yatoon-addr-save', function(){
    var label = $('#yatoon-addr-label').val().trim();
    var addr  = $('#yatoon-addr-value').val().trim();
    if (!addr) return;
    $.post(window.yatoonMenu.ajaxurl, {
      action:  'yatoon_save_address',
      nonce:   window.yatoonMenu.nonce,
      label:   label,
      address: addr
    }, function(res){
      if (res.success) {
        state.auth.addresses = res.data.addresses;
        renderAddresses();
        $('#yatoon-addr-label').val('');
        $('#yatoon-addr-value').val('');
      }
    });
  });

  // Address delete
  $(document).on('click', '.yatoon-addr-del', function(){
    var idx = $(this).attr('data-index');
    $.post(window.yatoonMenu.ajaxurl, {
      action: 'yatoon_delete_address',
      nonce:  window.yatoonMenu.nonce,
      index:  idx
    }, function(res){
      if (res.success) { state.auth.addresses = res.data.addresses; renderAddresses(); }
    });
  });

  // Fill delivery address from saved addresses
  $(document).on('click', '.yatoon-addr-row', function(){
    var addr = $(this).find('.yatoon-addr-value').text();
    if (addr) { $('#yatoon-delivery-address').val(addr); }
  });

  // Favorites quick add-to-cart from personal center
  $(document).on('click', '.yatoon-fav-add-btn', function(e){
    e.stopPropagation();
    var itemId = parseInt($(this).attr('data-item-id'), 10);
    var $card  = $('[data-id="'+itemId+'"]').first();
    if (!$card.length) return;
    // Open modal like a normal tap
    $card.trigger('click');
  });

  // Special instructions: show textarea in modal when enabled
  function initSpecialInstructions() {
    if (window.yatoonMenu && window.yatoonMenu.special_instructions) {
      $('#yatoon-modal-special-wrap').show();
    }
  }

  // Clear special instructions when modal closes
  $(document).on('click', '#yatoon-modal-close, #yatoon-modal-overlay', function(){
    $('#yatoon-modal-special').val('');
  });

  initSpecialInstructions();

    // Defensive reset: a page load (or bfcache restore) should never start with
    // scroll locked. This guards against any stuck 'yatoon-layer-open' state
    // left over from a previous page in the same tab.
    layerStack = [];
    $('body').removeClass('yatoon-layer-open').css('overflow', '');

    safeInit('keyboard', initKeyboardAvoidance);
    safeInit('auth', initAuth);
    safeInit('favorites', initFavorites);
    safeInit('search', initSearch);
    safeInit('categories', initCategoryNav);
    safeInit('ai', initAIFoodAssistant);
    safeInit('layers', initLayerControls);
    safeInit('sheet drag', initSheetDrag);
    safeInit('restaurant header', normalizeRestaurantHeader);
    safeInit('ordering', initOrdering);
    safeInit('experience', initExperience);
    safeInit('cart ui', updateCartUI);
    safeInit('shared dish', openSharedDish);
    safeInit('shared order', restoreSharedOrder);
    safeInit('nonce watch', initNonceWatch);
    safeInit('preview totals', function () { whenNonceFresh(refreshPreviewTotals); });
    safeInit('payment return', function () {
      var params = new URLSearchParams(window.location.search);
      var id = params.get('payment_intent');
      if (!id || !/^pi_[A-Za-z0-9_]+$/.test(id)) return;
      whenNonceFresh(function () { finishPaidOrder(id, 'card', $('#yatoon-place-btn'), wp.i18n.__("Pay & Place Order","yatoon-menu-online-ordering")); });
      ['payment_intent', 'payment_intent_client_secret', 'redirect_status'].forEach(function (key) { params.delete(key); });
      window.history.replaceState({}, '', window.location.pathname + (params.toString() ? '?' + params.toString() : '') + window.location.hash);
    });



  // Cached menu HTML can predate a saved logo. Reuse the live availability
  // response so the header catches up without an additional network request.
  function refreshRestaurantLogo(logo) {
    if (!logo || typeof logo.url !== 'string') return;
    var $mark = $('#yatoon-wrap .yatoon-app-mark');
    if (!$mark.length) return;
    function showDefault() {
      $mark.removeClass('has-custom-logo').attr('aria-hidden', 'true').empty().append('<svg viewBox="0 0 24 24" focusable="false"><path d="M4 16h16"></path><path d="M6 16a6 6 0 0 1 12 0"></path><path d="M12 8V6"></path><path d="M4 19h16"></path></svg>');
    }
    if (!logo.url) { showDefault(); return; }
    try {
      var parsed = new URL(logo.url, window.location.href);
      if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') return;
    } catch (e) { return; }
    var alt = (typeof logo.name === 'string' ? logo.name : '') + ' logo';
    var $current = $mark.find('img');
    if ($current.attr('src') === logo.url) { $current.attr('alt', alt); return; }
    var $image = $('<img>').attr({src:logo.url, alt:alt, loading:'eager', decoding:'async'});
    $image.on('error', function () { if ($image.parent().is($mark)) showDefault(); });
    $mark.addClass('has-custom-logo').removeAttr('aria-hidden').empty().append($image);
  }

  // Parse calendar components as UTC solely for display; never shift a restaurant pickup day.
  function pickupDateLabel(date, today) {
    if (date.value === today) return wp.i18n.__('Today','yatoon-menu-online-ordering');
    var parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date.value || '');
    if (!parts) return date.label || date.value || '';
    var value = new Date(Date.UTC(Number(parts[1]), Number(parts[2])-1, Number(parts[3]), 12));
    var locale = window.yatoonMenu.locale || document.documentElement.lang || undefined;
    try {
      return new Intl.DateTimeFormat(locale, {year:'numeric',month:'2-digit',day:'2-digit',timeZone:'UTC'}).format(value);
    } catch (error) {
      return date.label || date.value;
    }
  }

  var availabilityTimer = null;
  var availabilityRequest = null;
  var availabilityData = null;
  var availabilitySerial = 0;
  function dismissSuccess() { $('#yatoon-success-overlay').hide().attr('aria-hidden','true'); unlockBody('success'); $('#yatoon-wrap').attr('tabindex','-1').trigger('focus'); }
  $(document).on('click','#yatoon-success-close',dismissSuccess);
  function refreshAvailableTimes() {
    if (!$('#yatoon-wrap').length) return;
    clearTimeout(availabilityTimer);
    availabilityTimer = setTimeout(function () {
      if (!parseInt(window.yatoonMenu.ordering_enabled,10)) return;
      var serial = ++availabilitySerial;
      if (availabilityRequest) availabilityRequest.abort();
      var selected = fieldVal('#yatoon-time-val');
      var provider=$('input[name="yatoon_payment"]:checked').val() || '';if(provider==='card')provider='stripe';if(['stripe','square','paypal'].indexOf(provider)<0)provider='';
      $('#yatoon-slot-status').text(wp.i18n.__("Checking available pickup times…","yatoon-menu-online-ordering"));
      availabilityRequest = $.post(window.yatoonMenu.ajaxurl, {action:'yatoon_available_times', nonce:window.yatoonMenu.nonce, provider:provider, checkout_request_id:provider?checkoutRequestId(provider):'', items:JSON.stringify(state.cart.map(function (item) { return {id:item.id,qty:item.qty}; }))})
        .done(function (res) {
          if (serial !== availabilitySerial) return;
          if (!res.success) { $('#yatoon-slot-status').text(res.data || wp.i18n.__("Times could not be loaded. Tap Refresh times.","yatoon-menu-online-ordering")); return; }
          availabilityData = res.data;
          refreshRestaurantLogo(res.data.restaurant_logo);
          if (res.data.hours_label) { $('.yatoon-order-hours-text').text(res.data.hours_label); $('.yatoon-hours-details .yatoon-hours-label').text(res.data.hours_label); }
          $('.yatoon-business-note').toggle(!res.data.closed_today);
          window.yatoonMenu.ordering_paused = res.data.paused ? 1 : 0;
          $('.yatoon-item-add-circle, .yatoon-feat-add').prop('disabled', !!res.data.paused);
          var dates = res.data.dates || [];
          var hasTimes = dates.some(function (date) { return date.times && date.times.length; });
          var oldDate = selected.slice(0,10);
          $('#yatoon-slot-date').empty();
          dates.forEach(function (date) { $('<option>').val(date.value).text(pickupDateLabel(date, res.data.today)).appendTo('#yatoon-slot-date'); });
          if (dates.some(function (date) { return date.value === oldDate; })) $('#yatoon-slot-date').val(oldDate);
          renderAvailableTimes(selected);
          $('#yatoon-slot-status').text(res.data.paused ? (res.data.message || wp.i18n.__('Online ordering is temporarily paused.','yatoon-menu-online-ordering')) : (hasTimes ? wp.i18n.__("Times shown in ","yatoon-menu-online-ordering") + res.data.timezone + '.' : (res.data.allow_future ? wp.i18n.__("No pickup windows available. Try again later.","yatoon-menu-online-ordering") : wp.i18n.__("No pickup times remain today.","yatoon-menu-online-ordering"))) );
          $('input[name="yt_pickup_mode"][value="asap"]').prop('disabled', !res.data.asap);
          var $chip = $('.yatoon-app-chip');
          var chipLabel = res.data.paused ? wp.i18n.__("Paused","yatoon-menu-online-ordering") : (res.data.asap ? wp.i18n.__("Open","yatoon-menu-online-ordering") : (hasTimes ? (res.data.allow_future ? wp.i18n.__("Order ahead","yatoon-menu-online-ordering") : wp.i18n.__("Order today","yatoon-menu-online-ordering")) : wp.i18n.__("Closed","yatoon-menu-online-ordering")));
          $chip.find('.yatoon-app-chip-label').text(chipLabel);
          $('#yatoon-asap-estimate').text(res.data.asap ? wp.i18n.__("ASAP ~","yatoon-menu-online-ordering") + (res.data.prep_minutes || window.yatoonMenu.prep_time_minutes) + wp.i18n.__(" min","yatoon-menu-online-ordering") : '').prop('hidden', !res.data.asap);
          $('#yatoon-checkout-asap-estimate').text(res.data.asap ? wp.i18n.sprintf(wp.i18n.__('Estimated pickup in about %d minutes.','yatoon-menu-online-ordering'),res.data.prep_minutes) : '').prop('hidden',!res.data.asap || currentFulfillment() === 'delivery' || $('input[name="yt_pickup_mode"]:checked').val() !== 'asap');
          $chip.toggleClass('is-paused', !res.data.asap).toggleClass('is-open', !!res.data.asap);
          $('.yatoon-ordering-status').removeClass('yatoon-hide-service').prop('hidden', !!res.data.asap || !res.data.message).toggleClass('is-open',!!res.data.asap).toggleClass('is-paused',!res.data.asap).toggleClass('is-alert',!!res.data.paused || !!res.data.no_pickup_times).data('message-full',res.data.message || '').data('message-compact',res.data.message_compact || res.data.message || '').find('> span').text(res.data.message_compact || res.data.message || '');
          var pickupMode = $('input[name="yt_pickup_mode"]:checked').val();
          if (!res.data.asap && hasTimes && pickupMode === 'asap') {
            $('input[name="yt_pickup_mode"][value="later"]').prop('checked',true);
            $('#yatoon-time-row').show();
          }
          if (res.data.asap && !hasTimes && pickupMode === 'later') {
            $('input[name="yt_pickup_mode"][value="asap"]').prop('checked',true);
            $('#yatoon-time-row').hide();
          }
          if (!res.data.asap && !hasTimes) $('#yatoon-time-row').show();
          if (pickupMode !== $('input[name="yt_pickup_mode"]:checked').val() || $('input[name="yt_pickup_mode"]:checked').val() === 'later' || (!res.data.asap && !hasTimes)) refreshPreviewTotals();
        })
        .fail(function (_,status) { if (status !== 'abort') $('#yatoon-slot-status').text(wp.i18n.__("Could not connect. Tap Refresh times to try again.","yatoon-menu-online-ordering")); });
    }, 220);
  }
  function renderAvailableTimes(selected) {
    var date = (availabilityData && availabilityData.dates || []).filter(function (d) { return d.value === fieldVal('#yatoon-slot-date'); })[0];
    var times = date ? date.times : [];
    var previous = selected || fieldVal('#yatoon-time-val');
    $('#yatoon-slot-time').empty();
    times.forEach(function (time) { $('<option>').val(time.value).text(time.label).appendTo('#yatoon-slot-time'); });
    if (times.some(function (time) { return time.value === previous; })) $('#yatoon-slot-time').val(previous);
    $('#yatoon-time-val').val(fieldVal('#yatoon-slot-time'));
    if (!times.length) $('<option>').val('').text(wp.i18n.__("No available times","yatoon-menu-online-ordering")).appendTo('#yatoon-slot-time');
  }
  function contactRequirements(){var c=window.yatoonMenu.contact||{},payment=$('input[name=yatoon_payment]:checked').val()||'cash';return {phone:c.phone_policy!=='optional'||currentFulfillment()==='delivery'||parseInt(window.yatoonMenu.otp_enabled,10)===1,email:c.email_policy!=='optional'||['cash','manual'].indexOf(payment)===-1};}
  // Reuse the same service/payment requirements as the checkout validation.
  function paymentContactReady() {
    var req = contactRequirements(), phone = fieldVal('#yatoon-cust-phone'), email = fieldVal('#yatoon-cust-email');
    return !!fieldVal('#yatoon-cust-name') && (!req.phone || !!phone)
      && (!req.email || isValidEmail(email)) && (!email || isValidEmail(email))
      && (parseInt(window.yatoonMenu.otp_enabled, 10) !== 1 || state.phoneVerified);
  }
  function syncContactFields(){var req=contactRequirements(),c=window.yatoonMenu.contact||{};$('#yatoon-cust-phone').prop('required',req.phone);$('#yatoon-cust-email').prop('required',req.email);$('label[for=yatoon-cust-phone]').text(req.phone?wp.i18n.__("Phone *","yatoon-menu-online-ordering"):wp.i18n.__("Phone (optional)","yatoon-menu-online-ordering"));$('label[for=yatoon-cust-email]').text(req.email?wp.i18n.__("Email *","yatoon-menu-online-ordering"):wp.i18n.__("Email (optional)","yatoon-menu-online-ordering"));$('#yatoon-delivery-postal').prop('required',!!c.postal_required&&currentFulfillment()==='delivery');}
  // Keep the visible number national; the submitted value remains canonical international form.
  function contactPhoneValue() {
    var value = fieldVal('#yatoon-cust-phone').trim();
    if (!value || !/^\+?[0-9\s().-]+$/.test(value)) return value;
    if (value.indexOf('00') === 0) value = '+' + value.slice(2);
    var digits = value.replace(/\D/g, '');
    if (value[0] === '+') return '+' + digits;
    var country = fieldVal('#yatoon-phone-country');
    var entry = ((window.yatoonMenu.contact || {}).phone_countries || {})[country];
    if (!entry || !entry[1]) return digits;
    if (entry[1] === '1' && digits.length === 11 && digits[0] === '1') digits = digits.slice(1);
    if (['IT', 'US', 'CA'].indexOf(country) === -1) digits = digits.replace(/^0+/, '');
    return '+' + entry[1] + digits;
  }

  function normalizePhoneInput() {
    var value = fieldVal('#yatoon-cust-phone').trim();
    if (!value || !/^\+?[0-9\s().-]+$/.test(value)) return;
    if (value.indexOf('00') === 0) value = '+' + value.slice(2);
    if (value[0] !== '+') return;
    var digits = value.replace(/\D/g, '');
    var catalog = (window.yatoonMenu.contact || {}).phone_countries || {};
    var current = fieldVal('#yatoon-phone-country');
    var chosen = '', prefix = '';
    Object.keys(catalog).forEach(function (code) {
      var dial = catalog[code][1];
      if (dial && digits.indexOf(dial) === 0 && digits.length > dial.length && (dial.length > prefix.length || (dial === prefix && code === current))) {
        chosen = code; prefix = dial;
      }
    });
    $('#yatoon-phone-country').val(chosen).trigger('change');
    $('#yatoon-cust-phone').val(prefix ? digits.slice(prefix.length) : '+' + digits);
  }

  function initContactPreferences() {
    var c = window.yatoonMenu.contact || {};
    $('#yatoon-phone-country').on('change', function (event) {
      var entry = (c.phone_countries || {})[$(this).val()];
      $('.yatoon-phone-prefix').text(entry && entry[1] ? '+' + entry[1] : '+');
      $('#yatoon-cust-phone').attr('placeholder', entry && entry[2] ? entry[2] : wp.i18n.__('International phone number', 'yatoon-menu-online-ordering'));
      $('#yatoon-cust-phone').trigger('change');
      if (event.originalEvent) saveCustomerDraft();
    }).trigger('change');
    $('#yatoon-cust-phone').on('blur', normalizePhoneInput).on('paste', function () { window.setTimeout(normalizePhoneInput, 0); });
    normalizePhoneInput();
    $(document).on('change', 'input[name=yatoon_payment],input[name=yatoon_fulfillment]', syncContactFields);
    syncContactFields();
  }

  // Header controls share Booking's compact flag/code and account styling.
  // The GET form and cart persistence continue to use the existing menu logic.
  function enhanceRestaurantLanguagePicker($language) {
    var $picker = $language.find('.yatoon-language-picker').first();
    if (!$picker.length) {
      // Also upgrade a native selector from older cached page markup.
      var $select = $language.find('select').first();
      if (!$select.length) return;
      var shortLabels = {en_US:'EN',en_GB:'EN',zh_CN:'简',zh_TW:'繁',es_MX:'ES',es_ES:'ES',fr_FR:'FR',de_DE:'DE',vi_VN:'VI',ko_KR:'KO',ja_JP:'JA',pt_BR:'PT',tl:'TL',ar:'AR'};
      var countries = {en_US:'us',en_GB:'gb',zh_CN:'cn',zh_TW:'tw',es_MX:'mx',es_ES:'es',fr_FR:'fr',de_DE:'de',vi_VN:'vn',ko_KR:'kr',ja_JP:'jp',pt_BR:'br',tl:'ph',ar:'sa'};
      var flagsUrl = $language.attr('data-yatoon-flags-url') || window.yatoonMenu.header_flags_url || '';
      if (!flagsUrl) {
        var script = document.querySelector('script[src*="/assets/js/menu."]');
        if (script) flagsUrl = script.src.replace(/assets\/js\/menu(?:\.min)?\.js(?:\?.*)?$/, 'assets/flags/');
      }
      function flag(locale, lazy) {
        var $flag = $('<span class="yatoon-language-flag" aria-hidden="true"></span>');
        if (countries[locale] && flagsUrl) $('<img alt="" width="24" height="24" decoding="async">').attr({src:flagsUrl + countries[locale] + '.svg',loading:lazy?'lazy':'eager'}).appendTo($flag);
        return $flag;
      }
      var selected = String($select.val() || ''), fullLabel = $select.find('option:selected').text();
      $picker = $('<details class="yatoon-language-picker"></details>').attr('data-current-language', selected);
      var $trigger = $('<summary class="yatoon-language-trigger"></summary>').attr({'aria-label':wp.i18n.__('Menu language','yatoon-menu-online-ordering') + ': ' + fullLabel,title:fullLabel});
      $trigger.append(flag(selected), $('<span class="yatoon-language-code"></span>').text(shortLabels[selected] || selected), '<svg class="yatoon-language-chevron" width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="m3 4.5 3 3 3-3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>');
      var $panel = $('<div class="yatoon-language-panel" role="group"></div>').attr('aria-label', wp.i18n.__('Menu language','yatoon-menu-online-ordering'));
      $select.find('option').each(function () {
        var locale = this.value;
        var $choice = $('<button type="submit" class="yatoon-language-choice" name="yatoon_language"></button>').val(locale).attr('lang', locale.replace(/_/g,'-'));
        if (locale === selected) $choice.attr('aria-current','true');
        $choice.append(flag(locale, true), $('<span class="yatoon-language-name"></span>').text($(this).text()), $('<span class="yatoon-language-check" aria-hidden="true"></span>').text(locale === selected ? '✓' : ''));
        $panel.append($choice);
      });
      $language.children(':not(input[type="hidden"])').remove();
      $language.append($picker.append($trigger, $panel));
    }
    if ($language.data('yatoon-flag-picker')) return;
    $language.data('yatoon-flag-picker', true);
    var picker = $picker[0], summary = $picker.find('summary')[0];
    function positionPanel() {
      if (!picker.open) return;
      var panel = $picker.find('.yatoon-language-panel')[0];
      panel.style.transform = '';
      var bounds = panel.getBoundingClientRect();
      var shift = Math.max(0, 16 - bounds.left) - Math.max(0, bounds.right - document.documentElement.clientWidth + 16);
      if (shift) panel.style.transform = 'translateX(' + shift + 'px)';
    }
    picker.addEventListener('toggle', function () {
      if (!picker.open) return;
      document.querySelectorAll('.yatoon-language-picker[open]').forEach(function (other) { if (other !== picker) other.open = false; });
      positionPanel();
    });
    window.addEventListener('resize', positionPanel);
    $language.on('submit.yatoonFlagPicker', function (event) {
      var submitter = event.originalEvent && event.originalEvent.submitter;
      if (submitter && submitter.name === 'yatoon_language' && submitter.value === picker.dataset.currentLanguage) {
        event.preventDefault(); picker.open = false; summary.focus();
      }
    });
    $(document).on('click.yatoonFlagPicker', function (event) { if (picker.open && !picker.contains(event.target)) picker.open = false; });
    $(document).on('keydown.yatoonFlagPicker', function (event) {
      if (event.key !== 'Escape' || !picker.open) return;
      var focused = picker.contains(document.activeElement);
      picker.open = false;
      if (focused) { summary.focus(); event.preventDefault(); }
    });
  }


  // Upgrade cached markup as well as the current PHP output to the same real layout tree.
  function normalizeRestaurantHeader() {
    var $header = $('.yatoon-app-topbar').first();
    if (!$header.length) return;
    $header.find('.yatoon-header-account').empty().append("<svg viewBox=\"0 0 24 24\" fill=\"none\" aria-hidden=\"true\" focusable=\"false\"><circle cx=\"12\" cy=\"7.5\" r=\"3.25\" stroke=\"currentColor\" stroke-width=\"1.8\"/><path d=\"M4.5 20a7.5 7.5 0 0 1 15 0h-15Z\" stroke=\"currentColor\" stroke-width=\"1.8\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/></svg>");
    if ($header.attr('data-yatoon-header') !== 'clean') {
      var $language = $header.find('.yatoon-language-switcher').detach();
      var $mark = $header.find('.yatoon-app-mark').first().detach();
      var $title = $header.find('.yatoon-app-title').first().detach();
      var $actions = $header.find('.yatoon-app-actions').first().detach();
      var $chip = $header.find('.yatoon-app-chip').add($actions.find('.yatoon-app-chip')).first().detach();
      var hours = $header.find('.yatoon-mobile-hours').text() || $actions.find('.yatoon-mobile-hours').text() || $title.find('.yatoon-order-hours-text').text();
      $title.find('.yatoon-header-hours,.yatoon-app-kicker').remove();
      $actions.find('.yatoon-header-service,.yatoon-mobile-hours').remove();
      $chip.find('.yatoon-app-chip-label').prependTo($chip);
      if (!$chip.find('.yatoon-status-dot').length) $('<span class="yatoon-status-dot" aria-hidden="true"></span>').prependTo($chip);
      var $main = $('<div class="yatoon-header-main yatoon-app-brand"></div>').append($mark,$title,$actions);
      var $service = $('<div class="yatoon-header-service"></div>').append($chip);
      if (hours) $('<span class="yatoon-mobile-hours yatoon-order-hours-text"></span>').text(hours).appendTo($service);
      $header.empty().attr('data-yatoon-header','clean').append($main);
      $service.append($language);
      if ($chip.length || hours || $language.length) $header.append($service);
    }
    var $service = $header.find('.yatoon-header-service');
    if (!$service.length) $service = $('<div class="yatoon-header-service"></div>').appendTo($header);
    var $info = $service.find('.yatoon-service-info');
    if (!$info.length) $info = $('<div class="yatoon-service-info"></div>').insertAfter($service.find('.yatoon-app-chip').first());
    if (!$info.parent().length) $info.appendTo($service);
    var $status = $('#yatoon-wrap .yatoon-ordering-status').first();
    // Cached headers used a div; summaries accept the equivalent inline live-status element.
    if ($status.is('div')) { var $inlineStatus = $('<span>').attr({class:$status.attr('class'),role:'status','aria-live':'polite','aria-atomic':'true'}).prop('hidden',$status.prop('hidden')).append($status.contents()); $status.replaceWith($inlineStatus); $status = $inlineStatus; }
    if ($status.length) $status.addClass('yatoon-header-pickup').attr({'role':'status','aria-live':'polite','aria-atomic':'true'}).prependTo($info);
    var $hours = $header.find('.yatoon-order-hours-text').first();
    if ($hours.length) {
      var $details = $hours.closest('.yatoon-hours-details');
      if (!$details.length) { $details = $('<details class="yatoon-hours-details"><summary></summary></details>'); $details.find('summary').text(wp.i18n.__('Ordering hours','yatoon-menu-online-ordering')); $details.append($hours); }
      if (!$details.children('summary').find('.yatoon-hours-label').length) $details.children('summary').wrapInner('<span class="yatoon-hours-label"></span>');
      // The summary line shows the hours itself (also for older cached markup) and is not a toggle.
      $details.children('summary').find('.yatoon-hours-label').first().text($hours.text());
      $details.children('summary').off('click.yatoonHours').on('click.yatoonHours', function (event) { event.preventDefault(); });
      $details.appendTo($info);
    }
    if (!$header.data('yatoon-responsive-header')) {
      $header.data('yatoon-responsive-header',true);
      var query = window.matchMedia('(max-width:640px)');
      function arrangeHeader() {
        if ($status.length) {
          if (query.matches && $hours.length) $status.appendTo($details.children('summary')); else $status.prependTo($info);
          var message = $status.data('message-compact');
          if (typeof message === 'string') $status.find('> span').text(message);
        }
        var $language = $header.find('.yatoon-language-switcher').first();
        if ($language.length) {
          enhanceRestaurantLanguagePicker($language);
          var $headerActions = $header.find('.yatoon-app-actions').first();
          if ($headerActions.length) $language.prependTo($headerActions);
          else $language.appendTo($service);
        }
        $info.find('.yatoon-hours-details').prop('open',!query.matches);
      }
      arrangeHeader();
      if (query.addEventListener) query.addEventListener('change',arrangeHeader); else query.addListener(arrangeHeader);
    }
    // An old page cache can omit the new stylesheet link while serving the new menu script.
    if (!document.getElementById('yatoon-restaurant-header-css')) {
      var script = document.querySelector('script[src*="/assets/js/menu."]');
      if (script) {
        var link = document.createElement('link'); link.id = 'yatoon-restaurant-header-css'; link.rel = 'stylesheet';
        link.href = script.src.replace(/assets\/js\/menu(?:\.min)?\.js(?:\?.*)?$/, 'assets/css/restaurant-header.css?ver=347-booking-flags');
        document.head.appendChild(link);
      }
    }
    // Likewise, enhance the previous full-width phone control when its cached HTML is used.
    if (!document.querySelector('.yatoon-phone-input-group') && $('#yatoon-phone-country').length) {
      var $picker = $('#yatoon-phone-country').closest('.yatoon-phone-country-select');
      var $phone = $('#yatoon-cust-phone');
      var $group = $('<div class="yatoon-phone-input-group"></div>').insertBefore($picker);
      $('<span class="yatoon-phone-prefix" aria-hidden="true"></span>').prependTo($picker);
      $group.append($picker,$phone); $phone.attr('autocomplete','tel-national');
    }
  }

  var aiStatusRequest = null;
  function refreshAiStatus() {
    var ai = window.yatoonMenu.ai || {}, $helper = $('#yatoon-ai-food-helper');
    if (!$helper.length || !ai.pending || aiStatusRequest) return;
    $helper.prop('hidden', true);
    aiStatusRequest = $.ajax({url:window.yatoonMenu.ajaxurl,type:'POST',dataType:'json',timeout:60000,
      data:{action:'yatoon_menu_ai_status',nonce:window.yatoonMenu.nonce}})
      .done(function (response) {
        if (!response || !response.success || !response.data) return;
        ai.available = !!response.data.available; ai.status = response.data.status || ''; ai.pending = false;
        $helper.prop('hidden', !ai.available);
      }).always(function () { aiStatusRequest = null; });
  }
  $(document).on('visibilitychange', function () { if (!document.hidden) refreshAiStatus(); });
  $(function () { window.setTimeout(refreshAiStatus, 0); });

  function initCompactMenu(){
    var cfg=window.yatoonMenu,$wrap=$('#yatoon-wrap');
    if(cfg.compact_menu){$wrap.addClass('yatoon-compact-menu');$('.yatoon-menu-header').hide();
    }
    var $assistant=$('#yatoon-ai-food-helper');if($assistant.length&&(cfg.ai||{}).available===false&&!(cfg.ai||{}).pending){$assistant.remove();}
  }

  function initExperience() {
    var $wrap = $('#yatoon-wrap');
    if (parseInt(window.yatoonMenu.ordering_enabled, 10) !== 1) {
      if (window.yatoonMenu.compact_menu) initCompactMenu();
      $wrap.addClass('yatoon-menu-only').removeClass('yatoon-ordering-enabled yatoon-has-summary');
      $wrap.find('.yatoon-desktop-order, .yatoon-item-add-circle, .yatoon-feat-add').remove();
      $('#yatoon-cart-icon-wrap, #yatoon-fab, #yatoon-backdrop, #yatoon-drawer, #yatoon-confirm-overlay, #yatoon-checkout-overlay').remove();
      return;
    }
    $wrap.addClass('yatoon-ordering-enabled').removeClass('yatoon-menu-only');
    if (!$('#yatoon-wrap').length) return;
    var $article=$('#yatoon-wrap').closest('article');if($article.length){$article.addClass('yatoon-has-menu-shortcode').children('.entry-header').find('.entry-title').attr('aria-hidden','true');}
    var $priceDetails=$(("<details class=\"yatoon-price-breakdown\"><summary><span class=\"yatoon-pb-label\">"+""+escHtml(wp.i18n.__("Total","yatoon-menu-online-ordering"))+"</span> "+"<strong id=\"yatoon-price-summary-total\">"+""+escHtml(wp.i18n.__("Checking…","yatoon-menu-online-ordering"))+""+"</strong><span>"+""+escHtml(wp.i18n.__("Price breakdown","yatoon-menu-online-ordering"))+""+"</span></summary></details>"));
    $priceDetails.insertAfter('#yatoon-edit-cart-btn').append($('#yatoon-order-totals'));
    $('<div id="yatoon-total-feedback" class="yatoon-total-feedback" role="status" hidden></div>').insertAfter($priceDetails);
    $(document).on('click','#yatoon-retry-total',function(){refreshPreviewTotals(true);});
    $('#yatoon-slot-date').on('change', function () { renderAvailableTimes(); resetStripePaymentElement(); refreshPreviewTotals(); });
    $('#yatoon-slot-time').on('change', function () { $('#yatoon-time-val').val($(this).val()); resetStripePaymentElement(); refreshPreviewTotals(); });
    $('#yatoon-refresh-times').on('click', refreshAvailableTimes);
    window.setInterval(function(){if(!document.hidden && !$('#yatoon-success-overlay').is(':visible') && (!$('#yatoon-checkout-overlay').hasClass('open') || (!$('#yatoon-place-btn').prop('disabled') && !$('#yatoon-paypal-btn-wrap').is(':visible'))))refreshAvailableTimes();},60000);
    $('input[name="yt_pickup_mode"]').on('change', function () { $('#yatoon-checkout-asap-estimate').prop('hidden',$(this).val()!=='asap' || currentFulfillment() === 'delivery'); refreshAvailableTimes(); });
    $(document).on('visibilitychange', function () { if (!document.hidden && $('#yatoon-checkout-overlay').hasClass('open')) refreshAvailableTimes(); });
    var $legacyHeader = $wrap.children('.yatoon-menu-header');
    if (!$legacyHeader.children(':visible').length) $legacyHeader.hide();
    initServicePicker();
    $wrap.addClass('yatoon-has-summary');
    $('<aside class="yatoon-desktop-order">')
      .attr('aria-label', wp.i18n.__('Your selection', 'yatoon-menu-online-ordering'))
      .append('<div class="yatoon-desktop-order-inner"></div>')
      .appendTo($wrap.find('.yatoon-catalog-layout'));
    initHeaderCart();
    renderDesktopOrder();
    refreshAvailableTimes();
  }
  function reorderFromCurrentMenu(order, $button) {
    $button.prop('disabled',true).text(wp.i18n.__("Checking menu…","yatoon-menu-online-ordering"));
    $.post(window.yatoonMenu.ajaxurl,{action:'yatoon_reorder_preview',nonce:window.yatoonMenu.nonce,order_number:order.order_number,location_key:window.yatoonMenu.location_key || ''})
      .done(function (res) {
        if (!res.success) { showToast(res.data || wp.i18n.__("Could not check this order.","yatoon-menu-online-ordering")); return; }
        var items=(res.data.items || []).map(function (item) {
          var next={id:item.id,name:item.name,qty:parseInt(item.qty,10),basePrice:parseFloat(item.base_price),unitPrice:parseFloat(item.unit_price),lineTotal:parseFloat(item.line_total),modifiers:item.modifiers || [],special_instructions:item.special_instructions || ''};
          next.key=cartItemKey(next);return next;
        });
        var $dialog=$(("<dialog class=\"yatoon-reorder-dialog\" aria-labelledby=\"yatoon-reorder-heading\"><h2 id=\"yatoon-reorder-heading\">"+""+escHtml(wp.i18n.__("Review your reorder","yatoon-menu-online-ordering"))+""+"</h2><p>"+""+escHtml(wp.i18n.__("Current menu prices apply. Please review your options and dietary notes.","yatoon-menu-online-ordering"))+""+"</p><ul class=\"yatoon-reorder-items\"></ul><ul class=\"yatoon-reorder-changes\"></ul><div class=\"yatoon-reorder-actions\"></div></dialog>"));
        items.forEach(function (item) { $('<li>').text(item.qty+' × '+item.name+' · '+money(item.unitPrice*item.qty)+(item.special_instructions?' — '+item.special_instructions:'')).appendTo($dialog.find('.yatoon-reorder-items')); });
        (res.data.changes||[]).forEach(function (message) { $('<li>').text(message).appendTo($dialog.find('.yatoon-reorder-changes')); });
        if (!items.length) $('<p>').text(wp.i18n.__("None of these dishes can currently be reordered. Choose dishes from the current menu.","yatoon-menu-online-ordering")).insertBefore($dialog.find('.yatoon-reorder-actions'));
        function apply(mode) {
          if (mode==='replace') state.cart=items;
          else items.forEach(function (item) { var found=state.cart.filter(function (old) { return old.key===item.key; })[0];if(found){found.qty+=item.qty;found.unitPrice=item.unitPrice;found.basePrice=item.basePrice;found.lineTotal=found.unitPrice*found.qty;}else state.cart.push(item); });
          saveCart();updateCartUI();refreshPreviewTotals();$dialog[0].close();
          $('#yatoon-auth-overlay').removeClass('open').attr('aria-hidden','true');unlockBody('auth');openDrawer();refreshAvailableTimes();
        }
        if (items.length && state.cart.length) $(("<button type=\"button\" class=\"yatoon-checkout-btn\">"+""+escHtml(wp.i18n.__("Add to my cart","yatoon-menu-online-ordering"))+""+"</button>")).on('click',function(){apply('merge');}).appendTo($dialog.find('.yatoon-reorder-actions'));
        if (items.length) $('<button type="button" class="yatoon-checkout-btn">').text(state.cart.length?wp.i18n.__("Replace my cart","yatoon-menu-online-ordering"):wp.i18n.__("Add to cart","yatoon-menu-online-ordering")).on('click',function(){apply('replace');}).appendTo($dialog.find('.yatoon-reorder-actions'));
        $(("<button type=\"button\" class=\"yatoon-edit-cart-btn\">"+""+escHtml(wp.i18n.__("Cancel","yatoon-menu-online-ordering"))+""+"</button>")).on('click',function(){$dialog[0].close();}).appendTo($dialog.find('.yatoon-reorder-actions'));
        ($('#yatoon-app').length ? $('#yatoon-app') : $('body')).append($dialog);$dialog.on('keydown',function(e){if(e.key==='Escape'||e.key==='Tab')e.stopPropagation();});$dialog.on('close',function(){$dialog.remove();});$dialog[0].showModal();
      }).fail(function(){showToast(wp.i18n.__("Could not connect. Your current cart was kept.","yatoon-menu-online-ordering"));})
      .always(function(){$button.prop('disabled',false).text(wp.i18n.__("Order again","yatoon-menu-online-ordering"));});
  }

  function closeHeaderCart() {
    $('#yatoon-cart-popover').attr('hidden', 'hidden');
    $('#yatoon-header-cart-btn').attr('aria-expanded', 'false');
  }
  function initHeaderCart() {
    var $actions = $('.yatoon-app-actions').first();
    if (!$actions.length || $('.yatoon-header-cart').length) return;
    var $cart = $('<div class="yatoon-header-cart"></div>');
    var $btn = $('<button type="button" class="yatoon-header-cart-btn" id="yatoon-header-cart-btn" aria-haspopup="true" aria-expanded="false" aria-controls="yatoon-cart-popover"></button>');
    $btn.append('<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="9" cy="20" r="1.5"></circle><circle cx="18" cy="20" r="1.5"></circle><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 1.9-1.4L21 8H7"></path></svg>');
    $('<span class="yatoon-header-cart-label">').text(wp.i18n.__("Cart","yatoon-menu-online-ordering")).appendTo($btn);
    $('<span class="yatoon-header-cart-count" aria-hidden="true">').text('0').appendTo($btn);
    $('<span class="yatoon-header-cart-total" aria-hidden="true">').text(money(0)).appendTo($btn);
    var $pop = $(("<div class=\"yatoon-cart-popover\" id=\"yatoon-cart-popover\" role=\"region\" aria-label=\""+""+escHtml(wp.i18n.__("Order summary","yatoon-menu-online-ordering"))+""+"\" hidden></div>"));
    $('<div class="yatoon-desktop-order-inner"></div>').appendTo($pop);
    $cart.append($btn, $pop);
    var $account = $actions.find('.yatoon-header-account').first();
    if ($account.length) $cart.insertBefore($account); else $actions.append($cart);
    function setOpen(open) {
      if (open) $pop.removeAttr('hidden'); else $pop.attr('hidden', 'hidden');
      $btn.attr('aria-expanded', open ? 'true' : 'false');
    }
    $btn.on('click', function (e) { e.stopPropagation(); setOpen($pop.attr('hidden') !== undefined); });
    $(document).on('click', function (e) { if ($pop.attr('hidden') === undefined && !$(e.target).closest('.yatoon-header-cart').length) setOpen(false); });
    $(document).on('keydown', function (e) { if (e.key === 'Escape' && $pop.attr('hidden') === undefined) { setOpen(false); $btn.trigger('focus'); } });
  }

  function copyText(text) {
    var done = function () { return true; };
    if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) { return navigator.clipboard.writeText(text); }
    return new Promise(function (resolve, reject) {
      var ta = document.createElement('textarea');
      ta.value = text; ta.setAttribute('readonly', ''); ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
      document.body.appendChild(ta); ta.select();
      var ok = false;
      try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
      document.body.removeChild(ta);
      if (ok) { resolve(done()); } else { reject(new Error('copy')); }
    });
  }

  function shareOut(title, text, url, copiedMessage) {
    // The link goes inside the text so "Copy" and chat apps keep it; a link-only share passes the url on its own.
    var full = (text ? text + '\n' : '') + url;
    var payload = text ? { title: title, text: full } : { title: title, url: url };
    var fallback = function () { copyText(full).then(function () { showToast(copiedMessage); }, function () {}); };
    if (navigator.share) {
      navigator.share(payload).catch(function (err) { if (!err || err.name !== 'AbortError') { fallback(); } });
      return;
    }
    fallback();
  }

  function shareParams() { return ['yatoon_dish', 'yatoon_cart']; }

  function shareLink(params) {
    var u = new URL(window.yatoonMenu.share_url || window.location.pathname, window.location.origin);
    // Keep only WordPress routing parameters from the menu permalink.
    Array.from(u.searchParams.keys()).forEach(function (key) {
      if (['p', 'page_id', 'pagename', 'post_type', 'lang'].indexOf(key) < 0) { u.searchParams.delete(key); }
    });
    u.hash = '';
    Object.keys(params || {}).forEach(function (key) { u.searchParams.set(key, params[key]); });
    return u.toString();
  }

  function encodeShare(value) {
    var bytes = new TextEncoder().encode(JSON.stringify(value)), bin = '';
    bytes.forEach(function (byte) { bin += String.fromCharCode(byte); });
    return window.btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }

  function decodeShare(token) {
    try {
      var b64 = String(token).replace(/-/g, '+').replace(/_/g, '/');
      while (b64.length % 4) { b64 += '='; }
      var bin = window.atob(b64), bytes = new Uint8Array(bin.length);
      for (var i = 0; i < bin.length; i++) { bytes[i] = bin.charCodeAt(i); }
      return JSON.parse(new TextDecoder().decode(bytes));
    } catch (err) { return null; }
  }

  function shareDish() {
    var item = state.modalItem;
    if (!item) { return; }
    shareOut(item.name, '', shareLink({ yatoon_dish: item.id }), wp.i18n.__("Link copied","yatoon-menu-online-ordering"));
  }

  function shareOrder() {
    if (!state.cart.length) { return; }
    var shop = (window.yatoonMenu && window.yatoonMenu.restaurant_name) || document.title;
    var total = 0, lines = [wp.i18n.sprintf(wp.i18n.__("My order from %s","yatoon-menu-online-ordering"), shop), ''], packed = [];
    state.cart.forEach(function (item) {
      total += item.qty * item.unitPrice;
      lines.push(item.qty + ' × ' + item.name + ' — ' + money(item.qty * item.unitPrice));
      var groups = [];
      (item.modifiers || []).forEach(function (group) {
        var opts = (group.options || []).map(function (o) { return o.display_name || o.name; }).join(', ');
        if (opts) { lines.push('   ' + (group.display_group || group.group) + ': ' + opts); }
        groups.push([group.group, (group.options || []).map(function (o) { return o.name; })]);
      });
      packed.push([item.id, item.qty, groups]);
    });
    lines.push('', wp.i18n.__("Item subtotal","yatoon-menu-online-ordering") + ': ' + money(total));
    shareOut(shop, lines.join('\n'), shareLink({ yatoon_cart: encodeShare(packed) }), wp.i18n.__("Order copied","yatoon-menu-online-ordering"));
  }

  function cleanShareParams() {
    var u = new URL(window.location.href), had = /^#yatoon-dish-/.test(u.hash);
    shareParams().forEach(function (key) { if (u.searchParams.has(key)) { had = true; u.searchParams.delete(key); } });
    if (!had) { return; }
    if (/^#yatoon-dish-/.test(u.hash)) { u.hash = ''; }
    try { window.history.replaceState({}, '', u.pathname + u.search + u.hash); } catch (err) {}
  }

  function openSharedDish() {
    var q = new URLSearchParams(window.location.search).get('yatoon_dish'), m = /^#yatoon-dish-(\d+)$/.exec(window.location.hash || '');
    var id = parseInt(q || (m && m[1]) || '', 10);
    if (!id) { return; }
    cleanShareParams();
    var $el = $('.yatoon-item[data-id="' + id + '"], .yatoon-feat-card[data-id="' + id + '"]').first();
    if (!$el.length) { return; }
    var data = menuDataFromElement($el);
    if (data.stock === 0 || parseInt(window.yatoonMenu.ordering_paused, 10) || !parseInt(window.yatoonMenu.ordering_enabled, 10)) { return; }
    openModal(data);
  }

  function cartFromShare(list) {
    var lines = [], skipped = 0;
    (Array.isArray(list) ? list : []).slice(0, 30).forEach(function (entry) {
      if (!Array.isArray(entry)) { skipped++; return; }
      var id = parseInt(entry[0], 10), qty = parseInt(entry[1], 10);
      var $el = id ? $('.yatoon-item[data-id="' + id + '"], .yatoon-feat-card[data-id="' + id + '"]').first() : $();
      if (!$el.length || !(qty > 0)) { skipped++; return; }
      var data = menuDataFromElement($el);
      if (data.stock === 0) { skipped++; return; }
      var mods = [], extra = 0, ok = true;
      (Array.isArray(entry[2]) ? entry[2] : []).forEach(function (pair) {
        var group = (data.modifiers || []).filter(function (g) { return g.name === pair[0]; })[0];
        if (!group) { ok = false; return; }
        var opts = [];
        (Array.isArray(pair[1]) ? pair[1] : []).forEach(function (name) {
          var option = (group.options || []).filter(function (o) { return o.name === name; })[0];
          if (!option) { ok = false; return; }
          opts.push({ name: option.name, display_name: option.display_name || option.name, price: parseFloat(option.price || 0) });
          extra += parseFloat(option.price || 0);
        });
        if (opts.length) { mods.push({ group: group.name, display_group: displayLabel(group.display_name || group.name), options: opts }); }
      });
      if (!ok) { skipped++; return; }
      qty = Math.min(qty, data.max || 10);
      var line = { id: data.id, name: data.name, qty: qty, basePrice: data.price, unitPrice: data.price + extra, lineTotal: (data.price + extra) * qty, modifiers: mods, special_instructions: '' };
      line.key = cartItemKey(line);
      lines.push(line);
    });
    return { lines: lines, skipped: skipped };
  }

  function restoreSharedOrder() {
    var token = new URLSearchParams(window.location.search).get('yatoon_cart');
    if (!token) { return; }
    cleanShareParams();
    if (!parseInt(window.yatoonMenu.ordering_enabled, 10) || parseInt(window.yatoonMenu.ordering_paused, 10)) { return; }
    var res = cartFromShare(decodeShare(token));
    if (!res.lines.length) { showToast(wp.i18n.__("This shared order is no longer available.","yatoon-menu-online-ordering")); return; }
    var total = 0;
    var summary = res.lines.map(function (line) { total += line.lineTotal; return line.qty + ' × ' + line.name; }).join(', ') + ' — ' + money(total);
    if (res.skipped) { summary += '\n' + wp.i18n.__("Some dishes are no longer available and were skipped.","yatoon-menu-online-ordering"); }
    showConfirm({
      title: wp.i18n.__("Order shared with you","yatoon-menu-online-ordering"),
      message: summary,
      confirmText: wp.i18n.__("Add to my order","yatoon-menu-online-ordering"),
      cancelText: wp.i18n.__("No thanks","yatoon-menu-online-ordering"),
      onConfirm: function () {
        if (accountRequiredForCheckout() && !state.auth.loggedIn) {
          openAuthModal();
          showAuthMessage(wp.i18n.__("Please sign in or create an account before adding items to your order.","yatoon-menu-online-ordering"), true);
          return;
        }
        res.lines.forEach(function (line) {
          var existing = state.cart.filter(function (c) { return c.key === line.key; })[0];
          if (existing) { existing.qty += line.qty; existing.lineTotal = existing.unitPrice * existing.qty; } else { state.cart.push(line); }
        });
        resetStripePaymentElement();
        saveCart();
        updateCartUI();
        refreshPreviewTotals();
        showToast(wp.i18n.__("Your saved order is ready.","yatoon-menu-online-ordering"));
      }
    });
  }

  function getServiceModes() {
    return {
      dinein: {
        label: wp.i18n.__('Table order', 'yatoon-menu-online-ordering'),
        context: wp.i18n.__('Ordering at the restaurant. Confirm your table when you check out.', 'yatoon-menu-online-ordering'),
        review: wp.i18n.__('Review table order', 'yatoon-menu-online-ordering')
      },
      pickup: {
        label: wp.i18n.__('Pickup', 'yatoon-menu-online-ordering'),
        context: wp.i18n.__('Pick up at the restaurant. Choose a collection time at checkout.', 'yatoon-menu-online-ordering'),
        review: wp.i18n.__('Continue to pickup', 'yatoon-menu-online-ordering')
      },
      delivery: {
        label: wp.i18n.__('Delivery', 'yatoon-menu-online-ordering'),
        context: wp.i18n.__('Enter your address at checkout to confirm your delivery area and fees.', 'yatoon-menu-online-ordering'),
        review: wp.i18n.__('Continue to delivery', 'yatoon-menu-online-ordering')
      }
    };
  }

  function initServicePicker() {
    var services = window.yatoonMenu.fulfillment || {};
    var modes = getServiceModes();
    var keys = Object.keys(modes).filter(function (key) { return Object.prototype.hasOwnProperty.call(services, key); });
    if (!keys.length) return;

    var $bar = $('<div class="yatoon-service-picker">').insertAfter('#yatoon-wrap .yatoon-app-topbar');
    var $buttons = $('<div class="yatoon-service-options" role="group">')
      .attr('aria-label', wp.i18n.__('Order method', 'yatoon-menu-online-ordering')).appendTo($bar);
    var $context = $('<p id="yatoon-service-help" class="yatoon-service-help" role="status">').appendTo($bar);
    var $searchWrap = $bar.siblings('.yatoon-search-wrap');
    $searchWrap.find('.yatoon-search-box').appendTo($bar);
    if (!$searchWrap.children().length) $searchWrap.hide();

    if (keys.length === 1) {
      $('<strong class="yatoon-service-single">').text(modes[keys[0]].label).appendTo($buttons);
    } else {
      keys.forEach(function (key) {
        $('<button type="button" class="yatoon-service-option" aria-describedby="yatoon-service-help">')
          .attr('data-service', key).text(modes[key].label).appendTo($buttons);
      });
      $buttons.on('click', 'button', function () {
        var key = this.getAttribute('data-service');
        if (key !== currentFulfillment()) {
          $('input[name="yatoon_fulfillment"]').filter(function () { return this.value === key; })
            .prop('checked', true).trigger('change');
        }
      });
    }

    function syncService() {
      var active = currentFulfillment();
      $buttons.find('button').each(function () {
        $(this).attr('aria-pressed', this.getAttribute('data-service') === active ? 'true' : 'false');
      });
      var table = active === 'dinein' ? fieldVal('#yatoon-table-label').trim() : '';
      var text = table
        ? wp.i18n.sprintf(
          /* translators: %s: table name or number. */
          wp.i18n.__('Ordering for %s.', 'yatoon-menu-online-ordering'), table
        )
        : (modes[active] || modes.pickup).context;
      $context.text(text);
    }
    $(document).on('change', 'input[name="yatoon_fulfillment"]', function () {
      syncService();
      renderDesktopOrder();
    });
    $(document).on('input change', '#yatoon-table-label', syncService);
    syncService();
  }

  function renderDesktopOrder() {
    var count = 0, total = 0;
    state.cart.forEach(function (item) { count += item.qty; total += item.qty * item.unitPrice; });
    var $cart = $('.yatoon-header-cart');
    $cart.toggleClass('has-items', count > 0);
    $cart.find('.yatoon-header-cart-count').text(count);
    $cart.find('.yatoon-header-cart-total').text(money(total));
    $cart.find('.yatoon-header-cart-btn').attr('aria-label', count ? wp.i18n.sprintf(wp.i18n._n('Cart: %1$d item, %2$s','Cart: %1$d items, %2$s',count,'yatoon-menu-online-ordering'),count,money(total)) : wp.i18n.__('Cart, empty','yatoon-menu-online-ordering'));
    var modes = getServiceModes();
    var selected = currentFulfillment();
    var mode = modes[selected] || modes.pickup;

    $('.yatoon-desktop-order-inner').each(function () {
      var $summary = $(this);
      var previousScroll = $summary.find('.yatoon-desktop-order-list').scrollTop() || 0;
      var activeControl = this.contains(document.activeElement) ? $(document.activeElement).closest('.yatoon-cart-qty-btn') : $();
      var focusIndex = activeControl.attr('data-index');
      var focusDelta = activeControl.attr('data-delta');
      var $header = $('<div class="yatoon-selection-header">').appendTo($summary.empty());
      var $titleRow = $('<div class="yatoon-selection-title-row">').appendTo($header);
      $('<h2>').text(wp.i18n.__('Your selection', 'yatoon-menu-online-ordering')).appendTo($titleRow);
      if (count) {
        var $actions = $('<div class="yatoon-selection-actions">').appendTo($titleRow);
        $('<button type="button" class="yatoon-selection-edit">').text(wp.i18n.__('Edit', 'yatoon-menu-online-ordering'))
          .attr('aria-label', wp.i18n.__('Edit order', 'yatoon-menu-online-ordering'))
          .on('click', function () { closeHeaderCart(); openDrawer(); }).appendTo($actions);
        var shareLabel = wp.i18n.__('Share order', 'yatoon-menu-online-ordering');
        $('<button type="button" class="yatoon-selection-share">')
          .attr({'aria-label': shareLabel, title: shareLabel})
          .html('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 12v7a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-7"></path><path d="M16 6l-4-4-4 4"></path><path d="M12 2v13"></path></svg>')
          .on('click', shareOrder).appendTo($actions);
      }
      $('<span class="yatoon-selection-mode">').text(mode.label).appendTo($header);
      if (count) {
        $('<span class="yatoon-selection-count">').text(wp.i18n.sprintf(
          /* translators: %d: number of dishes in the cart. */
          wp.i18n._n('%d item', '%d items', count, 'yatoon-menu-online-ordering'), count
        )).appendTo($header);
      }
      if (count) {
        var $items = $('<div class="yatoon-desktop-order-list">').toggleClass('yatoon-order-list-scroll', state.cart.length > 10).appendTo($summary);
        state.cart.forEach(function (item, idx) {
          var $line = $('<div class="yatoon-review-row yatoon-order-line">').appendTo($items);
          var $top = $('<div class="yatoon-order-line-top">').appendTo($line);
          $('<span class="yatoon-order-line-name">').text(item.name).appendTo($top);
          $('<strong>').text(money(item.qty * item.unitPrice)).appendTo($top);
          (item.modifiers || []).forEach(function (group) {
            var choices = (group.options || []).map(function (option) {
              return option.display_name || option.name;
            }).join(', ');
            if (choices) {
              $('<div class="yatoon-order-line-detail">').text((group.display_group || group.group) + ': ' + choices).appendTo($line);
            }
          });
          if (item.special_instructions) {
            $('<div class="yatoon-order-line-detail yatoon-order-line-note">').text(item.special_instructions).appendTo($line);
          }

          var $quantity = $('<div class="yatoon-order-line-qty">').appendTo($line);
          $('<button type="button" class="yatoon-cart-qty-btn">')
            .attr({'data-index': idx, 'data-delta': -1, 'aria-label': wp.i18n.__('Decrease quantity', 'yatoon-menu-online-ordering')})
            .text('−').appendTo($quantity);
          $('<span class="yatoon-order-line-count">').text(item.qty).appendTo($quantity);
          $('<button type="button" class="yatoon-cart-qty-btn">')
            .attr({'data-index': idx, 'data-delta': 1, 'aria-label': wp.i18n.__('Increase quantity', 'yatoon-menu-online-ordering')})
            .text('+').appendTo($quantity);
        });
        $items.scrollTop(previousScroll);
      } else {
        $('<p class="yatoon-order-empty">').text(wp.i18n.__('Add a dish to start your order.', 'yatoon-menu-online-ordering')).appendTo($summary);
      }

      var $total = $('<div class="yatoon-desktop-order-total">').appendTo($summary);
      $('<span>').text(wp.i18n.__('Item subtotal', 'yatoon-menu-online-ordering')).appendTo($total);
      $('<strong>').text(money(total)).appendTo($total);
      $('<p class="yatoon-selection-fees">').text(
        wp.i18n.__('Taxes and any service or delivery fees are shown at checkout.', 'yatoon-menu-online-ordering')
      ).appendTo($summary);
      var $review = $('<button type="button" class="yatoon-checkout-btn">').text(mode.review).prop('disabled', !count)
        .on('click', function () {
          closeHeaderCart();
          if (selected === 'dinein') {
            openDrawer();
          } else {
            openCheckout();
          }
        }).appendTo($summary);
      if (activeControl.length) {
        var nextControl = $summary.find('.yatoon-cart-qty-btn').filter(function () {
          return this.getAttribute('data-index') === focusIndex && this.getAttribute('data-delta') === focusDelta;
        })[0];
        if (nextControl) nextControl.focus({preventScroll: true});
        else if (count && $review[0]) $review[0].focus({preventScroll: true});
      }
    });
  }

}(jQuery));
