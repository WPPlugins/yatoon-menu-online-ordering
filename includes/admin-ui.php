<?php
defined('ABSPATH') || exit;

function yatoon_render_currency_picker() {
    $current = yatoon_currency_code();
    $catalog = yatoon_currency_catalog();
    ?>
    <div class="yatoon-currency-picker" data-position="<?php echo esc_attr(yatoon_setting('currency_position', 'left')); ?>">
      <label><span class="yatoon-field-label">Store currency</span><select name="currency_code" class="yatoon-currency-select" aria-label="Store currency">
      <?php foreach ($catalog as $code => $currency) : ?>
        <option value="<?php echo esc_attr($code); ?>" data-symbol="<?php echo esc_attr($currency['symbol']); ?>" data-decimals="<?php echo (int) $currency['decimals']; ?>" <?php selected($current, $code); ?>><?php echo esc_html($currency['name'] . ' (' . $code . ') — ' . $currency['symbol']); ?></option>
      <?php endforeach; ?>
      </select></label>
      <input type="hidden" name="currency_symbol" value="<?php echo esc_attr(yatoon_setting('currency_symbol', '$')); ?>">
      <input type="hidden" name="currency_decimals" value="<?php echo (int) yatoon_currency_decimals(); ?>">
      <p class="yatoon-currency-example" aria-live="polite"></p>
      <p class="description">Applies to menu prices, checkout and new orders. Symbols and decimal places are set automatically. Changing currency keeps the numeric prices; review your menu prices before taking orders. Your payment account must support this currency.</p>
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
    $submenu['yatoon-menu'] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Re-orders this plugin's own submenu, the documented way to sort admin menu items.
}
add_action('admin_menu', 'yatoon_admin_sort_submenu', 100);
