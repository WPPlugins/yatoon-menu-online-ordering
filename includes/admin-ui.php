<?php
defined('ABSPATH') || exit;

function yatoon_render_currency_picker() {
    $current = yatoon_currency_code();
    $catalog = yatoon_currency_catalog();
    ?>
    <div class="yatoon-currency-picker" data-position="<?php echo esc_attr(yatoon_setting('currency_position', 'left')); ?>">
      <label><span class="yatoon-field-label"><?php esc_html_e( 'Store currency', 'yatoon-menu-online-ordering' ); ?></span><select name="currency_code" class="yatoon-currency-select" aria-label="<?php esc_attr_e( 'Store currency', 'yatoon-menu-online-ordering' ); ?>">
      <?php foreach ($catalog as $code => $currency) : ?>
        <option value="<?php echo esc_attr($code); ?>" data-symbol="<?php echo esc_attr($currency['symbol']); ?>" data-decimals="<?php echo (int) $currency['decimals']; ?>" <?php selected($current, $code); ?>><?php echo esc_html($currency['name'] . ' (' . $code . ') — ' . $currency['symbol']); ?></option>
      <?php endforeach; ?>
      </select></label>
      <input type="hidden" name="currency_symbol" value="<?php echo esc_attr(yatoon_setting('currency_symbol', '$')); ?>">
      <input type="hidden" name="currency_decimals" value="<?php echo (int) yatoon_currency_decimals(); ?>">
      <p class="yatoon-currency-example" aria-live="polite"></p>
      <p class="description"><?php esc_html_e( 'Applies to menu prices, checkout and new orders. Symbols and decimal places are set automatically. Changing currency keeps the numeric prices; review your menu prices before taking orders. Your payment account must support this currency.', 'yatoon-menu-online-ordering' ); ?></p>
    </div>
    <?php
}

function yatoon_admin_sort_submenu() {
    global $submenu;
    if (empty($submenu['yatoon-menu'])) { return; }
    $order = ['yatoon-menu-overview','yatoon-menu-orders','yatoon-menu-kitchen','yatoon-menu-items','yatoon-menu-reservations','yatoon-menu-reports','yatoon-menu','yatoon-menu-insights','yatoon-menu-experience','yatoon-menu-hours','yatoon-menu-checks','yatoon-menu-add','yatoon-menu-categories','yatoon-cooking-prefs','yatoon-menu-reports','yatoon-menu-qr-tables','yatoon-menu-ai','yatoon-menu-setup'];
    $ranks = array_flip($order);
    $items = $submenu['yatoon-menu'];
    usort($items, static function($a, $b) use ($ranks) { return ($ranks[$a[2]] ?? 100) <=> ($ranks[$b[2]] ?? 100); });
    $submenu['yatoon-menu'] = $items;
}
add_action('admin_menu', 'yatoon_admin_sort_submenu', 100);

/**
 * Admin navigation: the sidebar keeps the everyday pages; every Yatoon page also shows grouped tabs.
 *
 * @return array<string,array{label:string,pages:string[]}>
 */
function yatoon_admin_nav_groups() {
    return apply_filters( 'yatoon_admin_nav_groups', array(
        'overview' => array( 'label' => __( 'Overview', 'yatoon-menu-online-ordering' ), 'pages' => array( 'yatoon-menu-overview' ) ),
        'operate'  => array( 'label' => __( 'Service', 'yatoon-menu-online-ordering' ), 'pages' => array( 'yatoon-menu-orders', 'yatoon-menu-kitchen', 'yatoon-menu-reservations', 'yatoon-menu-tables', 'yatoon-menu-qr-tables', 'yatoon-menu-operations' ) ),
        'menu'     => array( 'label' => __( 'Menu', 'yatoon-menu-online-ordering' ), 'pages' => array( 'yatoon-menu-items', 'yatoon-menu-add', 'yatoon-menu-categories', 'yatoon-cooking-prefs', 'yatoon-menu-translation', 'yatoon-menu-tools', 'yatoon-menu-migration' ) ),
        'grow'     => array( 'label' => __( 'Grow', 'yatoon-menu-online-ordering' ), 'pages' => array( 'yatoon-menu-reports', 'yatoon-menu-insights', 'yatoon-menu-marketing', 'yatoon-menu-reviews', 'yatoon-menu-loyalty', 'yatoon-menu-ai' ) ),
        'settings' => array( 'label' => __( 'Settings', 'yatoon-menu-online-ordering' ), 'pages' => array( 'yatoon-menu', 'yatoon-menu-experience', 'yatoon-menu-hours', 'yatoon-menu-pos', 'yatoon-menu-checks', 'yatoon-menu-setup' ) ),
    ) );
}

/** Slugs that stay visible in the WordPress sidebar. */
function yatoon_admin_primary_pages() {
    return apply_filters( 'yatoon_admin_primary_pages', array( 'yatoon-menu-overview', 'yatoon-menu-orders', 'yatoon-menu-kitchen', 'yatoon-menu-items', 'yatoon-menu-reservations', 'yatoon-menu-reports', 'yatoon-menu' ) );
}

function yatoon_admin_collapse_submenu() {
    global $submenu;
    if ( empty( $submenu['yatoon-menu'] ) ) {
        return;
    }
    $primary = yatoon_admin_primary_pages();
    foreach ( $submenu['yatoon-menu'] as $key => $item ) {
        if ( ! in_array( $item[2], $primary, true ) ) {
            $submenu['yatoon-menu'][ $key ][4] = trim( ( $item[4] ?? '' ) . ' yatoon-sub-secondary' );
        }
    }
}
add_action( 'admin_menu', 'yatoon_admin_collapse_submenu', 101 );

function yatoon_admin_menu_head_css() {
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation state.
    $nav = ''; // Local order filters must remain visible.
    echo '<style id="yatoon-admin-menu-css">#adminmenu .wp-submenu li.yatoon-sub-secondary:not(.current){display:none}' . $nav . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS only.
}
add_action( 'admin_head', 'yatoon_admin_menu_head_css' );

function yatoon_admin_group_nav() {
    if (function_exists('yatoon_staff_is_page') && yatoon_staff_is_page()) { yatoon_staff_sidebar(); return; }
    global $submenu;
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation state.
    if ( '' === $page || empty( $submenu['yatoon-menu'] ) || ( 0 !== strpos( $page, 'yatoon-menu' ) && 'yatoon-cooking-prefs' !== $page ) ) {
        return;
    }
    $available = array();
    $simple_hidden = ( function_exists( 'yatoon_admin_simple_view' ) && yatoon_admin_simple_view() ) ? yatoon_admin_simple_hidden_pages() : array();
    foreach ( $submenu['yatoon-menu'] as $item ) {
        if ( in_array( $item[2], $simple_hidden, true ) && $item[2] !== $page ) {
            continue;
        }
        $available[ $item[2] ] = wp_strip_all_tags( $item[0] );
    }
    $groups  = yatoon_admin_nav_groups();
    $current = '';
    $listed  = array();
    foreach ( $groups as $gkey => $group ) {
        foreach ( $group['pages'] as $slug ) {
            $listed[ $slug ] = true;
            if ( $slug === $page ) {
                $current = $gkey;
            }
        }
    }
    foreach ( $available as $slug => $label ) {
        if ( ! isset( $listed[ $slug ] ) ) {
            $groups['settings']['pages'][] = $slug;
        }
    }
    if ( '' === $current ) {
        $current = 'settings';
    }
    echo '<nav class="yatoon-adminnav" aria-label="' . esc_attr__( 'Yatoon Menu sections', 'yatoon-menu-online-ordering' ) . '"><div class="yatoon-adminnav-groups">';
    foreach ( $groups as $gkey => $group ) {
        $pages = array_values( array_filter( $group['pages'], static function ( $slug ) use ( $available ) { return isset( $available[ $slug ] ); } ) );
        if ( ! $pages ) {
            continue;
        }
        printf( '<a class="yatoon-adminnav-group%s" href="%s"%s>%s</a>', $gkey === $current ? ' is-active' : '', esc_url( admin_url( 'admin.php?page=' . $pages[0] ) ), $gkey === $current ? ' aria-current="true"' : '', esc_html( $group['label'] ) );
    }
    if ( function_exists( 'yatoon_admin_view_toggle_link' ) ) {
        echo yatoon_admin_view_toggle_link(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the helper.
    }
    echo '</div>';
    $pages = array_values( array_filter( $groups[ $current ]['pages'], static function ( $slug ) use ( $available ) { return isset( $available[ $slug ] ); } ) );
    if ( count( $pages ) > 1 ) {
        echo '<div class="yatoon-adminnav-pages">';
        foreach ( $pages as $slug ) {
            printf( '<a class="%s" href="%s"%s>%s</a>', $slug === $page ? 'is-active' : '', esc_url( admin_url( 'admin.php?page=' . $slug ) ), $slug === $page ? ' aria-current="page"' : '', esc_html( $available[ $slug ] ) );
        }
        echo '</div>';
    }
    echo '</nav>';
}
add_action( 'in_admin_header', 'yatoon_admin_group_nav' );
