<?php
/**
 * Tax classes, tax-inclusive pricing and the delivery/service fee breakdown.
 *
 * Defaults keep the 3.x/4.0 behaviour: one standard rate, added on top of prices,
 * charged on food, the service fee and the delivery fee.
 */
defined( 'ABSPATH' ) || exit;

function yatoon_tax_classes() {
	return array(
		'standard' => __( 'Standard rate', 'yatoon-menu-online-ordering' ),
		'reduced'  => __( 'Reduced rate', 'yatoon-menu-online-ordering' ),
		'exempt'   => __( 'No tax', 'yatoon-menu-online-ordering' ),
	);
}

function yatoon_item_tax_class_map() {
	$map = get_option( 'yatoon_menu_item_tax_classes', array() );
	return is_array( $map ) ? $map : array();
}

function yatoon_item_tax_class( $item_id ) {
	$map   = yatoon_item_tax_class_map();
	$class = (string) ( $map[ (int) $item_id ] ?? 'standard' );
	return array_key_exists( $class, yatoon_tax_classes() ) ? $class : 'standard';
}

function yatoon_set_item_tax_class( $item_id, $class ) {
	$item_id = (int) $item_id;
	if ( $item_id <= 0 ) {
		return;
	}
	$map = yatoon_item_tax_class_map();
	if ( 'standard' === $class || ! array_key_exists( $class, yatoon_tax_classes() ) ) {
		unset( $map[ $item_id ] );
	} else {
		$map[ $item_id ] = $class;
	}
	update_option( 'yatoon_menu_item_tax_classes', $map, false );
}

/** Rate as a fraction (8.25% → 0.0825). */
function yatoon_tax_rate_for_class( $class ) {
	if ( 'exempt' === $class ) {
		return 0.0;
	}
	$key = 'reduced' === $class ? 'tax_reduced_rate' : 'tax_rate';
	return max( 0.0, min( 100.0, (float) yatoon_setting( $key, 0 ) ) ) / 100;
}

function yatoon_prices_include_tax() {
	return (bool) yatoon_setting( 'prices_include_tax', 0 );
}

/**
 * Tax for a cart. The order discount is shared across dishes in proportion to their price,
 * so a coupon lowers the tax of each dish fairly. Fees use the standard rate.
 *
 * @param array $items    Normalized cart lines with id and line_total.
 * @param float $subtotal Rounded food subtotal.
 * @param float $discount Rounded order discount.
 * @param float $delivery Rounded delivery fee.
 * @param float $service  Rounded service fee (without delivery).
 */
function yatoon_calculate_tax( $items, $subtotal, $discount, $delivery, $service ) {
	$inclusive = yatoon_prices_include_tax();
	$portion   = static function ( $amount, $rate ) use ( $inclusive ) {
		if ( $rate <= 0 || $amount <= 0 ) {
			return 0.0;
		}
		return $inclusive ? $amount * $rate / ( 1 + $rate ) : $amount * $rate;
	};
	$tax = 0.0;
	foreach ( (array) $items as $item ) {
		$line  = max( 0.0, (float) ( $item['line_total'] ?? 0 ) );
		$share = $subtotal > 0 ? $line / $subtotal : 0;
		$net   = max( 0.0, $line - $discount * $share );
		$tax  += $portion( $net, yatoon_tax_rate_for_class( yatoon_item_tax_class( (int) ( $item['id'] ?? 0 ) ) ) );
	}
	$standard = yatoon_tax_rate_for_class( 'standard' );
	if ( yatoon_setting( 'tax_delivery', 1 ) ) {
		$tax += $portion( $delivery, $standard );
	}
	if ( yatoon_setting( 'tax_service', 1 ) ) {
		$tax += $portion( $service, $standard );
	}
	return yatoon_money_round( max( 0.0, $tax ) );
}

/** Settings saved with each order so receipts and POS exports stay correct after settings change. */
function yatoon_tax_order_meta() {
	return array(
		'tax_inclusive' => yatoon_prices_include_tax() ? 1 : 0,
		'tax_delivery'  => yatoon_setting( 'tax_delivery', 1 ) ? 1 : 0,
		'tax_service'   => yatoon_setting( 'tax_service', 1 ) ? 1 : 0,
	);
}

function yatoon_order_meta_of( $order ) {
	$meta = is_array( $order ) ? ( $order['order_meta'] ?? array() ) : ( $order->order_meta ?? array() );
	if ( is_string( $meta ) ) {
		$meta = json_decode( $meta, true );
	}
	return is_array( $meta ) ? $meta : array();
}

/**
 * Split the stored service_total into delivery and service fees.
 * Older orders saved only the combined amount plus delivery_fee_amount in meta.
 */
function yatoon_order_fee_breakdown( $order ) {
	$combined = (float) ( is_array( $order ) ? ( $order['service_total'] ?? 0 ) : ( $order->service_total ?? 0 ) );
	$meta     = yatoon_order_meta_of( $order );
	$delivery = min( $combined, max( 0.0, (float) ( $meta['delivery_fee_amount'] ?? 0 ) ) );
	return array(
		'delivery' => round( $delivery, 2 ),
		'service'  => round( max( 0.0, $combined - $delivery ), 2 ),
	);
}

function yatoon_order_tax_inclusive( $order ) {
	return ! empty( yatoon_order_meta_of( $order )['tax_inclusive'] );
}

function yatoon_tax_line_label( $inclusive ) {
	return $inclusive ? __( 'Includes tax', 'yatoon-menu-online-ordering' ) : __( 'Tax', 'yatoon-menu-online-ordering' );
}

/** Settings rows rendered inside the Pricing & currency card. */
function yatoon_render_tax_settings() {
	?>
	<tr id="yatoon-settings-tax"><th><?php esc_html_e( 'Tax', 'yatoon-menu-online-ordering' ); ?></th><td>
		<div class="yatoon-fields yatoon-fields-3">
			<label class="yatoon-field"><span><?php esc_html_e( 'Standard tax rate (%)', 'yatoon-menu-online-ordering' ); ?></span><input type="number" step="0.001" min="0" max="100" name="tax_rate" class="small-text" value="<?php echo esc_attr( yatoon_setting( 'tax_rate', 0 ) ); ?>"></label>
			<label class="yatoon-field"><span><?php esc_html_e( 'Reduced tax rate (%)', 'yatoon-menu-online-ordering' ); ?></span><input type="number" step="0.001" min="0" max="100" name="tax_reduced_rate" class="small-text" value="<?php echo esc_attr( yatoon_setting( 'tax_reduced_rate', 0 ) ); ?>"></label>
		</div>
		<p class="description"><?php esc_html_e( 'Dishes use the standard rate unless you choose Reduced rate or No tax when editing the dish.', 'yatoon-menu-online-ordering' ); ?></p>
		<p><label><input type="checkbox" name="prices_include_tax" value="1" <?php checked( yatoon_setting( 'prices_include_tax', 0 ), 1 ); ?>> <?php esc_html_e( 'Menu prices already include tax', 'yatoon-menu-online-ordering' ); ?></label><br>
		<span class="description"><?php esc_html_e( 'Common in Europe, the UK and Australia. Customers pay the menu price and the receipt shows the tax it includes.', 'yatoon-menu-online-ordering' ); ?></span></p>
		<p><label><input type="checkbox" name="tax_delivery" value="1" <?php checked( yatoon_setting( 'tax_delivery', 1 ), 1 ); ?>> <?php esc_html_e( 'Charge tax on the delivery fee', 'yatoon-menu-online-ordering' ); ?></label><br>
		<label><input type="checkbox" name="tax_service" value="1" <?php checked( yatoon_setting( 'tax_service', 1 ), 1 ); ?>> <?php esc_html_e( 'Charge tax on the service fee', 'yatoon-menu-online-ordering' ); ?></label><br>
		<span class="description"><?php esc_html_e( 'Tax rules differ by location. Check with your accountant or local tax office.', 'yatoon-menu-online-ordering' ); ?></span></p>
	</td></tr>
	<?php
}

/** Values merged into the main settings save. */
function yatoon_tax_settings_from_post( $post ) {
	$rate = static function ( $key ) use ( $post ) {
		return min( 100, max( 0, (float) sanitize_text_field( wp_unslash( $post[ $key ] ?? 0 ) ) ) );
	};
	return array(
		'tax_rate'           => $rate( 'tax_rate' ),
		'tax_reduced_rate'   => $rate( 'tax_reduced_rate' ),
		'prices_include_tax' => isset( $post['prices_include_tax'] ) ? 1 : 0,
		'tax_delivery'       => isset( $post['tax_delivery'] ) ? 1 : 0,
		'tax_service'        => isset( $post['tax_service'] ) ? 1 : 0,
	);
}

/** Tax class row in the dish editor, after allergens. */
function yatoon_render_item_tax_class_field( $item_id ) {
	$current = yatoon_item_tax_class( $item_id );
	echo '<tr class="yatoon-item-tax-class"><th><label for="yatoon-tax-class">' . esc_html__( 'Tax', 'yatoon-menu-online-ordering' ) . '</label></th><td>';
	echo '<input type="hidden" name="yatoon_tax_class_present" value="1"><select id="yatoon-tax-class" name="yatoon_tax_class">';
	foreach ( yatoon_tax_classes() as $value => $label ) {
		echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select><p class="description">' . esc_html__( 'Rates are set under Settings > Pricing & currency.', 'yatoon-menu-online-ordering' ) . '</p></td></tr>';
}
add_action( 'yatoon_menu_dish_extra_fields', 'yatoon_render_item_tax_class_field', 5 );

function yatoon_save_item_tax_class( $id ) {
	// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Registered in includes/roles.php.
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'yatoon_manage_menu' ) ) {
		return;
	}
	if ( ! isset( $_POST['yatoon_tax_class_present'] ) ) {
		return;
	}
	check_admin_referer( 'yatoon_item_save' );
	yatoon_set_item_tax_class( $id, sanitize_key( wp_unslash( $_POST['yatoon_tax_class'] ?? 'standard' ) ) );
}
add_action( 'yatoon_menu_item_saved', 'yatoon_save_item_tax_class' );
