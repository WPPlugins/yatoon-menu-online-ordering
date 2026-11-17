function yatoonEscapeText(value){return jQuery('<div>').text(value==null?'':String(value)).html().replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
/**
 * Yatoon Menu – New Order Notifications
 * assets/js/notify.js
 *
 * Polls /wp-json/yatoon/v1/new-orders every 30 seconds.
 * Fires a Browser Notification + Web Audio beep on new orders.
 * Works on admin Orders page, admin Kitchen page, and [yatoon_kitchen] shortcode pages.
 *
 * Localized via wp_localize_script('yatoon-notify', 'yatoonNotify', { ... })
 * See includes/push-notify.php for the PHP side.
 */
(function ($) {
  'use strict';

  var cfg        = window.yatoonNotify || {};
  var lastSeen = 0, seenIds = {}, activeIds = {}, polling = false;
  try { lastSeen = parseInt(localStorage.getItem('yatoon_notify_last_seen') || '0',10); seenIds = JSON.parse(localStorage.getItem('yatoon_notify_seen_ids') || '{}') || {}; } catch (e) {}
  function saveSeenTime() { try { localStorage.setItem('yatoon_notify_last_seen', lastSeen); } catch (e) {} }
  var audioCtx   = null;
  var timer      = null;
  var $badge     = null;
  var pendingIds = {};

  /* ────────────────────────────────────────────────
     Sound: Web Audio "ding-dong" or custom file
  ─────────────────────────────────────────────────*/
  function beep() {
    if (!cfg.soundEnabled) return;

    if (cfg.soundUrl) {
      var a = new Audio(cfg.soundUrl);
      a.volume = 0.8;
      a.play().catch(function () {});
      return;
    }

    try {
      if (!audioCtx) {
        audioCtx = new (window.AudioContext || window.webkitAudioContext)();
      }
      var ctx = audioCtx;

      function playTone(freq, start, dur) {
        var osc  = ctx.createOscillator();
        var gain = ctx.createGain();
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.frequency.value = freq;
        osc.type = 'sine';
        gain.gain.setValueAtTime(0.35, ctx.currentTime + start);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + start + dur);
        osc.start(ctx.currentTime + start);
        osc.stop(ctx.currentTime + start + dur + 0.05);
      }

      playTone(880, 0,    0.25);   // ding
      playTone(660, 0.28, 0.35);   // dong
    } catch (e) {}
  }

  /* ────────────────────────────────────────────────
     Browser Notification
  ─────────────────────────────────────────────────*/
  function pushNotify(order) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;

    var fulfillment = cfg.i18n[(order.fulfillment_type || 'pickup')] || order.fulfillment_type;
    var title = cfg.i18n.newOrder + ' #' + order.order_number;
    var body  = cfg.i18n.from + ' ' + order.customer_name +
                ' · ' + fulfillment +
                ' · ' + (order.total_label || (String(order.total) + ' ' + (order.currency || '')));

    var n = new Notification(title, {
      body:               body,
      tag:                'yatoon-order-' + order.id,
      requireInteraction: true,
    });

    n.onclick = function () {
      window.focus();
      if (cfg.isAdmin) {
        window.location.href =
          window.location.origin + '/wp-admin/admin.php?page=yatoon-menu-orders';
      }
      n.close();
    };
  }

  /* ────────────────────────────────────────────────
     Admin badge (orders menu item)
  ─────────────────────────────────────────────────*/
  function updateBadge(count) {
    if (!cfg.isAdmin) return;
    if (!$badge) {
      var $link = $('a[href*="yatoon-menu-orders"]').first();
      if (!$link.length) return;
      $badge = $('<span class="awaiting-mod" style="margin-left:4px"><span class="pending-count">' + count + '</span></span>');
      $link.append($badge);
    } else {
      $badge.find('.pending-count').text(count);
      $badge.toggle(count > 0);
    }
  }

  /* ────────────────────────────────────────────────
     Flash the page title (tab) when minimised
  ─────────────────────────────────────────────────*/
  var origTitle   = document.title;
  var flashTimer  = null;
  var flashCount  = 0;

  function flashTitle(newOrderCount) {
    if (flashTimer) clearInterval(flashTimer);
    flashCount = 0;
    var flash  = '🔔 ' + newOrderCount + ' ' + cfg.i18n.ordersWaiting;
    flashTimer = setInterval(function () {
      document.title = (flashCount % 2 === 0) ? flash : origTitle;
      flashCount++;
      if (flashCount > 10) {
        clearInterval(flashTimer);
        document.title = origTitle;
      }
    }, 900);
  }

  /* ────────────────────────────────────────────────
     Poll the REST endpoint
  ─────────────────────────────────────────────────*/
  function poll(afterId) {
    if (polling) return;
    polling = true;
    if (!afterId) activeIds = {};
    var params = { since: lastSeen, include_waiting: true, after_id: afterId || 0 };
    if (!cfg.isAdmin && cfg.token) {
      params.token = cfg.token;
    }

    $.ajax({
      url:     cfg.restUrl,
      headers: { 'X-WP-Nonce': cfg.nonce },
      data:    params,
      complete: function () { polling = false; },
      success: function (res) {
        var orders  = res.orders || [];
        orders.forEach(function (o) { activeIds[o.id] = true; });
        var newOnes = orders.filter(function (o) { return !pendingIds[o.id] && !seenIds[o.id]; });

        if (newOnes.length) {
          beep();
          newOnes.forEach(function (o) {
            pendingIds[o.id] = true;
            pushNotify(o);
          });
          var total = Object.keys(pendingIds).length;
          updateBadge(total);
          flashTitle(newOnes.length);
        }

        if (res.server_time) {
          lastSeen = res.server_time;
          saveSeenTime();
        }
        if (res.next_id) { setTimeout(function () { poll(res.next_id); }, 0); }
        else { Object.keys(pendingIds).forEach(function (id) { if (!activeIds[id]) delete pendingIds[id]; }); updateBadge(Object.keys(pendingIds).length); }
      },
    });
  }

  /* ────────────────────────────────────────────────
     Permission banner
  ─────────────────────────────────────────────────*/
  function renderPermissionBar() {
    if (!('Notification' in window)) return;
    if (Notification.permission === 'granted') return;

    var html = [
      '<div id="yatoon-notify-bar" style="',
      'background:#111;color:#fff;font-size:13px;padding:9px 16px;',
      'display:flex;align-items:center;gap:10px;',
      'position:sticky;top:' + (cfg.isAdmin ? '32px' : '0') + ';z-index:99999;',
      'border-bottom:3px solid #facc15',
      '">',
      '<span style="font-size:18px">🔔</span>',
      ("<span style=\"flex:1\">"+""+yatoonEscapeText(wp.i18n.__("Enable browser notifications to hear alerts for new orders.","yatoon-menu-online-ordering"))+""+"</span>"),
      '<button id="yatoon-notify-enable" class="button button-primary" style="font-size:12px">',
      cfg.i18n.enable,
      '</button>',
      '<button id="yatoon-notify-dismiss" style="background:none;border:none;color:#aaa;font-size:18px;cursor:pointer;line-height:1">×</button>',
      '</div>',
    ].join('');

    var $target = cfg.isAdmin ? $('#wpcontent') : $('body');
    $target.prepend($(html));

    $('#yatoon-notify-enable').on('click', function () {
      Notification.requestPermission().then(function (perm) {
        if (perm === 'granted') {
          $('#yatoon-notify-bar').remove();
          startPolling();
        } else {
          $('#yatoon-notify-bar span:eq(1)').text(cfg.i18n.denied);
        }
      });
    });

    $('#yatoon-notify-dismiss').on('click', function () {
      $('#yatoon-notify-bar').remove();
    });
  }

  /* ────────────────────────────────────────────────
     "Mark all seen" button
  ─────────────────────────────────────────────────*/
  function renderMarkSeenButton() {
    if (!cfg.isAdmin) return;
    var $btn = $([
      '<button type="button" id="yatoon-mark-seen" class="button"',
      ' style="margin-left:8px;vertical-align:middle">',
      '✓ Mark all seen',
      '</button>',
    ].join(''));

    $btn.on('click', function () {
      Object.keys(pendingIds).forEach(function (id) { seenIds[id] = true; });
      var keys = Object.keys(seenIds).slice(-1000), limited = {}; keys.forEach(function (id) { limited[id] = true; }); seenIds = limited;
      try { localStorage.setItem('yatoon_notify_seen_ids', JSON.stringify(seenIds)); } catch (e) {}
      pendingIds = {};
      updateBadge(0);
      lastSeen = Math.floor(Date.now() / 1000);
      saveSeenTime();
      if (flashTimer) { clearInterval(flashTimer); document.title = origTitle; }
    });

    $('.wrap h1').first().after($btn);
  }

  /* ────────────────────────────────────────────────
     Startup
  ─────────────────────────────────────────────────*/
  function startPolling() {
    if (timer) clearInterval(timer);
    poll();
    timer = setInterval(poll, cfg.intervalMs || 30000);
  }

  $(function () {
    renderMarkSeenButton();

    if (!('Notification' in window)) {
      startPolling();
      return;
    }

    if (Notification.permission === 'granted') {
      startPolling();
    } else if (Notification.permission !== 'denied') {
      renderPermissionBar();
      // Still poll so badge works even without notification permission.
      startPolling();
    }
  });

}(jQuery));
