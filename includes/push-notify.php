<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin stores orders, reservations and jobs in its own tables; they must be read and written live, so object caching would serve stale data.
/**
 * Yatoon Menu – Real-time New Order Notifications
 *
 * Delivers instant browser Push Notifications + sound alerts to restaurant staff
 * when a new order arrives, replacing the slow/unreliable wp_mail-only approach.
 *
 * FEATURES:
 *  - Browser Notifications API (works on desktop Chrome/Edge/Firefox; iOS Safari 16.4+)
 *  - Configurable alert sound (default beep, or custom upload)
 *  - Polling-based detection (30s interval) — no WebSocket server needed
 *  - Admin notification page to test and manage permission
 *  - Push history badge on the admin orders menu icon
 *
 * HOW IT WORKS:
 *  1. On the admin Orders page, a small polling script checks the REST endpoint
 *     /wp-json/yatoon/v1/new-orders every 30 seconds.
 *  2. If new orders are found since the last seen timestamp (stored in localStorage),
 *     it fires a Notification and plays a sound.
 *  3. A "Mark all seen" button resets the timer.
 *  4. On the public Kitchen Display page ([yatoon_kitchen]), the same logic runs
 *     so kitchen staff on a tablet also hear the alert.
 *
 * No extra tables or schema changes needed.
 */

defined( 'ABSPATH' ) || exit;

// ── REST endpoint: new orders since timestamp ────────────────────────────────

add_action( 'rest_api_init', 'yatoon_register_new_orders_route' );

function yatoon_register_new_orders_route() {
    register_rest_route(
        'yatoon/v1',
        '/new-orders',
        [
            'methods'             => 'GET',
            'callback'            => 'yatoon_rest_new_orders',
            'permission_callback' => 'yatoon_rest_new_orders_permission',
            'args'                => [
                'include_waiting' => ['type'=>'boolean','default'=>false],
                'after_id' => ['type'=>'integer','sanitize_callback'=>'absint','default'=>0],
                'since' => [
                    'required'          => false,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                    'default'           => 0,
                ],
            ],
        ]
    );
}

/**
 * Logged-in restaurant operations staff may poll.
 * For the Kitchen Display shortcode we verify via a short-lived token instead.
 */
function yatoon_rest_new_orders_permission(WP_REST_Request $request) {
    return (yatoon_menu_can_manage_kitchen() || yatoon_menu_can_manage_orders()) ? true : new WP_Error('rest_forbidden', 'Forbidden.', ['status'=>403]);
}

function yatoon_rest_new_orders( WP_REST_Request $request ) {
    global $wpdb;

    $since = (int) $request->get_param( 'since' );
    $safe_table = esc_sql( $wpdb->prefix . 'yatoon_menu_orders' );

    $include_waiting = (bool) $request->get_param('include_waiting');
    if ($include_waiting) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from $wpdb->prefix; all values are bound with placeholders.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, order_number, customer_name, total, fulfillment_type, created_at, order_meta FROM `{$safe_table}` WHERE status='new' AND id>%d ORDER BY id ASC LIMIT 100", absint($request->get_param('after_id'))));
    } elseif ( $since > 0 ) {
        $since_dt = gmdate( 'Y-m-d H:i:s', $since );
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- REST polling query targets a fixed plugin table derived from $wpdb->prefix.
        $rows     = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                'SELECT id, order_number, customer_name, total, fulfillment_type, created_at, order_meta
                 FROM `' . $safe_table . "`
                 WHERE created_at > %s AND status = 'new'
                 ORDER BY created_at DESC LIMIT 10",
                $since_dt
            )
        ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    } else {
        // First poll: just return whether there are any 'new' orders right now.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- REST polling query targets a fixed plugin table derived from $wpdb->prefix.
        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            'SELECT id, order_number, customer_name, total, fulfillment_type, created_at, order_meta
             FROM `' . $safe_table . "`
             WHERE status = 'new'
             ORDER BY created_at DESC LIMIT 5" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    }

    foreach ((array)$rows as $row) {
        $row->currency = yatoon_order_currency($row);
        $row->total_label = yatoon_money_label($row->total, $row->currency);
        unset($row->order_meta);
    }
    $next_id = $include_waiting && count($rows) === 100 ? (int)$rows[count($rows)-1]->id : 0;
    return rest_ensure_response( [
        'next_id' => $next_id,
        'orders'      => $rows,
        'server_time' => time(),
    ] );
}

// ── Enqueue: admin orders page + kitchen display shortcode ───────────────────

add_action( 'admin_enqueue_scripts', 'yatoon_enqueue_notify_admin' );

function yatoon_enqueue_notify_admin( $hook ) {
    // Only on the Yatoon orders or kitchen admin pages.
    if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return;
    }
    $page = sanitize_key( $_GET['page'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( ! in_array( $page, [ 'yatoon-menu-orders', 'yatoon-menu-kitchen' ], true ) ) {
        return;
    }
    yatoon_enqueue_notify_script( true );
}

add_action( 'wp_enqueue_scripts', 'yatoon_enqueue_notify_frontend' );

function yatoon_enqueue_notify_frontend() {
    // Only on pages that have the kitchen shortcode.
    global $post;
    if (!yatoon_menu_can_manage_kitchen() && !yatoon_menu_can_manage_orders()) { return; }
    if ( ! is_a( $post, 'WP_Post' ) ) {
        return;
    }
    if ( ! yatoon_content_has_component( $post->post_content, 'yatoon_kitchen' ) ) {
        return;
    }
    yatoon_enqueue_notify_script( false );
}

/**
 * Registers and localizes the notification script.
 *
 * @param  bool  $is_admin  Whether we're on the WP admin side.
 */
function yatoon_enqueue_notify_script( $is_admin ) {
    $handle  = 'yatoon-notify';
    $src     = YATOON_MENU_URL . 'assets/js/staff-alerts.js';
    $deps    = $is_admin ? [ 'jquery', 'wp-i18n', 'yatoon-restaurant-time' ] : [ 'jquery', 'yatoon-menu', 'wp-i18n', 'yatoon-restaurant-time' ];
    $version = YATOON_MENU_VERSION . '.' . (file_exists(YATOON_MENU_PATH . 'assets/js/staff-alerts.js') ? filemtime(YATOON_MENU_PATH . 'assets/js/staff-alerts.js') : 0);

    // Inline the script if the file doesn't exist yet (dev mode), or register it.
    if ( file_exists( YATOON_MENU_PATH . 'assets/js/staff-alerts.js' ) ) {
        wp_enqueue_script( $handle, $src, $deps, $version, true );
    } else {
        // Inline fallback so the system works even before notify.js is created.
        wp_register_script( $handle, '', $deps, $version, true );
        wp_enqueue_script( $handle );
        wp_add_inline_script( $handle, yatoon_notify_inline_js() );
    }

    if (!yatoon_menu_can_manage_kitchen() && !yatoon_menu_can_manage_orders()) { return; }
    $token = '';

    wp_set_script_translations($handle,'yatoon-menu-online-ordering',YATOON_MENU_PATH.'languages');
    wp_enqueue_style('yatoon-workflow',YATOON_MENU_URL.'assets/css/workflow.css',[],filemtime(YATOON_MENU_PATH.'assets/css/workflow.css'));
    wp_localize_script( $handle, 'yatoonNotify', [
        'ajaxUrl'=>admin_url('admin-ajax.php'),'ordersUrl'=>admin_url('admin.php?page=yatoon-menu-orders'),
        'restUrl'      => esc_url_raw( rest_url( 'yatoon/v1/new-orders' ) ),
        'nonce'        => wp_create_nonce( 'wp_rest' ),
        'token'        => '',
        'isAdmin'      => $is_admin,
        'intervalMs'   => max( 5000, (int) apply_filters( 'yatoon_staff_poll_interval_ms', 15000 ) ),
        'soundEnabled' => (bool) yatoon_setting( 'notify_sound_enabled', 1 ),
        'soundUrl'     => yatoon_notify_sound_url(),
        'restaurantName' => yatoon_setting( 'restaurant_name', 'Restaurant' ),
        'i18n'         => [
            'newOrder'   => __( 'New Order', 'yatoon-menu-online-ordering' ),
            'ordersWaiting' => __( 'orders waiting', 'yatoon-menu-online-ordering' ),
            'from'       => __( 'from', 'yatoon-menu-online-ordering' ),
            'total'      => __( 'Total', 'yatoon-menu-online-ordering' ),
            'pickup'     => __( 'Pickup', 'yatoon-menu-online-ordering' ),
            'delivery'   => __( 'Delivery', 'yatoon-menu-online-ordering' ),
            'dinein'     => __( 'Dine-in', 'yatoon-menu-online-ordering' ),
            'enable'     => __( 'Enable Notifications', 'yatoon-menu-online-ordering' ),
            'denied'     => __( 'Notification permission denied. Please allow it in browser settings.', 'yatoon-menu-online-ordering' ),
        ],
    ] );
}

/**
 * Returns the URL for the alert sound.
 * Admins can upload a custom sound in Settings → Notifications, otherwise
 * we use a lightweight base64-encoded beep generated client-side via Web Audio.
 */
function yatoon_notify_sound_url() {
    $custom = yatoon_setting( 'notify_sound_url', '' );
    return $custom ? esc_url( $custom ) : '';
}

/**
 * The entire notification JS as a string — used as inline fallback when
 * assets/js/staff-alerts.js hasn't been built yet, and also serves as the canonical
 * source that should be copied to that path on deployment.
 */
function yatoon_notify_inline_js() {
    // phpcs:disable
    return <<<'JS'
(function ($) {
  'use strict';

  var cfg        = window.yatoonNotify || {};
  var lastSeen   = parseInt(localStorage.getItem('yatoon_notify_last_seen') || '0', 10);
  var audioCtx   = null;
  var timer      = null;
  var $badge     = null;
  var pendingIds = {};

  /* ── Web Audio beep fallback (no file needed) ── */
  function beep() {
    if (!cfg.soundEnabled) return;

    // Custom sound file if configured.
    if (cfg.soundUrl) {
      var a = new Audio(cfg.soundUrl);
      a.volume = 0.8;
      a.play().catch(function () {}); // browser may block if no user gesture
      return;
    }

    // Synthesize a two-tone "ding-dong" via Web Audio API.
    try {
      if (!audioCtx) {
        audioCtx = new (window.AudioContext || window.webkitAudioContext)();
      }
      var ctx = audioCtx;

      function playTone(freq, start, duration) {
        var osc  = ctx.createOscillator();
        var gain = ctx.createGain();
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.frequency.value = freq;
        osc.type = 'sine';
        gain.gain.setValueAtTime(0.35, ctx.currentTime + start);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + start + duration);
        osc.start(ctx.currentTime + start);
        osc.stop(ctx.currentTime + start + duration + 0.05);
      }

      playTone(880, 0,    0.25);  // ding
      playTone(660, 0.28, 0.35);  // dong
    } catch (e) {}
  }

  /* ── Browser Notification ── */
  function notify(order) {
    if (!('Notification' in window)) return;
    if (Notification.permission !== 'granted') return;

    var fulfillment = cfg.i18n[order.fulfillment_type] || order.fulfillment_type;
    var title = cfg.i18n.newOrder + ' #' + order.order_number;
    var body  = (cfg.i18n.from + ' ' + order.customer_name +
                 ' · ' + fulfillment +
                 ' · $' + parseFloat(order.total).toFixed(2));

    var n = new Notification(title, {
      body:    body,
      icon:    cfg.restaurantIcon || '',
      badge:   cfg.restaurantIcon || '',
      tag:     'yatoon-order-' + order.id,
      requireInteraction: true,   // stays until dismissed
    });

    n.onclick = function () {
      window.focus();
      if (cfg.isAdmin) {
        window.location.href = window.location.origin +
          '/wp-admin/admin.php?page=yatoon-menu-orders';
      }
      n.close();
    };
  }

  /* ── Update the admin orders-menu badge ── */
  function updateBadge(count) {
    if (!cfg.isAdmin) return;
    if (!$badge) {
      // Insert a count bubble next to "Orders" in the admin sidebar.
      var $link = $('a[href*="yatoon-menu-orders"]').first();
      if ($link.length) {
        $badge = $('<span class="awaiting-mod count-' + count + '" style="margin-left:4px"><span class="pending-count">' + count + '</span></span>');
        $link.append($badge);
      }
    } else {
      $badge.find('.pending-count').text(count);
      $badge.toggleClass('hidden', count === 0);
    }
  }

  /* ── Poll ── */
  function poll() {
    var params = { since: lastSeen };
    if (!cfg.isAdmin && cfg.token) {
      params.token = cfg.token;
    }

    $.ajax({
      url:     cfg.restUrl,
      headers: { 'X-WP-Nonce': cfg.nonce },
      data:    params,
      success: function (res) {
        var orders = res.orders || [];
        var newOnes = orders.filter(function (o) {
          return !pendingIds[o.id];
        });

        if (newOnes.length) {
          beep();
          newOnes.forEach(function (o) {
            pendingIds[o.id] = true;
            notify(o);
          });
          updateBadge(Object.keys(pendingIds).length);
        }

        // Advance the cursor to server time.
        if (res.server_time) {
          lastSeen = res.server_time;
          localStorage.setItem('yatoon_notify_last_seen', lastSeen);
        }
      },
    });
  }

  /* ── Permission request button ── */
  function renderPermissionBar() {
    if (!('Notification' in window)) return;
    if (Notification.permission === 'granted') return;

    var $bar = $([
      '<div id="yatoon-notify-bar" style="',
      'background:#1a1a1a;color:#fff;font-size:13px;padding:10px 18px;',
      'display:flex;align-items:center;gap:12px;position:sticky;top:32px;z-index:9999;',
      'border-bottom:2px solid #facc15',
      '">',
      '<span>🔔 ' + cfg.i18n.newOrder + '</span>',
      '<button id="yatoon-notify-enable" class="button button-primary" style="font-size:12px">',
      cfg.i18n.enable,
      '</button>',
      '</div>',
    ].join(''));

    // Prepend to the admin content area or the page body.
    var $target = cfg.isAdmin ? $('#wpcontent') : $('body');
    $target.prepend($bar);

    $('#yatoon-notify-enable').on('click', function () {
      Notification.requestPermission().then(function (perm) {
        if (perm === 'granted') {
          $bar.remove();
          startPolling();
        } else {
          $('#yatoon-notify-bar span').text(cfg.i18n.denied);
        }
      });
    });
  }

  /* ── "Mark all seen" button (admin orders page) ── */
  function renderMarkSeenButton() {
    if (!cfg.isAdmin) return;
    var $btn = $('<button type="button" id="yatoon-mark-seen" class="button" style="margin-left:8px">✓ Mark all seen</button>');
    $btn.on('click', function () {
      pendingIds = {};
      updateBadge(0);
      lastSeen = Math.floor(Date.now() / 1000);
      localStorage.setItem('yatoon_notify_last_seen', lastSeen);
    });
    // Attach after the page title if it exists.
    $('.wrap h1').first().after($btn);
  }

  /* ── Start ── */
  function startPolling() {
    if (timer) clearInterval(timer);
    poll(); // immediate first check
    timer = setInterval(poll, cfg.intervalMs || 30000);
  }

  $(function () {
    renderMarkSeenButton();

    if (!('Notification' in window)) {
      startPolling(); // no notifications, but still keep badge updated
      return;
    }

    if (Notification.permission === 'granted') {
      startPolling();
    } else if (Notification.permission !== 'denied') {
      renderPermissionBar();
    }
  });

}(jQuery));
JS;
    // phpcs:enable
}

// ── Admin: Settings fields for notifications ─────────────────────────────────

add_filter( 'yatoon_settings_extra_fields', 'yatoon_notify_settings_fields' );

function yatoon_notify_settings_fields( $fields ) {
    $fields['notify_sound_enabled'] = [
        'label'   => __( 'Sound Alert', 'yatoon-menu-online-ordering' ),
        'type'    => 'checkbox',
        'default' => 1,
        'desc'    => __( 'Play a sound when a new order arrives (admin & kitchen display).', 'yatoon-menu-online-ordering' ),
    ];
    $fields['notify_sound_url'] = [
        'label'   => __( 'Custom Sound URL', 'yatoon-menu-online-ordering' ),
        'type'    => 'url',
        'default' => '',
        'desc'    => __( 'Optional MP3/OGG URL. Leave blank to use the built-in beep.', 'yatoon-menu-online-ordering' ),
    ];
    return $fields;
}
