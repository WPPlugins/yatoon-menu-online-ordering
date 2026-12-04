<?php
/**
 * Restaurant ordering experience and administration.
 *
 * @package Yatoon_Menu
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom plugin tables need fresh availability reads and transaction-protected writes.
defined( 'ABSPATH' ) || exit;
/**
 * Check the existing menu-management capabilities.
 *
 * @return mixed Validated result.
 */
function yatoon_menu_manager_allowed() {
	// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Existing capability registered by includes/roles.php.
	return current_user_can( 'manage_options' ) || current_user_can( 'yatoon_manage_menu' ); }
/**
 * Apply a validated menu action under inventory and category locks.
 *
 * @param string $action action value.
 * @param array  $ids ids value.
 * @param mixed  $value value value.
 * @return mixed Validated result.
 */
function yatoon_menu_manager_change( $action, $ids, $value = '' ) {
	if ( ! yatoon_menu_manager_allowed() ) {
		return new WP_Error( 'forbidden', __( 'You cannot edit this menu.', 'yatoon-menu-online-ordering' ) ); }
	$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	if ( ! $ids || count( $ids ) > 500 ) {
		return new WP_Error( 'items', __( 'Select between 1 and 500 dishes.', 'yatoon-menu-online-ordering' ) ); }
	$allowed = array( 'price', 'stock', 'hide', 'show', 'soldout', 'unlimited', 'move', 'duplicate', 'sort', 'delete' );
	if ( ! in_array( $action, $allowed, true ) ) {
		return new WP_Error( 'action', __( 'Choose a menu action.', 'yatoon-menu-online-ordering' ) ); }
	if ( 'price' === $action && ( ! is_scalar( $value ) || ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value < 0 || (float) $value > 999999 ) ) {
		return new WP_Error( 'price', __( 'Enter a valid price.', 'yatoon-menu-online-ordering' ) ); }
	if ( 'stock' === $action && ( ! is_scalar( $value ) || ! preg_match( '/^\d{1,7}$/D', (string) $value ) ) ) {
		return new WP_Error( 'stock', __( 'Enter zero or a positive stock quantity.', 'yatoon-menu-online-ordering' ) ); }
	if ( 'delete' === $action && 1 !== count( $ids ) ) {
		return new WP_Error( 'delete', __( 'Delete dishes one at a time.', 'yatoon-menu-online-ordering' ) ); }
	$inventory = yatoon_acquire_lock( 'checkout_inventory' );
	if ( is_wp_error( $inventory ) ) {
		return $inventory; }
	$categories = yatoon_acquire_lock( 'menu_categories' );
	if ( is_wp_error( $categories ) ) {
		yatoon_release_lock( $inventory );
		return $categories; }
	global $wpdb;
	$started   = false;
	$committed = false;
	try {
		if ( 'move' === $action && ! in_array( $value, array_column( yatoon_menu_categories(), 'name' ), true ) ) {
			return new WP_Error( 'category', __( 'The destination category changed. Choose it again.', 'yatoon-menu-online-ordering' ) ); }
		$rows = array();
		foreach ( $ids as $id ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_menu_items WHERE id=%d", $id ), ARRAY_A );
			if ( ! $row ) {
				return new WP_Error( 'changed', __( 'A selected dish was removed. Refresh the menu.', 'yatoon-menu-online-ordering' ) );
			}$rows[ $id ] = $row;}
		if ( $wpdb->query( 'START TRANSACTION' ) === false ) {
			return new WP_Error( 'save', __( 'Could not start saving.', 'yatoon-menu-online-ordering' ) );
		}$started = true;
		if ( 'sort' === $action ) {
			$all     = $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}yatoon_menu_items ORDER BY sort_order,id" );
			$replace = $ids;
			$sorted  = array();
			foreach ( $all as $id ) {
				$sorted[] = in_array( (int) $id, $ids, true ) ? array_shift( $replace ) : (int) $id;}
			foreach ( $sorted as $index => $id ) {
				if ( $wpdb->update( $wpdb->prefix . 'yatoon_menu_items', array( 'sort_order' => $index ), array( 'id' => $id ), array( '%d' ), array( '%d' ) ) === false ) {
					return new WP_Error( 'save', __( 'Could not save the new order.', 'yatoon-menu-online-ordering' ) );}
			}
		} else {
			foreach ( $rows as $id => $row ) {
				if ( 'delete' === $action ) {
					if ( $wpdb->delete( $wpdb->prefix . 'yatoon_menu_items', array( 'id' => $id ), array( '%d' ) ) === false ) {
						return new WP_Error( 'save', __( 'The dish could not be deleted.', 'yatoon-menu-online-ordering' ) );
					}continue;}
				if ( 'duplicate' === $action ) {
					unset( $row['id'] );
					$row['name']       = mb_substr( $row['name'] . ' (copy)', 0, 255 );
					$row['active']     = 0;
					$row['featured']   = 0;
					$row['created_at'] = current_time( 'mysql', true );
					// A copy starts hidden with no shared inventory commitment.
					if ( ! $wpdb->insert( $wpdb->prefix . 'yatoon_menu_items', $row ) ) {
						return new WP_Error( 'save', __( 'Could not duplicate this dish.', 'yatoon-menu-online-ordering' ) );}
					continue;
				}
				$data    = array();
				$formats = array();
				if ( 'price' === $action ) {
					$data    = array( 'price' => round( (float) $value, yatoon_currency_decimals() ) );
					$formats = array( '%f' );
				} elseif ( 'stock' === $action ) {
					$data    = array( 'stock_qty' => (int) $value );
					$formats = array( '%d' );
				} elseif ( 'hide' === $action || 'show' === $action ) {
					$data        = array( 'active' => 'show' === $action ? 1 : 0 );
						$formats = array( '%d' );
				} elseif ( 'soldout' === $action || 'unlimited' === $action ) {
					$data        = array( 'stock_qty' => 'soldout' === $action ? 0 : -1 );
						$formats = array( '%d' );
				} elseif ( 'move' === $action ) {
					$data                    = array( 'category' => $value );
									$formats = array( '%s' );}
				if ( $wpdb->update( $wpdb->prefix . 'yatoon_menu_items', $data, array( 'id' => $id ), $formats, array( '%d' ) ) === false ) {
					return new WP_Error( 'save', __( 'The dishes could not be updated. Nothing was saved.', 'yatoon-menu-online-ordering' ) );}
			}
		}
		if ( $wpdb->query( 'COMMIT' ) === false ) {
			return new WP_Error( 'save', __( 'Could not confirm the saved menu.', 'yatoon-menu-online-ordering' ) );
		}$committed = true;
        if(in_array($action,array('price','stock','hide','show','soldout','unlimited','move'),true)){$after=array();foreach($ids as$id){$after[$id]=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}yatoon_menu_items WHERE id=%d",$id),ARRAY_A);}yatoon_menu_record_undo($rows,$after);}
		if ( in_array( $action, array( 'price', 'stock', 'hide', 'show', 'soldout', 'unlimited', 'move' ), true ) ) {
			do_action( 'yatoon_menu_items_changed', $ids, $action );
		}
		return count( $ids );
	} finally {
		if ( $started && ! $committed ) {
			$wpdb->query( 'ROLLBACK' );
		}yatoon_release_lock( $categories );
		yatoon_release_lock( $inventory );}
}

add_action(
	'wp_ajax_yatoon_sort_menu',
	function () {
		check_ajax_referer( 'yatoon_admin_nonce', 'nonce' );
		$ids    = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array();
		$result = yatoon_menu_manager_change( 'sort', $ids );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}wp_send_json_success( 'Menu order saved.' );
	}
);

/**
 * Searchable text for one dish: names, description, category, tags and saved translations.
 *
 * @param object $item Dish row.
 * @return string Lower-case text.
 */
function yatoon_menu_manager_search_text( $item ) {
	$parts = array( (string) $item->name, (string) $item->description, (string) $item->category, str_replace( array( '-', '_', ',' ), ' ', (string) ( $item->tags ?? '' ) ), '#' . (int) $item->id );
	foreach ( (array) ( $item->translations ?? array() ) as $translation ) {
		if ( is_array( $translation ) ) {
			$parts[] = (string) ( $translation['name'] ?? '' );
			$parts[] = (string) ( $translation['description'] ?? '' );
			$parts[] = (string) ( $translation['category'] ?? '' );
		}
	}
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( implode( ' ', $parts ) ) : strtolower( implode( ' ', $parts ) );
}

/**
 * Whether a dish matches every word typed in the search box.
 *
 * @param object $item   Dish row.
 * @param string $search Search text.
 * @return bool
 */
function yatoon_menu_manager_matches( $item, $search ) {
	$haystack = yatoon_menu_manager_search_text( $item );
	$search   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search ) : strtolower( $search );
	foreach ( preg_split( '/\s+/u', trim( $search ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
		if ( false === strpos( $haystack, $word ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Render searchable menu maintenance with nonce-protected actions.
 *
 * @return void Validated result.
 */
function yatoon_admin_items_page() {
	if ( ! yatoon_menu_manager_allowed() ) {
		return;}
	$flash = get_transient( 'yatoon_menu_flash_' . get_current_user_id() );
	delete_transient( 'yatoon_menu_flash_' . get_current_user_id() );
	$notice = is_array( $flash ) ? ( $flash['notice'] ?? '' ) : '';

	$error = is_array( $flash ) ? ( $flash['error'] ?? '' ) : '';

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, sanitized menu filters.
	$search = sanitize_text_field( wp_unslash( $_GET['menu_search'] ?? '' ) );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, sanitized menu filters.
	$category = sanitize_text_field( wp_unslash( $_GET['category'] ?? '' ) );

	$items = yatoon_get_all_items();
	$items = array_filter(
		$items,
		static function ( $item ) use ( $search, $category ) {
			return( '' === $category || $item->category === $category ) && ( '' === $search || yatoon_menu_manager_matches( $item, $search ) );
		}
	);
	?>
	<div class="wrap yatoon-wrap yatoon-experience-admin"><h1><?php esc_html_e( 'Menu', 'yatoon-menu-online-ordering' ); ?></h1><div class="yatoon-manager-heading"><p><?php esc_html_e('Manage prices, stock and menu listings.','yatoon-menu-online-ordering'); ?></p><a class="button button-primary button-large" href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu-add' ) ); ?>"><?php esc_html_e( '+ Add dish', 'yatoon-menu-online-ordering' ); ?></a></div>
<?php yatoon_workflow_menu_tabs(); ?><p class="description yatoon-menu-status-help"><?php esc_html_e('Listed dishes appear on the menu. Unlisted dishes cannot be seen or ordered. Sold-out dishes stay visible but cannot be ordered. Unlisting a category preserves individual dish listings.','yatoon-menu-online-ordering'); ?></p>
	<?php
	if ( $notice || $error ) :
		?>
		<div class="notice <?php echo $error ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( $error ? $error : $notice ); ?></p></div><?php endif; ?>
	<form class="yatoon-menu-filters" method="get"><input type="hidden" name="page" value="yatoon-menu-items"><label><span class="screen-reader-text"><?php esc_html_e( 'Find dishes', 'yatoon-menu-online-ordering' ); ?></span><input type="search" name="menu_search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search dishes, categories, tags…', 'yatoon-menu-online-ordering' ); ?>" autocomplete="off" data-yatoon-live-search></label><label><span class="screen-reader-text"><?php esc_html_e( 'Filter category', 'yatoon-menu-online-ordering' ); ?></span><select name="category"><option value=""><?php esc_html_e( 'All categories', 'yatoon-menu-online-ordering' ); ?></option>
	<?php
	foreach ( yatoon_menu_categories()as $cat ) :
		?>
		<option value="<?php echo esc_attr( $cat['name'] ); ?>" <?php selected( $category, $cat['name'] ); ?>><?php echo esc_html( $cat['name'] ); ?></option><?php endforeach; ?></select></label><button class="button"><?php esc_html_e( 'Filter', 'yatoon-menu-online-ordering' ); ?></button><span class="yatoon-menu-count" data-total="<?php echo (int) count( $items ); ?>" data-label="<?php echo esc_attr__( 'dishes', 'yatoon-menu-online-ordering' ); ?>"><?php echo (int) count( $items ); ?> <?php esc_html_e( 'dishes', 'yatoon-menu-online-ordering' ); ?></span></form>
	<form method="post" class="yatoon-menu-bulk" id="yatoon-menu-bulk"><?php wp_nonce_field( 'yatoon_menu_manager' ); ?><div class="yatoon-bulk-actions"><label><span class="screen-reader-text"><?php esc_html_e( 'Bulk action', 'yatoon-menu-online-ordering' ); ?></span><select name="menu_action" required><option value=""><?php esc_html_e( 'With selected…', 'yatoon-menu-online-ordering' ); ?></option><option value="show"><?php esc_html_e('List on menu','yatoon-menu-online-ordering'); ?></option><option value="hide"><?php esc_html_e('Unlist from menu','yatoon-menu-online-ordering'); ?></option><option value="soldout"><?php esc_html_e('Disable ordering (mark sold out)','yatoon-menu-online-ordering'); ?></option><option value="unlimited"><?php esc_html_e('Set unlimited stock','yatoon-menu-online-ordering'); ?></option><option value="move"><?php esc_html_e( 'Move category', 'yatoon-menu-online-ordering' ); ?></option></select></label><label class="yatoon-bulk-category"><span class="screen-reader-text"><?php esc_html_e( 'Destination category', 'yatoon-menu-online-ordering' ); ?></span><select name="value">
	<?php
	foreach ( yatoon_menu_categories()as $cat ) :
		?>
		<option value="<?php echo esc_attr( $cat['name'] ); ?>"><?php echo esc_html( $cat['name'] ); ?></option><?php endforeach; ?></select></label><button class="button"><?php esc_html_e( 'Apply', 'yatoon-menu-online-ordering' ); ?></button><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-tools')); ?>"><?php esc_html_e('Templates, import & undo','yatoon-menu-online-ordering'); ?></a><span class="yatoon-sort-status" aria-live="polite"><?php esc_html_e( 'Drag dishes or use the move buttons to reorder.', 'yatoon-menu-online-ordering' ); ?></span></div></form>
	<div class="yatoon-menu-manager-list" role="list">
	<?php
	foreach ( $items as $item ) :
		?>
		<article class="yatoon-manager-item" data-menu-id="<?php echo (int) $item->id; ?>" data-search="<?php echo esc_attr( yatoon_menu_manager_search_text( $item ) ); ?>" role="listitem"><div class="yatoon-manager-select"><input type="checkbox" name="ids[]" value="<?php echo (int) $item->id; ?>" form="yatoon-menu-bulk" aria-label="<?php echo esc_attr( 'Select ' . $item->name ); ?>"><button class="yatoon-menu-drag" type="button" aria-label="<?php echo esc_attr( 'Drag ' . $item->name ); ?>" title="<?php esc_attr_e( 'Drag to reorder', 'yatoon-menu-online-ordering' ); ?>">⠿</button></div><div class="yatoon-manager-photo">
		<?php
		if ( $item->image_url ) :
			?>
		<img src="<?php echo esc_url( $item->image_url ); ?>" alt="" width="72" height="72" loading="lazy">
			<?php
else :
	?>
<span aria-hidden="true">☷</span><?php endif; ?></div><div class="yatoon-manager-info"><h2><a href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu-add&item_id=' . (int) $item->id ) ); ?>"><?php echo esc_html( $item->name ); ?></a></h2><p><?php echo esc_html( $item->category ? $item->category : 'Uncategorized' ); ?></p><span class="yatoon-stock-label"><?php echo 0 === (int) $item->stock_qty ? 'Sold out' : ( (int) $item->stock_qty < 0 ? 'Unlimited stock' : esc_html( $item->stock_qty . ' in stock' ) ); ?></span> · <span><?php echo !(int)$item->active ? esc_html__('Unlisted individually','yatoon-menu-online-ordering') : (yatoon_menu_category_is_hidden($item->category) ? esc_html__('Unlisted by category','yatoon-menu-online-ordering') : esc_html__('Visible','yatoon-menu-online-ordering')); ?></span></div>
	<form method="post" class="yatoon-quick-price"><?php wp_nonce_field( 'yatoon_menu_manager' ); ?><input type="hidden" name="menu_action" value="price"><input type="hidden" name="item_id" value="<?php echo (int) $item->id; ?>"><label><span><?php echo esc_html( yatoon_currency_code() ); ?></span><input name="value" type="number" min="0" max="999999" step="<?php echo esc_attr( pow( 10, -yatoon_currency_decimals() ) ); ?>" value="<?php echo esc_attr( $item->price ); ?>" aria-label="<?php echo esc_attr( 'Price for ' . $item->name ); ?>" required></label><button class="button"><?php esc_html_e( 'Save price', 'yatoon-menu-online-ordering' ); ?></button></form>
	<div class="yatoon-manager-actions"><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu-add&item_id=' . (int) $item->id ) ); ?>"><?php esc_html_e( 'Edit', 'yatoon-menu-online-ordering' ); ?></a><form method="post">
	    <?php wp_nonce_field( 'yatoon_menu_manager' ); ?><input type="hidden" name="item_id" value="<?php echo (int) $item->id; ?>"><button name="menu_action" value="<?php echo 0 === (int) $item->stock_qty ? 'unlimited' : 'soldout'; ?>" class="button"><?php echo 0 === (int) $item->stock_qty ? 'Unlimited stock' : 'Sold out'; ?></button>
	    </form>
	    <details class="yatoon-row-more"><summary class="button"><?php esc_html_e( 'More', 'yatoon-menu-online-ordering' ); ?></summary>
	    <div class="yatoon-row-more-panel">
	    <form method="post">
	    <?php wp_nonce_field( 'yatoon_menu_manager' ); ?><input type="hidden" name="item_id" value="<?php echo (int) $item->id; ?>"><button name="menu_action" value="<?php echo (int) $item->active ? 'hide' : 'show'; ?>" class="button"><?php echo (int) $item->active ? esc_html__('Unlist from menu','yatoon-menu-online-ordering') : esc_html__('List on menu','yatoon-menu-online-ordering'); ?></button>
	    <button name="menu_action" value="duplicate" class="button"><?php esc_html_e( 'Duplicate', 'yatoon-menu-online-ordering' ); ?></button>
	    <button name="menu_action" value="delete" class="button yatoon-menu-delete"><?php esc_html_e( 'Delete', 'yatoon-menu-online-ordering' ); ?></button>
	    </form>
	    <div class="yatoon-move-buttons">
	    <button class="button" type="button" data-move="-1" aria-label="<?php echo esc_attr( 'Move ' . $item->name . ' up' ); ?>">↑</button>
	    <button class="button" type="button" data-move="1" aria-label="<?php echo esc_attr( 'Move ' . $item->name . ' down' ); ?>">↓</button>
	    </div>
	    </div>
	    </details>
	    </div></article><?php endforeach; ?>
	<?php
	?>
		<div class="yatoon-card yatoon-menu-nomatch"<?php echo $items ? ' hidden' : ''; ?>><h2><?php esc_html_e( 'No dishes found', 'yatoon-menu-online-ordering' ); ?></h2><p><?php esc_html_e( 'Add a dish or try a different search or category.', 'yatoon-menu-online-ordering' ); ?></p></div></div></div>
	<?php
}

add_action(
	'admin_init',
	function () {
		if ( 'yatoon-menu-items' !== sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) || ! isset( $_POST['menu_action'] ) ) {
			return;
		}
		if ( ! yatoon_menu_manager_allowed() ) {
			wp_die( esc_html__( 'You cannot edit this menu.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) );}
		check_admin_referer( 'yatoon_menu_manager' );
		$action = sanitize_key( wp_unslash( $_POST['menu_action'] ) );
		$ids    = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array( absint( $_POST['item_id'] ?? 0 ) );
		$value  = sanitize_text_field( wp_unslash( $_POST['value'] ?? '' ) );
		$result = yatoon_menu_manager_change( $action, $ids, $value );
		$flash  = is_wp_error( $result ) ? array( 'error' => $result->get_error_message() ) : array( 'notice' => 'duplicate' === $action ? 'Dish copied as hidden. Edit it before publishing.' : 'Menu changes saved.' );
		set_transient( 'yatoon_menu_flash_' . get_current_user_id(), $flash, 60 );
		$url = add_query_arg(
			array(
				'page'        => 'yatoon-menu-items',
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, sanitized menu filters.
				'menu_search' => sanitize_text_field( wp_unslash( $_GET['menu_search'] ?? '' ) ),
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, sanitized menu filters.
				'category'    => sanitize_text_field( wp_unslash( $_GET['category'] ?? '' ) ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}
);
