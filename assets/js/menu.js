(function ($) {
  'use strict';

  if (!window.yatoonMenu) {
    return;
  }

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
  var previousFocus = null;

  // Browsers and password managers can mistake the WordPress admin account
  // for a customer field and inject values such as "admin" into the public
  // menu. Keep guest inputs opt-out of autofill and clear only those injected
  // sentinel values before the customer starts typing.
  function protectGuestInputs() {
    var $fields = $('#yatoon-wrap').find('input, textarea');
    if (!$fields.length) return;
    $fields.each(function () {
      var $field = $(this);
      var type = String($field.attr('type') || 'text').toLowerCase();
      if (type !== 'radio' && type !== 'checkbox' && type !== 'hidden') {
        $field.attr({
          autocomplete: 'off',
          'data-lpignore': 'true',
          'data-1p-ignore': 'true'
        });
      }
    });
    $fields.on('focus input change keydown', function (event) {
      if (event.type !== 'focus' || String($(this).val() || '').trim() === '') {
        $(this).data('yatoon-user-edited', true);
      }
    });
    var clearInjectedAdminValue = function () {
      $fields.each(function () {
        var $field = $(this);
        if ($field.data('yatoon-user-edited') || $field.is(':focus')) return;
        var value = String($field.val() || '').trim();
        if (/^(admin|administrator|wp-admin)$/i.test(value)) {
          $field.val('').removeAttr('value').attr('aria-autocomplete', 'none');
        }
      });
    };
    clearInjectedAdminValue();
    setTimeout(clearInjectedAdminValue, 120);
    setTimeout(clearInjectedAdminValue, 650);
  }

  function money(value) {
    var currency = window.yatoonMenu.currency || {};
    var symbol = currency.symbol || '$';
    var decimals = currency.decimals == null ? 2 : parseInt(currency.decimals, 10);
    var amount = parseFloat(value || 0).toFixed(isNaN(decimals) ? 2 : decimals);
    return currency.position === 'right' ? amount + symbol : symbol + amount;
  }

  function escHtml(value) {
    return $('<div>').text(value == null ? '' : String(value)).html();
  }

  function displayLabel(value) {
    return String(value || '').toLowerCase() === 'spice level' ? 'Spicy Level' : value;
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
    if (state.cart.length) showToast('Your saved order is ready.');
  }

  function saveCustomerDraft() {
    var storage = safeStorage();
    if (!storage) return;
    storage.setItem(customerStorageKey, JSON.stringify({
      name: fieldVal('#yatoon-cust-name'),
      phone: fieldVal('#yatoon-cust-phone'),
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
    $('#yatoon-cust-email').val(saved.email || '');
  }

  function showToast(message) {
    var $toast = $('#yatoon-toast');
    if (!$toast.length) {
      $toast = $('<div id="yatoon-toast" class="yatoon-toast" role="status" aria-live="polite"></div>').appendTo('body');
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

  function lockBody(layer) {
    // Layers (drawer/checkout/modal/auth) can stack -- e.g. the modifier modal
    // opening on top of the cart drawer. Track them as a stack rather than a
    // single value so closing an inner layer doesn't unlock the page while an
    // outer layer is still open behind it (which left scrolling permanently
    // stuck/broken once that happened).
    if (layer && layerStack.indexOf(layer) === -1) {
      layerStack.push(layer);
    }
    if (!previousFocus) {
      previousFocus = document.activeElement;
    }
    $('body').addClass('yatoon-layer-open').css('overflow', 'hidden');
  }

  function unlockBody(layer) {
    if (layer) {
      var idx = layerStack.indexOf(layer);
      if (idx !== -1) layerStack.splice(idx, 1);
    } else {
      layerStack = [];
    }
    if (layerStack.length > 0) return;
    $('body').removeClass('yatoon-layer-open').css('overflow', '');
    if (previousFocus && previousFocus.focus) {
      try { previousFocus.focus({ preventScroll: true }); } catch (e) {}
    }
    previousFocus = null;
  }

  function focusFirst($scope) {
    var $focusable = $scope.find('button:not([disabled]), [href], input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])').filter(':visible').first();
    if ($focusable.length) window.setTimeout(function () { $focusable.trigger('focus'); }, 40);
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

  function initLayerControls() {
    $(document).on('keydown', function (e) {
      if (e.key === 'Escape') {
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
          $('#yatoon-auth-overlay').removeClass('open');
          unlockBody('auth');
        }
      }
      if ($('#yatoon-modal-overlay').hasClass('open')) trapFocus(e, $('#yatoon-modal-sheet'));
      if ($('#yatoon-checkout-overlay').hasClass('open')) trapFocus(e, $('#yatoon-checkout-overlay'));
      if ($('#yatoon-drawer').hasClass('open')) trapFocus(e, $('#yatoon-drawer'));
      if ($('#yatoon-auth-overlay').hasClass('open')) trapFocus(e, $('#yatoon-auth-overlay'));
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
      price: parseFloat($item.attr('data-price') || '0'),
      description: $item.attr('data-desc') || '',
      image: $item.attr('data-img') || '',
      modifiers: parseJSON($item.attr('data-modifiers'), []),
      stock: parseInt($item.attr('data-stock') || '-1', 10),
      max: parseInt($item.attr('data-max') || '10', 10)
    };
  }

  function initSearch() {
    var $search = $('#yatoon-search');
    var $clear = $('#yatoon-search-clear');
    var $results = $('#yatoon-search-results');
    var $list = $('#yatoon-search-list');
    var $body = $('#yatoon-menu-body');
    function resetSearch(force) {
      if (!force && $search.data('yatoon-user-typed')) return;
      $search.val('').prop('readonly', false);
      $search.data('yatoon-user-typed', false);
      $clear.hide();
      $results.hide();
      $body.show();
    }

    resetSearch(true);
    setTimeout(resetSearch, 80);
    setTimeout(resetSearch, 450);
    setTimeout(resetSearch, 1200);
    $(window).on('pageshow', resetSearch);
    $search.on('focus pointerdown touchstart', function () {
      $(this).prop('readonly', false);
      if ($(this).val() && !$(this).data('yatoon-user-typed')) {
        resetSearch(true);
      }
    });

    $search.on('input', function () {
      $(this).data('yatoon-user-typed', true);
      var query = $(this).val().trim().toLowerCase();
      $clear.toggle(query.length > 0);
      if (!query) {
        $results.hide();
        $body.show();
        return;
      }
      var matched = [];
      $('.yatoon-item').each(function () {
        if (String($(this).attr('data-search') || '').indexOf(query) !== -1) {
          matched.push($(this).prop('outerHTML'));
        }
      });
      $body.hide();
      $list.html(matched.length ? matched.join('') : '<p style="color:#aaa;padding:20px 0">No results found.</p>');
      $results.show();
      markFavoriteButtons();
    });

    $clear.on('click', function () {
      $search.val('').trigger('input').focus();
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
          $sheet.stop(true).animate({ scrollTop: Math.max(0, target) }, 180);
        } else if (el && el.scrollIntoView) {
          el.scrollIntoView({ block: 'center', behavior: 'smooth' });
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
    $(document).on('click', '.yatoon-cat-tab, .yatoon-mobile-cat-pill', function (e) {
      e.preventDefault();
      scrollToSection($(this).attr('data-target'));
    });

    $('#yatoon-cat-prev').on('click', function () {
      $('#yatoon-cat-nav-inner').animate({ scrollLeft: '-=280' }, 200);
    });
    $('#yatoon-cat-next').on('click', function () {
      $('#yatoon-cat-nav-inner').animate({ scrollLeft: '+=280' }, 200);
    });
    $('#yatoon-feat-prev').on('click', function () {
      $('#yatoon-featured-track').animate({ scrollLeft: '-=280' }, 200);
    });
    $('#yatoon-feat-next').on('click', function () {
      $('#yatoon-featured-track').animate({ scrollLeft: '+=280' }, 200);
    });
    $('#yatoon-cat-hamburger, #yatoon-cat-nav-icon').on('click', function (e) {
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
      if ($(e.target).closest('#yatoon-cat-panel, #yatoon-cat-hamburger, #yatoon-cat-nav-icon').length) return;
      closeCategoryPanel();
    });

    updateActiveCategory();
    $(window).on('scroll resize', throttle(function () {
      updateActiveCategory();
      closeCategoryPanel();
    }, 120));
  }

  function openCategoryPanel($trigger) {
    var $panel = $('#yatoon-cat-panel');
    var isMobile = window.matchMedia && window.matchMedia('(max-width: 640px)').matches;
    $panel.removeClass('is-popover is-sheet');

    if (isMobile) {
      syncCategoryPanelCurrent();
      $panel.addClass('is-sheet').css('display', 'flex').attr('aria-hidden', 'false');
      $('#yatoon-cat-hamburger, #yatoon-cat-nav-icon').attr('aria-expanded', 'true');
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
    $('#yatoon-cat-hamburger, #yatoon-cat-nav-icon').attr('aria-expanded', 'true');
  }

  function closeCategoryPanel() {
    $('#yatoon-cat-panel').hide().removeClass('is-popover is-sheet').attr('aria-hidden', 'true');
    $('#yatoon-cat-hamburger, #yatoon-cat-nav-icon').attr('aria-expanded', 'false');
  }

  function syncCategoryPanelCurrent() {
    var active = $('.yatoon-cat-tab.active, .yatoon-mobile-cat-pill.active').first().attr('data-target') || '';
    $('.yatoon-cat-panel-item').removeClass('is-current');
    if (active) {
      $('.yatoon-cat-panel-item[data-target="' + active + '"]').addClass('is-current');
    }
  }

  function scrollToSection(id) {
    var $section = $('#' + id);
    if (!$section.length) return;
    var navHeight = $('#yatoon-cat-nav').outerHeight() || 0;
    var cushion = window.matchMedia && window.matchMedia('(max-width: 640px)').matches ? 38 : 14;
    $('html, body').animate({ scrollTop: Math.max(0, $section.offset().top - navHeight - cushion) }, 250);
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
    var offset = ($(window).scrollTop() || 0) + ($('#yatoon-cat-nav').outerHeight() || 0) + 18;
    $('#yatoon-menu-body .yatoon-section').each(function () {
      if ($(this).offset().top <= offset) {
        active = this.id;
      }
    });
    if (!active) return;
    $('.yatoon-cat-tab, .yatoon-mobile-cat-pill').removeClass('active');
    $('.yatoon-cat-tab[data-target="' + active + '"], .yatoon-mobile-cat-pill[data-target="' + active + '"]').addClass('active');
    var $mobile = $('.yatoon-mobile-cat-pill[data-target="' + active + '"]');
    centerMobileCategoryPill($mobile);
    $('#yatoon-cat-current').text($mobile.text() || $('.yatoon-cat-tab[data-target="' + active + '"]').text() || 'Full Menu');
  }

  function centerMobileCategoryPill($pill) {
    var strip = document.getElementById('yatoon-mobile-cat-strip');
    if (!$pill.length || !strip) return;
    var pill = $pill[0];
    var target = pill.offsetLeft - (strip.clientWidth - pill.offsetWidth) / 2;
    var max = Math.max(0, strip.scrollWidth - strip.clientWidth);
    strip.scrollTo({
      left: Math.max(0, Math.min(max, target)),
      behavior: 'smooth'
    });
  }

  function initOrdering() {
    if (!parseInt(window.yatoonMenu.ordering_enabled, 10)) {
      return;
    }
    if (parseInt(window.yatoonMenu.ordering_paused, 10)) {
      $('.yatoon-item-add-circle, .yatoon-feat-add, #yatoon-cart-icon-wrap').prop('disabled', true).hide();
      $('#yatoon-fab').prop('disabled', true).removeClass('is-visible');
      return;
    }

    buildFulfillmentOptions();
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
      var data = menuDataFromElement($item);
      if (data.stock === 0) return;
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
        if ($firstErr.length) $firstErr[0].scrollIntoView({behavior:'smooth', block:'center'});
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
    $('#yatoon-clear-cart').on('click', function () {
      if (!state.cart.length) return;
      showConfirm({
        title: 'Clear order?',
        message: 'This will remove all items from your cart.',
        confirmText: 'Clear all',
        cancelText: 'Keep order',
        onConfirm: function () {
          state.cart = [];
          state.appliedCoupon = '';
          saveCart();
          resetStripePaymentElement();
          updateCartUI();
          refreshPreviewTotals();
          showToast('Order cleared.');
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
      state.cart = [];
      state.appliedCoupon = '';
      saveCart();
      $('#yatoon-success-overlay').hide();
      updateCartUI();
      if (!state.auth.loggedIn) {
        $('#yatoon-cust-name, #yatoon-cust-phone, #yatoon-cust-email, #yatoon-cust-notes, #yatoon-delivery-address, #yatoon-table-label').val('');
      }
    });

    $(document).on('click', '.yatoon-cart-qty-btn', function () {
      var idx = parseInt($(this).attr('data-index'), 10);
      var delta = parseInt($(this).attr('data-delta') || '0', 10);
      if (isNaN(idx) || !state.cart[idx]) return;
      state.cart[idx].qty += delta;
      state.cart[idx].lineTotal = state.cart[idx].unitPrice * state.cart[idx].qty;
      if (state.cart[idx].qty <= 0) state.cart.splice(idx, 1);
      saveCart();
      resetStripePaymentElement();
      updateCartUI();
      refreshPreviewTotals();
    });

    $('input[name="yt_pickup_mode"]').on('change', function () {
      $('#yatoon-time-row').toggle($(this).val() === 'later');
      resetStripePaymentElement();
      updateCheckoutSteps();
      refreshPreviewTotals();
    });
    $(document).on('change', 'input[name="yatoon_fulfillment"]', function () {
      resetStripePaymentElement();
      updateFulfillmentFields();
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
        $('#yatoon-coupon-status').text('Coupon removed. Tap Apply to check a new code.').css('color', '#64748b').removeClass('applied');
        saveCart();
        resetStripePaymentElement();
        refreshPreviewTotals();
      }
    });
    $('#yatoon-coupon-apply').on('click', function () {
      state.appliedCoupon = ($('#yatoon-coupon-code').val() || '').trim().toUpperCase();
      if (!state.appliedCoupon) {
        $('#yatoon-coupon-status').text('Enter a coupon code first.').css('color', '#64748b').removeClass('applied');
        saveCart();
        resetStripePaymentElement();
        refreshPreviewTotals();
        return;
      }
      saveCart();
      resetStripePaymentElement();
      refreshPreviewTotals(true);
    });
    $('#yatoon-place-btn').on('click', placeOrder);
    $('input[name="yatoon_payment"]').on('change', function () {
      var method = $(this).val();
      if (method === 'paypal') {
        $('#yatoon-place-btn').hide();
        $('#yatoon-paypal-btn-wrap').show();
        $('#yatoon-stripe-payment-wrap').hide();
        $('#yatoon-square-payment-wrap').hide();
        $('#yatoon-tip-section').show();
        initPayPalButton();
      } else if (method === 'card') {
        $('#yatoon-place-btn').show().text('Pay & Place Order');
        $('#yatoon-paypal-btn-wrap').hide();
        $('#yatoon-stripe-payment-wrap').show();
        $('#yatoon-square-payment-wrap').hide();
        $('#yatoon-tip-section').show();
        initStripePaymentElement();
      } else if (method === 'square') {
        $('#yatoon-place-btn').show().text('Pay securely');
        $('#yatoon-paypal-btn-wrap, #yatoon-stripe-payment-wrap').hide();
        $('#yatoon-square-payment-wrap').show();
        $('#yatoon-tip-section').show();
        initSquarePayment();
      } else {
        $('#yatoon-place-btn').show().text((window.yatoonMenu.texts && window.yatoonMenu.texts.place) || 'Place Order');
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
      updateCheckoutSteps();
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

  function configureScheduleInput() {
    var input = document.getElementById('yatoon-time-val');
    if (!input) return;
    var now = new Date();
    var prep = estimatedPrepMinutes();
    var min = new Date(now.getTime() + prep * 60000);
    var maxDays = Math.max(0, parseInt(window.yatoonMenu.schedule_max_days || 7, 10));
    input.min = toDateTimeLocal(min);
    if (maxDays > 0) {
      input.max = toDateTimeLocal(new Date(now.getTime() + maxDays * 86400000));
    }
    input.step = String(Math.max(5, parseInt(window.yatoonMenu.schedule_interval || 15, 10)) * 60);
  }

  function estimatedPrepMinutes() {
    var base = Math.max(5, parseInt(window.yatoonMenu.prep_time_minutes || 20, 10));
    var different = Math.max(0, parseInt(window.yatoonMenu.prep_extra_unique_minutes || 20, 10));
    var same = Math.max(0, parseInt(window.yatoonMenu.prep_extra_same_minutes || 10, 10));
    var unique = 0;
    var total = 0;

    state.cart.forEach(function (item) {
      var qty = Math.max(0, parseInt(item.qty || 0, 10));
      if (qty > 0) {
        unique += 1;
        total += qty;
      }
    });

    if (total <= 1) return base;
    return base + Math.max(0, unique - 1) * different + Math.max(0, total - unique) * same;
  }

  function updatePrepEstimateUI() {
    var minutes = estimatedPrepMinutes();
    $('#yatoon-asap-estimate').text('ASAP ~' + minutes + ' min');
    if ($('input[name="yt_pickup_mode"]:checked').val() === 'later') {
      configureScheduleInput();
    }
  }

  function toDateTimeLocal(date) {
    function pad(num) { return String(num).padStart(2, '0'); }
    return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
  }

  function updateCheckoutSteps() {
    var step = 0;
    if ($('#yatoon-cust-name').val() || $('#yatoon-cust-phone').val() || $('#yatoon-cust-email').val()) {
      step = 1;
    }
    if ($('#yatoon-order-totals').text().indexOf('Total') !== -1) {
      step = Math.max(step, 2);
    }
    $('.yatoon-checkout-steps span').removeClass('is-active is-done').each(function (index) {
      if (index < step) $(this).addClass('is-done');
      if (index === step) $(this).addClass('is-active');
    });
  }

  function initAIFoodAssistant() {
    var $aiNeed = $('#yatoon-ai-food-need');
    function unlockAiNeed() {
      $aiNeed.prop('readonly', false).removeAttr('readonly');
    }
    $aiNeed.val('');
    setTimeout(function () { if (!$aiNeed.is(':focus')) $aiNeed.val(''); }, 250);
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
        $status.text(ai.status || 'AI is not available yet.');
        return;
      }
      if (need.length < 3) {
        $status.text('Tell us what you feel like eating first.');
        $need.trigger('focus');
        return;
      }

      $btn.prop('disabled', true).text('Finding dishes...');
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
            recHtml += '<div class="yatoon-ai-food-picks"><strong>Recommended dishes</strong><div class="yatoon-ai-food-pick-list">';
            recs.forEach(function (rec) {
              var name = escHtml(rec.name || 'Dish');
              var meta = [rec.category ? escHtml(rec.category) : '', rec.price ? money(rec.price) : ''].filter(Boolean).join(' - ');
              recHtml += '<button type="button" class="yatoon-ai-pick-item" data-item-id="' + parseInt(rec.id, 10) + '"><span>' + name + '</span>';
              if (meta) recHtml += '<small>' + meta + '</small>';
              recHtml += '</button>';
            });
            recHtml += '</div></div>';
          }
          $result.html(recHtml + resp.data.answer).show();
        } else {
          $status.text(resp && resp.data && resp.data.message ? resp.data.message : 'AI could not help right now.');
        }
      }).fail(function () {
        $status.text('AI could not help right now.');
      }).always(function () {
        $btn.prop('disabled', false).text('Ask AI for Dish Recommendations');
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
        $('#yatoon-ai-food-status').text('This recommended item is not visible on the menu right now.');
        return;
      }
      $('html, body').animate({ scrollTop: Math.max(0, $item.offset().top - 90) }, 280, function () {
        $item.trigger('click');
        $item.addClass('yatoon-ai-food-picked');
        setTimeout(function () { $item.removeClass('yatoon-ai-food-picked'); }, 900);
      });
    });
  }

  function openModal(item) {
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
    $('#yatoon-modal-name').text(item.name);
    $('#yatoon-modal-desc').text(item.description || '');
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
      html += '<div class="yatoon-form-row yatoon-modifier-group' + (isRequired ? ' yatoon-required' : '') + '" data-modifier-group-index="' + index + '">';
      html += '<label>' + escHtml(displayLabel(group.name)) + (isRequired ? ' *' : '') + '</label>';
      html += '<div class="yatoon-time-row" style="flex-wrap:wrap">';
      (group.options || []).forEach(function (option) {
        var type = max > 1 ? 'checkbox' : 'radio';
        html += '<label class="yatoon-time-opt" style="min-width:120px">';
        var isPref = (group.type === 'pref') ? ' data-pref="1"' : '';
        html += '<input type="' + type + '" name="yatoon_modifier_' + index + '"' + isPref + ' data-group-index="' + index + '" data-group-name="' + escHtml(displayLabel(group.name)) + '" data-option-name="' + escHtml(option.name) + '" data-option-price="' + escHtml(option.price || 0) + '">';
        html += '<span>' + escHtml(option.name) + ((option.price || 0) > 0 ? ' +' + money(option.price) : '') + '</span>';
        html += '</label>';
      });
      html += '</div></div>';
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
        existing = { group: groupName, options: [] };
        selected.push(existing);
      }
      existing.options.push({ name: optionName, price: optionPrice });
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
        $group.addClass('yatoon-required-error');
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
    var unit = modalUnitPrice();
    var total = unit * state.modalItem.qty;
    $('#yatoon-modal-price').text(money(unit));
    $('#yatoon-modal-add-btn')
      .prop('disabled', false)
      .text((window.yatoonMenu.texts && window.yatoonMenu.texts.add || 'Add {qty} to order - ${total}')
        .replace('{qty}', state.modalItem.qty)
        .replace('{total}', total.toFixed(2)));
  }

  function addModalItemToCart() {
    if (!state.modalItem || !validateModalSelection()) return;
    if (accountRequiredForCheckout() && !state.auth.loggedIn) {
      closeModal();
      openAuthModal();
      showAuthMessage('Please sign in or create an account before adding items to your order.', true);
      showToast('Please sign in to start your order.');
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
      modifiers: modifiers
    };
    item.key = cartItemKey(item);
    var existing = state.cart.find(function (cartItem) { return cartItem.key === item.key; });
    if (existing) {
      existing.qty += item.qty;
      existing.lineTotal = existing.unitPrice * existing.qty;
    } else {
      state.cart.push(item);
    }
    resetStripePaymentElement();
    closeModal();
    saveCart();
    updateCartUI();
    refreshPreviewTotals();
    showToast(item.qty + ' x ' + item.name + ' added.');
  }

  function updateCartUI() {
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
    $('#yatoon-fab-items').text(count + ' ' + (count === 1 ? 'item' : 'items'));
    $('#yatoon-cart-icon-items').text(count + ' ' + (count === 1 ? 'item' : 'items'));
    $('#yatoon-fab-subtitle').text(state.cart.length ? 'Review order' : 'Cart empty');
    $('#yatoon-cart-icon-total').text(money(total));
    $('#yatoon-fab-total, #yatoon-drawer-total').text(money(total));
    $('#yatoon-checkout-btn').prop('disabled', count === 0);
    $('#yatoon-fab-checkout').prop('disabled', count === 0);
    $('#yatoon-clear-cart').toggle(count > 0);
    $('.yatoon-drawer-foot').toggle(count > 0);

    var html = '';
    if (!state.cart.length) {
      html = '<div class="yatoon-empty-state"><div class="yatoon-empty-icon">+</div><strong>Your order is empty</strong><p>Add dishes from the menu to start checkout.</p></div>';
    } else {
      state.cart.forEach(function (item, idx) {
        var modifiers = (item.modifiers || []).map(function (group) {
          return escHtml(group.group + ': ' + group.options.map(function (option) { return option.name; }).join(', '));
        }).join('<br>');
        html += '<div class="yatoon-cart-row">';
        html += '<div><div class="yatoon-cart-name">' + escHtml(item.name) + '</div>';
        html += '<div class="yatoon-cart-price-sm">' + money(item.unitPrice) + ' each</div>';
        if (modifiers) html += '<div class="yatoon-cart-price-sm">' + modifiers + '</div>';
        html += '</div>';
        html += '<div class="yatoon-cart-qty-wrap"><button class="yatoon-cart-qty-btn" data-index="' + idx + '" data-delta="-1" type="button" aria-label="Decrease quantity">-</button><span>' + item.qty + '</span><button class="yatoon-cart-qty-btn" data-index="' + idx + '" data-delta="1" type="button" aria-label="Increase quantity">+</button></div>';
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
    $('#yatoon-confirm-title').text(options.title || 'Are you sure?');
    $('#yatoon-confirm-message').text(options.message || '');
    $('#yatoon-confirm-ok').text(options.confirmText || 'Confirm');
    $('#yatoon-confirm-cancel').text(options.cancelText || 'Cancel');
    $overlay.addClass('open').attr('aria-hidden', 'false');

    function close() {
      $overlay.removeClass('open').attr('aria-hidden', 'true');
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

  function openCheckout() {
    if (!state.cart.length) return;
    closeDrawer();
    renderOrderReview();
    refreshPreviewTotals();
    clearCheckoutAlert();
    $('#yatoon-checkout-overlay').addClass('open').attr('aria-hidden', 'false');
    lockBody('checkout');
    updateCheckoutAuthPrompt();
    focusFirst($('#yatoon-checkout-overlay'));
    updateCheckoutSteps();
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
    $('#yatoon-place-btn').prop('disabled', shouldShow && accountRequiredForCheckout());
  }

  function renderOrderReview() {
    var html = '';
    state.cart.forEach(function (item) {
      html += '<div class="yatoon-review-row"><span>' + escHtml(item.name) + ' x' + item.qty + '</span><span>' + money(item.unitPrice * item.qty) + '</span></div>';
    });
    $('#yatoon-order-review').html(html);
  }

  function buildFulfillmentOptions() {
    var html = '';
    var keys = Object.keys(window.yatoonMenu.fulfillment || {});
    if (window.yatoonMenu.table_label && keys.indexOf('dinein') === -1) {
      keys.unshift('dinein');
      window.yatoonMenu.fulfillment = $.extend({ dinein: 'Dine-in' }, window.yatoonMenu.fulfillment || {});
    }
    keys.forEach(function (key, index) {
      html += '<label class="yatoon-time-opt"><input type="radio" name="yatoon_fulfillment" value="' + escHtml(key) + '"' + (index === 0 ? ' checked' : '') + '><span>' + escHtml(window.yatoonMenu.fulfillment[key]) + '</span></label>';
    });
    $('#yatoon-fulfillment-row').html(html);
    $('#yatoon-fulfillment-section').toggle(keys.length > 1);
    if (window.yatoonMenu.table_label) {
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
  }

  function updatePaymentFields() {
    var $methods = $('input[name="yatoon_payment"]');
    $('#yatoon-payment-section').toggle($methods.length > 1);
  }

  function buildOrderPayload() {
    return {
      nonce: window.yatoonMenu.nonce,
      items: JSON.stringify(state.cart.map(function (item) {
        return {
          id: item.id,
          qty: item.qty,
          modifiers: (item.modifiers || []).map(function (group) {
            return {
              group: group.group,
              options: group.options.map(function (option) { return option.name; })
            };
          })
        };
      })),
      customer_name: fieldVal('#yatoon-cust-name'),
      customer_phone: fieldVal('#yatoon-cust-phone'),
      customer_email: fieldVal('#yatoon-cust-email'),
      notes: fieldVal('#yatoon-cust-notes'),
      fulfillment_type: currentFulfillment(),
      pickup_time: $('input[name="yt_pickup_mode"]:checked').val() === 'later' ? $('#yatoon-time-val').val() : 'ASAP',
      delivery_address: fieldVal('#yatoon-delivery-address'),
      table_label: fieldVal('#yatoon-table-label'),
      location_key: window.yatoonMenu.location_key || '',
      payment_method: $('input[name="yatoon_payment"]:checked').val() || 'cash',
      tip_amount: selectedTipAmount(),
      coupon_code: state.appliedCoupon,
      otp_token: state.otpToken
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
      $field[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }

  function validateCheckoutPayload(payload) {
    if (!state.cart.length) {
      $('#yatoon-coupon-status').text('Your cart is empty.').css('color', '#e53e3e');
      return false;
    }
    if (accountRequiredForCheckout() && !state.auth.loggedIn) {
      updateCheckoutAuthPrompt();
      showCheckoutAlert('Please sign in or create an account before placing this order.');
      openAuthModal();
      showAuthMessage('Please sign in or create an account before placing this order.', true);
      return false;
    }
    if (!payload.customer_name) {
      showFieldError('#yatoon-cust-name', 'Please enter your name.');
      return false;
    }
    if (!isValidEmail(payload.customer_email)) {
      showFieldError('#yatoon-cust-email', 'Please enter a valid email address.');
      return false;
    }
    if (!payload.customer_phone) {
      showFieldError('#yatoon-cust-phone', 'Please enter your phone number.');
      return false;
    }
    if (parseInt(window.yatoonMenu.otp_enabled, 10) === 1 && !payload.customer_phone) {
      $('#yatoon-cust-phone').focus();
      $('#yatoon-otp-status').text('Please enter your phone number for SMS pickup updates.').css('color', '#e53e3e');
      return false;
    }
    return true;
  }

  function refreshPreviewTotals(showStatus) {
    if (!state.cart.length) {
      $('#yatoon-order-totals').empty();
      return;
    }
    if (!window.yatoonMenu || !window.yatoonMenu.ajaxurl) {
      if (showStatus) $('#yatoon-coupon-status').text('Checkout is not ready. Please refresh the page.').css('color', '#e53e3e').removeClass('applied');
      return;
    }
    var $couponBtn = $('#yatoon-coupon-apply');
    if (showStatus) $couponBtn.prop('disabled', true).text('Checking...');
    $.post(window.yatoonMenu.ajaxurl, $.extend({ action: 'yatoon_preview_order' }, buildOrderPayload()))
      .done(function (res) {
      if (!res.success) {
        state.appliedCoupon = '';
        saveCart();
        if (showStatus) $('#yatoon-coupon-status').text(res.data || 'Coupon could not be applied.').css('color', '#e53e3e').removeClass('applied');
        return;
      }
      state.totals = res.data.totals;
      if ($('input[name="yatoon_payment"]:checked').val() === 'square') {
        resetSquarePayment();
        initSquarePayment().catch(function () {});
      }
      saveCart();
      var deliveryInfo = '';
      if (res.data.delivery && res.data.delivery.zone) {
        deliveryInfo = '<div class="yatoon-review-row"><span>Delivery Zone</span><span>' + escHtml(res.data.delivery.zone + (res.data.delivery.eta ? ' (' + res.data.delivery.eta + ')' : '')) + '</span></div>';
      }
      var tipInfo = parseFloat(res.data.totals.tip || 0) > 0
        ? '<div class="yatoon-review-row"><span>Tip</span><span>' + money(res.data.totals.tip) + '</span></div>'
        : '';
      $('#yatoon-order-totals').html(
        '<div class="yatoon-review-row"><span>Subtotal</span><span>' + money(res.data.totals.subtotal) + '</span></div>' +
        '<div class="yatoon-review-row"><span>Discount</span><span>-' + money(res.data.totals.discount) + '</span></div>' +
        '<div class="yatoon-review-row"><span>Tax</span><span>' + money(res.data.totals.tax) + '</span></div>' +
        tipInfo +
        '<div class="yatoon-review-row"><span>Fees</span><span>' + money(res.data.totals.service) + '</span></div>' +
        deliveryInfo +
        '<div class="yatoon-review-total"><span>Total</span><span>' + money(res.data.totals.total) + '</span></div>'
      );
      if (showStatus) {
        if (res.data.coupon_code) {
          $('#yatoon-coupon-status').text(res.data.coupon_code + ' applied').css('color', '').addClass('applied');
        } else {
          $('#yatoon-coupon-status').text('No discount matched that code.').css('color', '#64748b').removeClass('applied');
        }
      }
      if (!showStatus && state.appliedCoupon && res.data.coupon_code) {
        $('#yatoon-coupon-status').text(res.data.coupon_code + ' applied').css('color', '').addClass('applied');
      }
      updateCheckoutSteps();
      })
      .fail(function (xhr) {
        if (showStatus) $('#yatoon-coupon-status').text(ajaxFailureMessage(xhr, 'Could not check this coupon.')).css('color', '#e53e3e').removeClass('applied');
      })
      .always(function () {
        if (showStatus) $couponBtn.prop('disabled', false).text('Apply');
      });
  }

  function ajaxFailureMessage(xhr, fallback) {
    if (xhr && xhr.responseJSON && xhr.responseJSON.data) {
      return xhr.responseJSON.data;
    }
    if (xhr && xhr.responseText) {
      var text = String(xhr.responseText).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
      if (text === '-1') return 'Checkout session expired. Please refresh the page and try again.';
      if (text === '0') return 'The checkout request did not reach the order handler. Please refresh and try again.';
      if (text && text !== '0' && text !== '-1') return text.substring(0, 180);
    }
    if (xhr && xhr.status) {
      if (xhr.status === 403) return 'Checkout session expired or was blocked. Please refresh the page and try again.';
      if (xhr.status >= 500) return 'The server hit an error while placing the order. Please check the site error log or try again.';
      return (fallback || 'Something went wrong. Please try again.') + ' (HTTP ' + xhr.status + ')';
    }
    return fallback || 'Something went wrong. Please try again.';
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
    data = data || {};
    var total = data.total != null ? data.total : (state.totals && state.totals.total);
    var pickup = data.pickup_time || 'ASAP';
    var number = data.order_number || '--';
    $('#yatoon-success-msg').text('Order #' + number + ' confirmed.');
    $('#yatoon-success-order').text('#' + number);
    $('#yatoon-success-pickup').text(pickup);
    $('#yatoon-success-total').text(money(total));
    $('#yatoon-success-detail').text(detail || 'Restaurant notified. Please keep this order number for pickup.');
    if (data.status_url) {
      $('#yatoon-status-link').attr('href', data.status_url).css('display', 'inline-flex');
    } else {
      $('#yatoon-status-link').hide();
    }
    $('#yatoon-checkout-overlay').removeClass('open').attr('aria-hidden', 'true');
    unlockBody('checkout');
    $('#yatoon-success-overlay').show();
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

  function initStripePaymentElement() {
    if ($('input[name="yatoon_payment"]:checked').val() !== 'card') {
      return $.Deferred().reject().promise();
    }
    if (!window.Stripe || !window.yatoonMenu.stripe_pub_key) {
      $('#yatoon-stripe-status').text('Stripe is not configured yet.').css('color', '#e53e3e');
      return $.Deferred().reject().promise();
    }
    if (state.stripe.elements && state.stripe.paymentElement) {
      return $.Deferred().resolve().promise();
    }
    if (state.stripe.loading) return state.stripe.loading;

    var deferred = $.Deferred();
    state.stripe.loading = deferred.promise();
    $('#yatoon-stripe-status').text('Loading secure payment...').css('color', '#64748b');
    state.stripe.client = state.stripe.client || window.Stripe(window.yatoonMenu.stripe_pub_key);

    $.post(window.yatoonMenu.ajaxurl, $.extend({ action: 'yatoon_stripe_intent' }, buildOrderPayload()))
      .done(function (res) {
        if (!res || !res.success) {
          $('#yatoon-stripe-status').text((res && res.data) || 'Could not load secure payment.').css('color', '#e53e3e');
          deferred.reject();
          return;
        }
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
              fontFamily: 'Nunito, system-ui, sans-serif'
            }
          }
        });
        state.stripe.paymentElement = state.stripe.elements.create('payment', {
          layout: 'accordion',
          wallets: {
            applePay: 'auto',
            googlePay: 'auto'
          },
          defaultValues: {
            billingDetails: {
              name: fieldVal('#yatoon-cust-name'),
              email: fieldVal('#yatoon-cust-email'),
              phone: fieldVal('#yatoon-cust-phone')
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
            $('#yatoon-stripe-status').text('Processing secure wallet payment...').css('color', '#64748b');
            storePendingStripePayment(walletMethod).done(function (res) {
              if (!res || !res.success) {
                var prepMessage = (res && res.data) || 'Could not prepare your order for payment.';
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
                  var paymentMessage = result.error.message || 'Payment was not completed.';
                  $('#yatoon-stripe-status').text(paymentMessage).css('color', '#e53e3e');
                  showCheckoutAlert(paymentMessage);
                  return;
                }
                var intent = result.paymentIntent || {};
                if (intent.status === 'succeeded') {
                  finishPaidOrder(intent.id, walletMethod, $('#yatoon-place-btn'), 'Pay & Place Order');
                } else {
                  $('#yatoon-stripe-status').text('Payment status: ' + (intent.status || 'processing') + '. Please wait a moment.').css('color', '#64748b');
                }
              });
            }).fail(function (xhr) {
              var message = ajaxFailureMessage(xhr, 'Could not prepare your order for payment.');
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
        $('#yatoon-stripe-status').text(ajaxFailureMessage(xhr, 'Could not load secure payment.')).css('color', '#e53e3e');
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
          var confirmMessage = (res && res.data) || 'Payment completed, but order confirmation failed. Please contact the restaurant.';
          $('#yatoon-stripe-status').text(confirmMessage).css('color', '#e53e3e');
          showCheckoutAlert(confirmMessage);
          return;
        }
        showOrderSuccess(res.data, 'Payment received. Estimated pickup: ' + (res.data.pickup_time || 'ASAP'));
        state.cart = [];
        state.appliedCoupon = '';
        resetStripePaymentElement();
        updateCartUI();
        if (state.auth.loggedIn) fetchAccountData();
      })
      .fail(function (xhr) {
        var message = ajaxFailureMessage(xhr, 'Payment completed, but order confirmation failed. Please contact the restaurant.');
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
      $('#yatoon-coupon-status').text('Please choose a requested time.').css('color', '#e53e3e');
      showCheckoutAlert('Please choose a requested time before placing the order.');
      return;
    }
    if (parseInt(window.yatoonMenu.otp_enabled, 10) === 1 && !state.phoneVerified) {
      $('#yatoon-otp-status').text('Please verify your phone number first.').css('color', '#e53e3e');
      showCheckoutAlert('Please verify your phone number first.');
      return;
    }

    var placeText = 'Pay & Place Order';
    var $btn = $('#yatoon-place-btn').prop('disabled', true).text('Processing payment...');
    initStripePaymentElement().done(function () {
      storePendingStripePayment('card')
        .done(function (res) {
          if (!res || !res.success) {
            var prepMessage = (res && res.data) || 'Could not prepare your order for payment.';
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
              var paymentMessage = result.error.message || 'Payment was not completed.';
              $('#yatoon-stripe-status').text(paymentMessage).css('color', '#e53e3e');
              showCheckoutAlert(paymentMessage);
              $btn.prop('disabled', false).text(placeText);
              return;
            }
            var intent = result.paymentIntent || {};
            if (intent.status === 'succeeded') {
              finishPaidOrder(intent.id, 'card', $btn, placeText);
            } else {
              $('#yatoon-stripe-status').text('Payment status: ' + (intent.status || 'processing') + '. Please wait a moment.').css('color', '#64748b');
              $btn.prop('disabled', false).text(placeText);
            }
          });
        })
        .fail(function (xhr) {
          var message = ajaxFailureMessage(xhr, 'Could not prepare your order for payment.');
          $('#yatoon-stripe-status').text(message).css('color', '#e53e3e');
          showCheckoutAlert(message);
          $btn.prop('disabled', false).text(placeText);
        });
    }).fail(function () {
      $btn.prop('disabled', false).text(placeText);
    });
  }

  function squareRequestKey() {
    if (state.square.idempotencyKey) return state.square.idempotencyKey;
    if (window.crypto && window.crypto.getRandomValues) {
      var bytes = new Uint8Array(16);
      window.crypto.getRandomValues(bytes);
      state.square.idempotencyKey = Array.prototype.map.call(bytes, function (byte) {
        return byte.toString(16).padStart(2, '0');
      }).join('');
    } else {
      state.square.idempotencyKey = String(Date.now()) + '-' + Math.random().toString(36).slice(2);
    }
    return state.square.idempotencyKey;
  }

  function resetSquarePayment() {
    ['card', 'applePay'].forEach(function (name) {
      var method = state.square[name];
      if (method && typeof method.destroy === 'function') {
        try { method.destroy(); } catch (error) {}
      }
      state.square[name] = null;
    });
    state.square.payments = null;
    state.square.loading = null;
    state.square.idempotencyKey = '';
    $('#yatoon-square-card').empty();
    $('#yatoon-square-apple-pay, #yatoon-square-divider').hide();
  }

  async function initSquarePayment() {
    var config = window.yatoonMenu.square || {};
    if (!config.enabled || !window.Square || !config.applicationId || !config.locationId) {
      throw new Error('Square is not configured yet.');
    }
    if (state.square.card) return state.square;
    if (state.square.loading) return state.square.loading;

    $('#yatoon-square-status').text('Loading secure Square checkout...').css('color', '#64748b');
    state.square.loading = (async function () {
      state.square.payments = window.Square.payments(config.applicationId, config.locationId);
      state.square.card = await state.square.payments.card();
      await state.square.card.attach('#yatoon-square-card');

      var currency = window.yatoonMenu.currency || {};
      var request = state.square.payments.paymentRequest({
        countryCode: config.countryCode || 'US',
        currencyCode: currency.code || 'USD',
        total: {
          amount: String((state.totals && state.totals.total) || '0.00'),
          label: 'Order total'
        }
      });
      try {
        state.square.applePay = await state.square.payments.applePay(request);
        $('#yatoon-square-apple-pay, #yatoon-square-divider').show();
      } catch (error) {
        state.square.applePay = null;
      }
      $('#yatoon-square-status').text('').css('color', '');
      return state.square;
    })();

    try {
      return await state.square.loading;
    } catch (error) {
      resetSquarePayment();
      $('#yatoon-square-status').text(error.message || 'Square checkout could not load.').css('color', '#e53e3e');
      throw error;
    } finally {
      state.square.loading = null;
    }
  }

  async function squareVerificationToken(sourceToken) {
    if (!state.square.payments || typeof state.square.payments.verifyBuyer !== 'function') return '';
    var payload = buildOrderPayload();
    var currency = window.yatoonMenu.currency || {};
    var details = {
      amount: String((state.totals && state.totals.total) || '0.00'),
      billingContact: {
        givenName: payload.customer_name,
        email: payload.customer_email,
        phone: payload.customer_phone
      },
      currencyCode: currency.code || 'USD',
      intent: 'CHARGE'
    };
    var verification = await state.square.payments.verifyBuyer(sourceToken, details);
    return verification && verification.token ? verification.token : '';
  }

  async function placeSquareOrder(methodName) {
    var payload = buildOrderPayload();
    if (!validateCheckoutPayload(payload)) return;
    if ($('input[name="yt_pickup_mode"]:checked').val() === 'later' && !$('#yatoon-time-val').val()) {
      showCheckoutAlert('Please choose a requested time before placing the order.');
      return;
    }
    if (parseInt(window.yatoonMenu.otp_enabled, 10) === 1 && !state.phoneVerified) {
      showCheckoutAlert('Please verify your phone number first.');
      return;
    }

    var $button = methodName === 'applePay' ? $('#yatoon-square-apple-pay') : $('#yatoon-place-btn');
    var originalText = methodName === 'applePay' ? '' : 'Pay securely';
    $button.prop('disabled', true);
    if (methodName !== 'applePay') $button.text('Processing payment...');
    $('#yatoon-square-status').text('Securing your payment...').css('color', '#64748b');

    try {
      await initSquarePayment();
      var paymentMethod = state.square[methodName];
      if (!paymentMethod) throw new Error(methodName === 'applePay' ? 'Apple Pay is not available on this device.' : 'Card form is not ready.');
      var tokenResult = await paymentMethod.tokenize();
      if (!tokenResult || tokenResult.status !== 'OK' || !tokenResult.token) {
        var tokenError = tokenResult && tokenResult.errors && tokenResult.errors[0] && tokenResult.errors[0].message;
        throw new Error(tokenError || 'Payment details could not be verified.');
      }
      var verificationToken = methodName === 'card' ? await squareVerificationToken(tokenResult.token) : '';
      var result = await $.post(window.yatoonMenu.ajaxurl, $.extend({
        action: 'yatoon_square_payment',
        source_id: tokenResult.token,
        verification_token: verificationToken,
        idempotency_key: squareRequestKey()
      }, payload));
      if (!result || !result.success) {
        throw new Error((result && result.data) || 'Square could not complete the payment.');
      }

      showOrderSuccess(result.data, 'Square payment received. Estimated pickup: ' + (result.data.pickup_time || 'ASAP'));
      state.cart = [];
      state.appliedCoupon = '';
      state.square.idempotencyKey = '';
      resetSquarePayment();
      updateCartUI();
      if (state.auth.loggedIn) fetchAccountData();
    } catch (error) {
      var message = (error && error.message) || 'Square could not complete the payment.';
      $('#yatoon-square-status').text(message).css('color', '#e53e3e');
      showCheckoutAlert(message);
    } finally {
      $button.prop('disabled', false);
      if (methodName !== 'applePay') $button.text(originalText);
    }
  }

  $(document).on('click', '#yatoon-square-apple-pay', function () {
    placeSquareOrder('applePay');
  });

  function placeOrder() {
    if ($('input[name="yatoon_payment"]:checked').val() === 'card') {
      placeStripeOrder();
      return;
    }
    if ($('input[name="yatoon_payment"]:checked').val() === 'square') {
      placeSquareOrder('card');
      return;
    }
    var payload = buildOrderPayload();
    if (!validateCheckoutPayload(payload)) return;
    if (($('#yatoon-coupon-code').val() || '').trim() && !state.appliedCoupon) {
      $('#yatoon-coupon-status').text('Coupon was not applied. Continuing without a discount.').css('color', '#64748b').removeClass('applied');
      showCheckoutAlert('Coupon was not applied, so this order will continue without a discount.', true);
    }
    if ($('input[name="yt_pickup_mode"]:checked').val() === 'later' && !$('#yatoon-time-val').val()) {
      $('#yatoon-coupon-status').text('Please choose a requested time.').css('color', '#e53e3e');
      showCheckoutAlert('Please choose a requested time before placing the order.');
      return;
    }
    if (parseInt(window.yatoonMenu.otp_enabled, 10) === 1 && !state.phoneVerified) {
      $('#yatoon-otp-status').text('Please verify your phone number first.').css('color', '#e53e3e');
      showCheckoutAlert('Please verify your phone number first.');
      return;
    }
    if (!window.yatoonMenu || !window.yatoonMenu.ajaxurl) {
      $('#yatoon-coupon-status').text('Checkout is not ready. Please refresh the page.').css('color', '#e53e3e');
      showCheckoutAlert('Checkout is not ready. Please refresh the page and try again.');
      return;
    }
    var placeText = (window.yatoonMenu.texts && window.yatoonMenu.texts.place) || 'Place Order';
    var $btn = $('#yatoon-place-btn').prop('disabled', true).text('Placing order...');
    $.post(window.yatoonMenu.ajaxurl, $.extend({ action: 'yatoon_place_order' }, payload))
      .done(function (res) {
      if (!res.success) {
        $('#yatoon-coupon-status').text(res.data || 'Could not place your order.').css('color', '#e53e3e');
        showCheckoutAlert(res.data || 'Could not place your order. Please review the details and try again.');
        return;
      }
      showOrderSuccess(res.data, 'Estimated pickup: ' + (res.data.pickup_time || 'ASAP'));
      state.cart = [];
      state.appliedCoupon = '';
      saveCart();
      updateCartUI();
      if (state.auth.loggedIn) {
        fetchAccountData();
      }
      })
      .fail(function (xhr) {
        var message = ajaxFailureMessage(xhr, 'Could not place your order. Please try again.');
        $('#yatoon-coupon-status').text(message).css('color', '#e53e3e');
        showCheckoutAlert(message);
      })
      .always(function () {
        $btn.prop('disabled', false).text(placeText);
      });
  }

  function sendOtp() {
    var phone = fieldVal('#yatoon-cust-phone');
    if (!phone) {
      $('#yatoon-otp-status').text('Enter your phone number first.').css('color', '#e53e3e');
      return;
    }
    var $btn = $('#yatoon-send-otp-btn').prop('disabled', true).text('Sending...');
    $.post(window.yatoonMenu.ajaxurl, {
      action: 'yatoon_send_otp',
      nonce: window.yatoonMenu.nonce,
      phone: phone
    }, function (res) {
      $btn.prop('disabled', false).text('Resend');
      if (!res.success) {
        $('#yatoon-otp-status').text(res.data || 'Could not send code.').css('color', '#e53e3e');
        return;
      }
      state.otpSent = true;
      $('#yatoon-otp-row').show();
      $('#yatoon-otp-status').text('Code sent.').css('color', '#2d7a00');
    });
  }

  function verifyOtp() {
    var phone = fieldVal('#yatoon-cust-phone');
    var otp = fieldVal('#yatoon-otp-input');
    if (!otp) return;
    $.post(window.yatoonMenu.ajaxurl, {
      action: 'yatoon_verify_otp',
      nonce: window.yatoonMenu.nonce,
      phone: phone,
      otp: otp
    }, function (res) {
      if (!res.success) {
        $('#yatoon-otp-status').text(res.data || 'Verification failed.').css('color', '#e53e3e');
        return;
      }
      state.otpToken = res.data.token;
      state.phoneVerified = true;
      state.otpSent = false;
      updatePhoneVerificationUI();
    });
  }

  function updatePhoneVerificationUI() {
    $('#yatoon-phone-verified').toggle(state.phoneVerified);
    $('#yatoon-otp-row').toggle(!state.phoneVerified && state.otpSent);
    if (state.phoneVerified) {
      $('#yatoon-send-otp-btn').hide();
      $('#yatoon-otp-row').hide();
      $('#yatoon-otp-status').text('Phone verified.').css('color', '#2d7a00');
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
        $('#yatoon-auth-overlay').removeClass('open');
        $('body').removeClass('yatoon-auth-input-focused yatoon-keyboard-open');
        unlockBody('auth');
      }
    });

    $(document).on('click', '.yatoon-auth-tab', function () {
      var tab = $(this).attr('data-tab');
      $('.yatoon-auth-tab').removeClass('active');
      $(this).addClass('active');
      $('.yatoon-auth-panel').removeClass('active').filter('[data-panel="' + tab + '"]').addClass('active');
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
      if (!isValidEmail(email) || !password) {
        showAuthMessage('Please enter your email and password.', true);
        return;
      }
      submitAuth($(this), 'Signing in...', {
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
      var phone = $('#yatoon-register-phone').val().trim();
      var password = $('#yatoon-register-password').val();
      if (!name || !isValidEmail(email) || password.length < 6) {
        showAuthMessage('Enter your name, a valid email, and a password with at least 6 characters.', true);
        return;
      }
      submitAuth($(this), 'Creating account...', {
        action: 'yatoon_auth_register',
        nonce: window.yatoonMenu.nonce,
        name: name,
        email: email,
        phone: phone,
        password: password
      });
    });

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
        updateAuthState({ loggedIn: false, favorites: [], orders: [] });
      });
    });

    $(document).on('click', '.yatoon-order-again-btn', function () {
      var orderIndex = parseInt($(this).attr('data-order-index'), 10);
      var order = state.auth.orders[orderIndex];
      if (!order) return;
      state.cart = order.items.map(function (item) {
        var modifiers = (item.modifiers || []).map(function (group) {
          return {
            group: group.group,
            options: (group.options || []).map(function (option) {
              return { name: option.name, price: parseFloat(option.price || 0) };
            })
          };
        });
        var cartItem = {
          id: item.id,
          name: item.name,
          qty: parseInt(item.qty, 10),
          basePrice: parseFloat(item.base_price || item.unit_price || 0) - parseFloat(item.modifier_total || 0),
          unitPrice: parseFloat(item.unit_price || 0),
          lineTotal: parseFloat(item.line_total || 0),
          modifiers: modifiers
        };
        cartItem.key = cartItemKey(cartItem);
        return cartItem;
      });
      updateCartUI();
      refreshPreviewTotals();
      $('#yatoon-auth-overlay').removeClass('open');
      openDrawer();
    });

    renderAuthPanels();
    markFavoriteButtons();
    initGoogleSignIn();
    initFacebookSignIn();
    initAppleSignIn();
  }

  function openAuthModal() {
    if (!$('#yatoon-auth-overlay').length) return;
    $('#yatoon-auth-overlay').addClass('open');
    lockBody('auth');
    renderAuthPanels();
    focusFirst($('#yatoon-auth-overlay'));
  }

  function initGoogleSignIn() {
    var clientId = (window.yatoonMenu && window.yatoonMenu.google_client_id) || '';
    if (!clientId || !$('.yatoon-google-login').length) return;

    function onCredential(response) {
      if (!response || !response.credential) {
        showAuthMessage('Google sign-in did not return a credential.', true);
        return;
      }
      submitAuth($('.yatoon-google-login').first(), 'Signing in with Google...', {
        action: 'yatoon_auth_google',
        nonce: window.yatoonMenu.nonce,
        credential: response.credential
      });
    }

    function renderGoogleButtons() {
      if (!window.google || !window.google.accounts || !window.google.accounts.id) {
        showAuthMessage('Google sign-in is still loading. Please try again in a moment.', true);
        return;
      }
      window.google.accounts.id.initialize({
        client_id: clientId,
        callback: onCredential,
        auto_select: false,
        cancel_on_tap_outside: true
      });
      $('.yatoon-google-login').each(function () {
        if ($(this).data('rendered')) return;
        window.google.accounts.id.renderButton(this, {
          type: 'standard',
          theme: 'outline',
          size: 'large',
          text: 'continue_with',
          shape: 'pill',
          width: Math.min(400, Math.max(260, $(this).outerWidth() || 320))
        });
        $(this).data('rendered', true);
      });
    }

    renderGoogleButtons();
    $(window).on('resize', throttle(renderGoogleButtons, 300));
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
          showAuthMessage('Facebook Login is still loading. Please try again in a moment.', true);
          return;
        }
        window.FB.login(function (response) {
          if (!response || !response.authResponse || !response.authResponse.accessToken) {
            showAuthMessage('Facebook sign-in was cancelled or did not return access.', true);
            return;
          }
          submitAuth($btn, 'Signing in with Facebook...', {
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
        showAuthMessage('Apple Sign In is still loading. Please try again in a moment.', true);
        return;
      }
      window.AppleID.auth.signIn().then(function (response) {
        var auth = response && response.authorization ? response.authorization : {};
        if (!auth.id_token) {
          showAuthMessage('Apple did not return an identity token.', true);
          return;
        }
        var user = response && response.user ? response.user : {};
        var name = '';
        if (user.name) {
          name = [user.name.firstName || '', user.name.lastName || ''].join(' ').trim();
        }
        submitAuth($btn, 'Signing in with Apple...', {
          action: 'yatoon_auth_apple',
          nonce: window.yatoonMenu.nonce,
          id_token: auth.id_token,
          name: name
        });
      }).catch(function () {
        showAuthMessage('Apple sign-in was cancelled or could not complete.', true);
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
      showAuthMessage('Account sign-in is not ready. Please refresh the page and try again.', true);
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
        showAuthMessage(ajaxFailureMessage(xhr, 'Could not reach account services. Please try again.'), true);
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
    $msg.text(message).addClass('is-visible').toggleClass('error', !!isError).toggleClass('success', !isError);
  }

  function handleAuthResponse(res) {
    if (!res || !res.success) {
      showAuthMessage((res && res.data) || 'Could not sign you in.', true);
      return;
    }
    showAuthMessage('Signed in.', false);
    updateAuthState(res.data);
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
      $('#yatoon-stat-spend').text('$' + (state.auth.totalSpend || '0'));
      $('#yatoon-stat-points').text(state.auth.loyaltyPoints || 0);
      $('#yatoon-profile-name').val(state.auth.name || '');
      $('#yatoon-profile-phone').val(state.auth.phone || '');
      $('#yatoon-profile-phone-badge').toggle(!!state.auth.phoneVerified);
      if (state.auth.name)  $('#yatoon-cust-name').val(state.auth.name);
      if (state.auth.email) $('#yatoon-cust-email').val(state.auth.email);
      if (state.auth.phone) $('#yatoon-cust-phone').val(state.auth.phone);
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
      html = '<p class="yatoon-auth-sub" style="padding:12px 0">No orders yet.</p>';
    } else {
      state.auth.orders.forEach(function (order, index) {
        var statusLabel = { new:'New', preparing:'Preparing', ready:'Ready', done:'Done' }[order.status] || order.status;
        var items = (order.items || []);
        var firstImg = '';
        items.forEach(function(item){ if (!firstImg && item.image_url) firstImg = item.image_url; });
        var itemNames = items.map(function(i){ return i.name + (i.qty > 1 ? ' x'+i.qty : ''); }).join(', ');
        var dateStr = order.created_at ? order.created_at.replace('T',' ').substring(0,16) : '';
        var fulfillLabel = { pickup:'Pickup', delivery:'Delivery', dine_in:'Dine-in' }[order.fulfillment_type] || order.fulfillment_type || 'Pickup';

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
        if (order.notes) html += '<div class="yatoon-order-hist-note">Note: '+escHtml(order.notes)+'</div>';
        html += '<div class="yatoon-order-hist-meta">';
        html += '<span>'+escHtml(dateStr)+'</span>';
        html += '<span>'+escHtml(fulfillLabel)+'</span>';
        html += '<span style="font-weight:600">$'+escHtml(order.total)+'</span>';
        html += '</div>';
        html += '<button class="yatoon-order-again-btn" data-order-index="'+index+'" type="button">Order again</button>';
        html += '</div></div>';
      });
    }
    $('#yatoon-order-history').html(html);
  }

  function renderFavorites() {
    var html = '';
    if (!state.auth.favorites || !state.auth.favorites.length) {
      html = '<p class="yatoon-auth-sub" style="padding:12px 0">No favorites saved yet. Tap + on any item to save it.</p>';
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
        html += '<div class="yatoon-fav-row-info"><span class="yatoon-fav-row-name">'+escHtml(name)+'</span><span class="yatoon-fav-row-price">$'+escHtml(parseFloat(price).toFixed(2))+'</span></div>';
        html += '<button class="yatoon-fav-add-btn" data-item-id="'+escHtml(id)+'" type="button" title="Add to order">+</button>';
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
      html = '<p class="yatoon-auth-sub" style="font-size:12px;padding:4px 0">No saved addresses yet.</p>';
    } else {
      addrs.forEach(function(a, i){
        html += '<div class="yatoon-addr-row">';
        html += '<span class="yatoon-addr-label">'+escHtml(a.label||a.address)+'</span>';
        html += '<span class="yatoon-addr-value">'+escHtml(a.address)+'</span>';
        html += '<button class="yatoon-addr-del" data-index="'+i+'" type="button" title="Remove">x</button>';
        html += '</div>';
      });
    }
    $('#yatoon-address-list').html(html);
  }

  // Profile save
  $(document).on('click', '#yatoon-profile-save', function(){
    var $btn = $(this).text('Saving...').prop('disabled', true);
    $.post(window.yatoonMenu.ajaxurl, {
      action: 'yatoon_update_profile',
      nonce:  window.yatoonMenu.nonce,
      name:   $('#yatoon-profile-name').val().trim(),
      phone:  $('#yatoon-profile-phone').val().trim()
    }, function(res){
      $btn.text('Save changes').prop('disabled', false);
      if (res.success) {
        updateAuthState(res.data);
        $('#yatoon-profile-msg').text('Saved!').show().delay(2000).fadeOut();
      } else {
        $('#yatoon-profile-msg').text(res.data || 'Error').show();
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

  // Include special instructions in cart item
  var _origModalAddBtn = null;
  $(document).on('click', '#yatoon-modal-add-btn', function(){
    var special = $('#yatoon-modal-special').val().trim();
    if (special && state.modalItem) {
      state.modalItem._special = special;
    }
  });

  initSpecialInstructions();

    // Defensive reset: a page load (or bfcache restore) should never start with
    // scroll locked. This guards against any stuck 'yatoon-layer-open' state
    // left over from a previous page in the same tab.
    layerStack = [];
    $('body').removeClass('yatoon-layer-open').css('overflow', '');

    safeInit('guest input protection', protectGuestInputs);
    safeInit('keyboard', initKeyboardAvoidance);
    safeInit('auth', initAuth);
    safeInit('favorites', initFavorites);
    safeInit('search', initSearch);
    safeInit('categories', initCategoryNav);
    safeInit('ai', initAIFoodAssistant);
    safeInit('layers', initLayerControls);
    safeInit('sheet drag', initSheetDrag);
    safeInit('ordering', initOrdering);
    safeInit('cart ui', updateCartUI);
    safeInit('preview totals', refreshPreviewTotals);

  /* ── PayPal Smart Button ──────────────────────────────────────── */
  var paypalRendered = false;
  function initPayPalButton() {
    if (paypalRendered || !window.paypal || !window.yatoonPaypalEnabled) return;
    var $wrap = $('#yatoon-paypal-btn-wrap');
    if (!$wrap.length) return;
    paypalRendered = true;

    window.paypal.Buttons({
      style: { layout: 'vertical', color: 'gold', shape: 'rect', label: 'pay' },
      createOrder: function (data, actions) {
        var payload = buildOrderPayload();
        if (!validateCheckoutPayload(payload)) {
          return Promise.reject(new Error('Please fill in all required fields.'));
        }
        payload.action = 'yatoon_paypal_create_order';
        payload.nonce  = window.yatoonMenu.nonce;

        return fetch(window.yatoonMenu.ajaxurl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams(payload)
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res.success) throw new Error(res.data || 'Could not create PayPal order.');
          return res.data.paypal_order_id;
        });
      },
      onApprove: function (data) {
        var $btn = $wrap.find('.paypal-buttons');
        $btn.css('opacity', '0.5');
        var formData = { action: 'yatoon_paypal_capture_order', nonce: window.yatoonMenu.nonce, paypal_order_id: data.orderID };

        return $.post(window.yatoonMenu.ajaxurl, formData, function (res) {
          if (!res.success) {
            showCheckoutAlert(res.data || 'PayPal capture failed. Please try again.');
            $btn.css('opacity','1');
            return;
          }
          showOrderSuccess(res.data, 'PayPal payment received. Restaurant notified.');
          state.cart = [];
          updateCartUI();
        });
      },
      onError: function (err) {
        showCheckoutAlert('PayPal error: ' + (err.message || 'Unknown error. Please try again.'));
      }
    }).render('#yatoon-paypal-btn-wrap');
  }

}(jQuery));
