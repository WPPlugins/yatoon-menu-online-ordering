<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin stores orders, reservations and jobs in its own tables; they must be read and written live, so object caching would serve stale data.
/** Explicit modifier reuse, bounded import previews, and guarded menu undo.
 * @package Yatoon_Menu
 */
defined( 'ABSPATH' ) || exit;

/** Validate group data before it can be copied to another dish. */
function yatoon_menu_template_groups( $raw ) {
    if ( ! is_array( $raw ) || ! $raw || count( $raw ) > 20 ) { return new WP_Error( 'groups', __( 'Add between 1 and 20 option groups.', 'yatoon-menu-online-ordering' ) ); }
    $result = array(); $names = array();
    foreach ( $raw as $group ) {
        $name = is_array( $group ) ? sanitize_text_field( $group['name'] ?? '' ) : '';
        $options = $group['options'] ?? array();
        if ( ! $name || mb_strlen( $name ) > 100 || isset( $names[ mb_strtolower( $name ) ] ) || ! is_array( $options ) || ! $options || count( $options ) > 50 ) { return new WP_Error( 'groups', __( 'Use unique group names and 1 to 50 options in each group.', 'yatoon-menu-online-ordering' ) ); }
        $names[ mb_strtolower( $name ) ] = true; $clean = array(); $labels = array();
        foreach ( $options as $option ) {
            $label = is_array( $option ) ? sanitize_text_field( $option['name'] ?? '' ) : '';
            $price = $option['price'] ?? 0;
            if ( ! $label || mb_strlen( $label ) > 100 || isset( $labels[ mb_strtolower( $label ) ] ) || ! is_scalar( $price ) || ! is_numeric( $price ) || ! is_finite( (float) $price ) || $price < 0 || $price > 999999 ) { return new WP_Error( 'options', __( 'Each option needs a unique name and a valid non-negative price.', 'yatoon-menu-online-ordering' ) ); }
            $labels[ mb_strtolower( $label ) ] = true;
            $clean[] = array( 'name' => $label, 'price' => yatoon_money_round( $price ) );
        }
        $max = max( 1, min( count( $clean ), (int) ( $group['max'] ?? 1 ) ) );
        $result[] = array( 'name' => $name, 'required' => ! empty( $group['required'] ), 'max' => $max, 'options' => $clean );
    }
    return $result;
}

/** Undo stores only changed columns, so unrelated menu edits and sold stock are never restored. */
function yatoon_menu_record_undo( $before, $after, $created = array() ) {
    $changes = array();
    foreach ( $after as $id => $row ) {
        if ( in_array( (int) $id, $created, true ) ) { $changes[ $id ] = array( 'before' => null, 'after' => $row ); continue; }
        $old = array(); $new = array();
        foreach ( $row as $column => $value ) {
            if ( 'id' !== $column && array_key_exists( $column, $before[ $id ] ) && (string) $value !== (string) $before[ $id ][ $column ] ) { $old[ $column ] = $before[ $id ][ $column ]; $new[ $column ] = $value; }
        }
        if ( $new ) { $changes[ $id ] = array( 'before' => $old, 'after' => $new ); }
    }
    if ( ! $changes ) { return; }
    set_transient( 'yatoon_menu_undo_' . get_current_user_id(), array( 'changes' => $changes, 'at' => time(), 'token' => wp_generate_password( 32, false, false ) ), HOUR_IN_SECONDS );
}

function yatoon_menu_undo( $token ) {
    if ( ! yatoon_menu_manager_allowed() ) { return new WP_Error( 'forbidden', __( 'You cannot undo menu changes.', 'yatoon-menu-online-ordering' ) ); }
    $snapshot = get_transient( 'yatoon_menu_undo_' . get_current_user_id() );
    if ( ! is_array( $snapshot ) || ! hash_equals( $snapshot['token'], $token ) ) { return new WP_Error( 'expired', __( 'This undo has expired or was replaced by a newer menu action.', 'yatoon-menu-online-ordering' ) ); }
    $inventory = yatoon_acquire_lock( 'checkout_inventory' ); if ( is_wp_error( $inventory ) ) { return $inventory; }
    $categories = yatoon_acquire_lock( 'menu_categories' ); if ( is_wp_error( $categories ) ) { yatoon_release_lock( $inventory ); return $categories; }
    global $wpdb; $committed = false;
    try {
        $protected = array();
        foreach ( $snapshot['changes'] as $id => $change ) {
            $current = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_menu_items WHERE id=%d", $id ), ARRAY_A );
            if ( ! $current ) { return new WP_Error( 'changed', __( 'A dish was removed after this action. Nothing was undone.', 'yatoon-menu-online-ordering' ) ); }
            foreach ( $change['after'] as $key => $value ) { if ( (string) $value !== (string) ( $current[ $key ] ?? null ) ) { return new WP_Error( 'changed', __( 'A dish changed after this action. Nothing was undone; review it manually.', 'yatoon-menu-online-ordering' ) ); } }
            if ( null === $change['before'] || isset( $change['after']['stock_qty'] ) ) { $protected[] = (int) $id; }
        }
        if ( $protected ) {
            $orders = $wpdb->get_col( $wpdb->prepare( "SELECT items_json FROM {$wpdb->prefix}yatoon_orders WHERE created_at>=%s", gmdate( 'Y-m-d H:i:s', $snapshot['at'] - 1 ) ) );
            foreach ( $orders as $json ) { foreach ( (array) json_decode( $json, true ) as $item ) { if ( in_array( (int) ( $item['id'] ?? 0 ), $protected, true ) ) { return new WP_Error( 'ordered', __( 'A customer ordered an affected dish. Undo is blocked to preserve stock and order history.', 'yatoon-menu-online-ordering' ) ); } } }
        }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'save', __( 'Could not start undo.', 'yatoon-menu-online-ordering' ) ); }
        foreach ( $snapshot['changes'] as $id => $change ) {
            $ok = null === $change['before'] ? $wpdb->delete( $wpdb->prefix . 'yatoon_menu_items', array( 'id' => $id ) ) : $wpdb->update( $wpdb->prefix . 'yatoon_menu_items', $change['before'], array( 'id' => $id ) );
            if ( false === $ok ) { return new WP_Error( 'save', __( 'Undo could not be saved. Nothing was undone.', 'yatoon-menu-online-ordering' ) ); }
        }
        if ( false === $wpdb->query( 'COMMIT' ) ) { return new WP_Error( 'save', __( 'Could not confirm undo.', 'yatoon-menu-online-ordering' ) ); }
        $committed = true; delete_transient( 'yatoon_menu_undo_' . get_current_user_id() ); yatoon_menu_category_cache_clear();
        return true;
    } finally { if ( ! $committed ) { $wpdb->query( 'ROLLBACK' ); } yatoon_release_lock( $categories ); yatoon_release_lock( $inventory ); }
}

/** Snapshot copies, rather than live links, make each synchronization explicit. */
function yatoon_menu_apply_template( $ids, $groups, $mode = 'append' ) {
    if ( ! yatoon_menu_manager_allowed() ) { return new WP_Error( 'forbidden', __( 'You cannot edit the menu.', 'yatoon-menu-online-ordering' ) ); }
    $groups = yatoon_menu_template_groups( $groups ); if ( is_wp_error( $groups ) ) { return $groups; }
    $ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
    if ( ! $ids || count( $ids ) > 500 || ! in_array( $mode, array( 'append', 'matching', 'replace' ), true ) ) { return new WP_Error( 'selection', __( 'Choose dishes and a synchronization mode.', 'yatoon-menu-online-ordering' ) ); }
    $lock = yatoon_acquire_lock( 'checkout_inventory' ); if ( is_wp_error( $lock ) ) { return $lock; }
    global $wpdb; $committed = false; $before = array(); $after = array();
    try {
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'save', __( 'Could not start saving.', 'yatoon-menu-online-ordering' ) ); }
        foreach ( $ids as $id ) {
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_menu_items WHERE id=%d", $id ), ARRAY_A );
            if ( ! $row ) { return new WP_Error( 'changed', __( 'A selected dish was removed. Nothing was saved.', 'yatoon-menu-online-ordering' ) ); }
            $next = 'replace' === $mode ? array() : (array) json_decode( $row['modifiers_json'], true );
            foreach ( $groups as $group ) {
                $found = null;
                foreach ( $next as $i => $existing ) { if ( mb_strtolower( $existing['name'] ) === mb_strtolower( $group['name'] ) ) { $found = $i; break; } }
                if ( null !== $found && 'append' === $mode ) { return new WP_Error( 'conflict', __( 'An option group with this name already exists on a selected dish. Choose update matching groups or rename it.', 'yatoon-menu-online-ordering' ) ); }
                if ( null === $found ) { $next[] = $group; } else { $next[ $found ] = $group; }
            }
            $next = yatoon_menu_template_groups( $next ); if ( is_wp_error( $next ) ) { return $next; }
            $before[ $id ] = $row; $row['modifiers_json'] = wp_json_encode( $next ); $after[ $id ] = $row;
            if ( false === $wpdb->update( $wpdb->prefix . 'yatoon_menu_items', array( 'modifiers_json' => $row['modifiers_json'] ), array( 'id' => $id ) ) ) { return new WP_Error( 'save', __( 'Option groups could not be saved.', 'yatoon-menu-online-ordering' ) ); }
        }
        if ( false === $wpdb->query( 'COMMIT' ) ) { return new WP_Error( 'save', __( 'Could not confirm the saved options.', 'yatoon-menu-online-ordering' ) ); }
        $committed = true; yatoon_menu_record_undo( $before, $after ); return count( $ids );
    } finally { if ( ! $committed ) { $wpdb->query( 'ROLLBACK' ); } yatoon_release_lock( $lock ); }
}

function yatoon_menu_import_fields() {
    return array( 'name' => __( 'Dish name', 'yatoon-menu-online-ordering' ), 'price' => __( 'Price', 'yatoon-menu-online-ordering' ), 'category' => __( 'Category', 'yatoon-menu-online-ordering' ), 'description' => __( 'Description', 'yatoon-menu-online-ordering' ), 'image_url' => __( 'Image URL', 'yatoon-menu-online-ordering' ), 'stock_qty' => __( 'Stock (-1 = unlimited)', 'yatoon-menu-online-ordering' ), 'max_per_order' => __( 'Maximum per order', 'yatoon-menu-online-ordering' ) );
}

/** CSV is parsed into a private, expiring preview; no data is written to the menu here. */
function yatoon_menu_parse_csv( $content, $delimiter = ',' ) {
    if ( ! is_string( $content ) || strlen( $content ) > 1048576 || ! in_array( $delimiter, array( ',', ';', "\t" ), true ) ) { return new WP_Error( 'file', __( 'Use a UTF-8 CSV no larger than 1 MB.', 'yatoon-menu-online-ordering' ) ); }
    if ( ! mb_check_encoding( $content, 'UTF-8' ) ) { return new WP_Error( 'encoding', __( 'Save this CSV as UTF-8 before uploading.', 'yatoon-menu-online-ordering' ) ); }
    $stream = new SplTempFileObject( 2097152 ); $stream->fwrite( preg_replace( '/^\xEF\xBB\xBF/', '', $content ) ); $stream->rewind();
    $stream->setCsvControl( $delimiter, '"', '' );
    $header = $stream->fgetcsv(); $rows = array();
    if ( ! is_array( $header ) || array( null ) === $header || count( $header ) > 30 ) { return new WP_Error( 'header', __( 'The CSV needs a header row with up to 30 columns.', 'yatoon-menu-online-ordering' ) ); }
    while ( ! $stream->eof() ) {
        $row = $stream->fgetcsv();
        if ( ! is_array( $row ) || array( null ) === $row ) { continue; }
        if ( count( $rows ) >= 500 || count( $row ) !== count( $header ) ) { return new WP_Error( 'rows', __( 'Use up to 500 rows with the same columns as the header.', 'yatoon-menu-online-ordering' ) ); }
        $rows[] = $row;
    }
    if ( ! $rows ) { return new WP_Error( 'empty', __( 'No dishes were found in this file.', 'yatoon-menu-online-ordering' ) ); }
    return array( 'header' => array_map( 'sanitize_text_field', $header ), 'rows' => $rows );
}

function yatoon_menu_import_preview( $csv, $mapping ) {
    $allowed = yatoon_menu_import_fields(); $used = array(); $rows = array(); $errors = array();
    foreach ( $mapping as $index => $key ) {
        if ( '' === $key ) { continue; }
        if ( ! isset( $allowed[ $key ] ) || isset( $used[ $key ] ) || ! isset( $csv['header'][ $index ] ) ) { return new WP_Error( 'mapping', __( 'Map each menu field to one column only.', 'yatoon-menu-online-ordering' ) ); }
        $used[ $key ] = (int) $index;
    }
    if ( ! isset( $used['name'], $used['price'] ) ) { return new WP_Error( 'mapping', __( 'Map the dish name and price columns first.', 'yatoon-menu-online-ordering' ) ); }
    foreach ( $csv['rows'] as $number => $raw ) {
        $row = array( 'name' => '', 'price' => '', 'category' => 'Uncategorized', 'description' => '', 'image_url' => '', 'stock_qty' => -1, 'max_per_order' => 10 );
        foreach ( $used as $key => $index ) { $row[ $key ] = trim( $raw[ $index ] ); }
        $row['name'] = sanitize_text_field( $row['name'] );
        $row['description'] = sanitize_textarea_field( $row['description'] );
        $category = yatoon_menu_category_name( $row['category'] ?: 'Uncategorized' );
        if ( ! $row['name'] || mb_strlen( $row['name'] ) > 255 || ! preg_match( '/^\d+(?:\.\d{1,2})?$/D', (string) $row['price'] ) || (float) $row['price'] > 999999 || is_wp_error( $category ) || strlen( $row['description'] ) > 10000 || ! preg_match( '/^(?:-1|\d{1,7})$/D', (string) $row['stock_qty'] ) || ! ctype_digit( (string) $row['max_per_order'] ) || $row['max_per_order'] < 1 || $row['max_per_order'] > 1000 || ( $row['image_url'] && ! wp_http_validate_url( $row['image_url'] ) ) ) {
            $errors[] = sprintf( /* translators: %d: CSV row number. */ __( 'Row %d: check name, numeric price (decimal point), category, stock, maximum quantity and image URL.', 'yatoon-menu-online-ordering' ), $number + 2 ); continue;
        }
        $row['category'] = $category; $row['price'] = yatoon_money_round( $row['price'] ); $row['stock_qty'] = (int) $row['stock_qty']; $row['max_per_order'] = (int) $row['max_per_order']; $row['image_url'] = esc_url_raw( $row['image_url'] ); $rows[] = $row;
    }
    return array( 'rows' => $rows, 'errors' => $errors );
}

/** Import appends dishes as hidden. It cannot overwrite an existing dish or historic order. */
function yatoon_menu_import_commit( $preview ) {
    if ( ! yatoon_menu_manager_allowed() || ! is_array( $preview ) || ! empty( $preview['errors'] ) || empty( $preview['rows'] ) || count( $preview['rows'] ) > 500 ) { return new WP_Error( 'preview', __( 'Fix the preview errors before importing.', 'yatoon-menu-online-ordering' ) ); }
    $inventory = yatoon_acquire_lock( 'checkout_inventory' ); if ( is_wp_error( $inventory ) ) { return $inventory; }
    $lock = yatoon_acquire_lock( 'menu_categories' ); if ( is_wp_error( $lock ) ) { yatoon_release_lock( $inventory ); return $lock; }
    global $wpdb; $committed = false; $after = array(); $created = array();
    try {
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'save', __( 'Could not start importing.', 'yatoon-menu-online-ordering' ) ); }
        $categories = array_column( yatoon_menu_categories(), 'name' );
        $order = (int) $wpdb->get_var( "SELECT MAX(sort_order) FROM {$wpdb->prefix}yatoon_menu_items" );
        foreach ( $preview['rows'] as $row ) {
            $row = array_merge( $row, array( 'active' => 0, 'featured' => 0, 'sort_order' => ++$order, 'modifiers_json' => '[]', 'availability_json' => '{}', 'tags' => '', 'location_keys' => '', 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
            if ( ! $wpdb->insert( $wpdb->prefix . 'yatoon_menu_items', $row ) ) { return new WP_Error( 'save', __( 'Import failed. No dishes were added.', 'yatoon-menu-online-ordering' ) ); }
            $id = (int) $wpdb->insert_id; $created[] = $id; $categories[] = $row['category'];
            $after[ $id ] = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_menu_items WHERE id=%d", $id ), ARRAY_A );
        }
        if ( ! yatoon_menu_store_categories( $categories ) || false === $wpdb->query( 'COMMIT' ) ) { return new WP_Error( 'save', __( 'Could not confirm the import.', 'yatoon-menu-online-ordering' ) ); }
        $committed = true; yatoon_menu_record_undo( array(), $after, $created ); return count( $created );
    } finally { if ( ! $committed ) { $wpdb->query( 'ROLLBACK' ); yatoon_menu_category_cache_clear(); } yatoon_release_lock( $lock ); yatoon_release_lock( $inventory ); }
}

add_action( 'admin_post_yatoon_export_menu', function () {
    if ( ! yatoon_menu_manager_allowed() ) { wp_die( esc_html__( 'You cannot export the menu.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) ); }
    check_admin_referer( 'yatoon_export_menu' );
    $format = sanitize_key( wp_unslash( $_GET['format'] ?? 'csv' ) );
    $items = yatoon_get_all_items(); nocache_headers();
    if ( 'json' === $format ) {
        header( 'Content-Type: application/json; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="yatoon-menu-backup.json"' );
        $rows = array(); foreach ( $items as $item ) { $rows[] = array_intersect_key( (array) $item, array_flip( array( 'id', 'name', 'description', 'price', 'category', 'image_url', 'sort_order', 'active', 'featured', 'modifiers_json', 'availability_json', 'stock_qty', 'max_per_order', 'tags', 'location_keys' ) ) ); }
        echo wp_json_encode( array( 'format' => 'yatoon-menu-backup-v1', 'currency' => yatoon_currency_code(), 'exported_at' => gmdate( 'c' ), 'dishes' => $rows, 'categories' => array_column( yatoon_menu_categories(), 'name' ), 'modifier_templates' => get_option( 'yatoon_menu_modifier_templates', array() ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
    } else {
        header( 'Content-Type: text/csv; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="yatoon-menu.csv"' );
        $out = new SplTempFileObject( 4194304 ); $fields = array_keys( yatoon_menu_import_fields() ); $out->fputcsv( $fields, ',', '"', '' );
        foreach ( $items as $item ) { $row = array(); foreach ( $fields as $field ) { $row[] = 'stock_qty' === $field ? (string) (int) $item->$field : yatoon_csv_safe( $item->$field ); } $out->fputcsv( $row, ',', '"', '' ); }
        $out->rewind(); $csv = "\xEF\xBB\xBF"; while ( ! $out->eof() ) { $csv .= $out->fgets(); }
        echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text CSV download; every cell passes through yatoon_csv_safe().
    }
    exit;
} );

add_action( 'admin_menu', function () {
    $capability = current_user_can( 'manage_options' ) ? 'manage_options' : 'yatoon_manage_menu';
    add_submenu_page( current_user_can( 'manage_options' ) ? 'yatoon-menu' : 'yatoon-menu-items', __( 'Templates & import', 'yatoon-menu-online-ordering' ), __( 'Templates & import', 'yatoon-menu-online-ordering' ), $capability, 'yatoon-menu-tools', 'yatoon_menu_tools_page' );
}, 35 );

function yatoon_menu_tools_page() {
    if ( ! yatoon_menu_manager_allowed() ) { return; }
    if ( current_user_can( 'manage_options' ) ) { echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=yatoon-menu-migration' ) ) . '">' . esc_html__( 'Import from another system / historical data', 'yatoon-menu-online-ordering' ) . '</a></p>'; }
    $message = ''; $error = ''; $templates = get_option( 'yatoon_menu_modifier_templates', array() ); $user_key = 'yatoon_import_' . get_current_user_id();
    if ( isset( $_POST['menu_tools_action'] ) ) {
        check_admin_referer( 'yatoon_menu_tools' );
        $action = sanitize_key( wp_unslash( $_POST['menu_tools_action'] ) ); $result = true;
        if ( 'save_template' === $action ) {
            $name = sanitize_text_field( wp_unslash( $_POST['template_name'] ?? '' ) );
            $raw = wp_unslash( $_POST['item_modifiers_json'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and every field is sanitized by yatoon_menu_template_groups().
            $result = is_string( $raw ) && strlen( $raw ) <= 65535 ? yatoon_menu_template_groups( json_decode( $raw, true ) ) : new WP_Error( 'groups', __( 'The option template is too large.', 'yatoon-menu-online-ordering' ) );
            $id = sanitize_key( wp_unslash( $_POST['template_id'] ?? '' ) );
            if ( ! $name || mb_strlen( $name ) > 100 || ( count( $templates ) >= 100 && ! isset( $templates[ $id ] ) ) ) { $result = new WP_Error( 'name', __( 'Use a template name up to 100 characters and keep up to 100 templates.', 'yatoon-menu-online-ordering' ) ); }
            if ( ! is_wp_error( $result ) ) { if ( ! isset( $templates[ $id ] ) ) { $id = sanitize_key( wp_generate_uuid4() ); } $templates[ $id ] = array( 'name' => $name, 'groups' => $result ); update_option( 'yatoon_menu_modifier_templates', $templates, false ); }
        } elseif ( 'delete_template' === $action ) {
            unset( $templates[ sanitize_key( wp_unslash( $_POST['template_id'] ?? '' ) ) ] ); update_option( 'yatoon_menu_modifier_templates', $templates, false );
        } elseif ( 'apply_template' === $action ) {
            $id = sanitize_key( wp_unslash( $_POST['template_id'] ?? '' ) );
            $result = isset( $templates[ $id ] ) ? yatoon_menu_apply_template( array_map( 'absint', (array) wp_unslash( $_POST['dish_ids'] ?? array() ) ), $templates[ $id ]['groups'], sanitize_key( wp_unslash( $_POST['sync_mode'] ?? '' ) ) ) : new WP_Error( 'template', __( 'Choose an existing template.', 'yatoon-menu-online-ordering' ) );
        } elseif ( 'undo' === $action ) {
            $result = yatoon_menu_undo( sanitize_text_field( wp_unslash( $_POST['undo_token'] ?? '' ) ) );
        } elseif ( 'upload' === $action ) {
            $file = $_FILES['menu_csv'] ?? array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below with is_uploaded_file(), size and error checks; only the contents are used.
            if ( ! isset( $file['tmp_name'], $file['size'], $file['error'] ) || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 1048576 || ! is_uploaded_file( $file['tmp_name'] ) ) { $result = new WP_Error( 'upload', __( 'Choose a CSV file no larger than 1 MB.', 'yatoon-menu-online-ordering' ) ); }
            else { $delimiter = sanitize_text_field( wp_unslash( $_POST['csv_delimiter'] ?? ',' ) ); $result = yatoon_menu_parse_csv( file_get_contents( $file['tmp_name'] ), 'tab' === $delimiter ? "\t" : $delimiter ); if ( ! is_wp_error( $result ) ) { set_transient( $user_key, array( 'csv' => $result, 'token' => wp_generate_password( 32, false, false ) ), HOUR_IN_SECONDS ); } }
        } elseif ( 'preview' === $action || 'commit' === $action ) {
            $draft = get_transient( $user_key ); $token = sanitize_text_field( wp_unslash( $_POST['import_token'] ?? '' ) );
            if ( ! $draft || ! hash_equals( $draft['token'], $token ) ) { $result = new WP_Error( 'expired', __( 'The import preview expired. Upload the file again.', 'yatoon-menu-online-ordering' ) ); }
            elseif ( 'preview' === $action ) { $mapping = array_map( 'sanitize_key', (array) wp_unslash( $_POST['mapping'] ?? array() ) ); $result = yatoon_menu_import_preview( $draft['csv'], $mapping ); if ( ! is_wp_error( $result ) ) { $draft['preview'] = $result; $draft['mapping'] = $mapping; set_transient( $user_key, $draft, HOUR_IN_SECONDS ); } }
            else { $import_lock = yatoon_acquire_lock( 'menu_import|' . get_current_user_id() ); if ( is_wp_error( $import_lock ) ) { $result = $import_lock; } else { try { $latest = get_transient( $user_key ); if ( ! $latest || ! hash_equals( $latest['token'], $token ) || empty( $_POST['confirm_import'] ) ) { $result = new WP_Error( 'confirm', __( 'Review and confirm this import first.', 'yatoon-menu-online-ordering' ) ); } else { $result = yatoon_menu_import_commit( $latest['preview'] ?? array() ); if ( ! is_wp_error( $result ) ) { delete_transient( $user_key ); } } } finally { yatoon_release_lock( $import_lock ); } } }
        }
        if ( is_wp_error( $result ) ) { $error = $result->get_error_message(); } else { $message = 'commit' === $action ? __( 'Dishes imported as hidden. Review them in Menu before showing them to customers.', 'yatoon-menu-online-ordering' ) : __( 'Menu tools updated. Templates are only copied to the dishes you explicitly select.', 'yatoon-menu-online-ordering' ); }
    }
    $templates = get_option( 'yatoon_menu_modifier_templates', array() );
    $edit_id = sanitize_key( wp_unslash( $_GET['template'] ?? '' ) ); $edit = $templates[ $edit_id ] ?? array( 'name' => '', 'groups' => array() );
    ?><div class="wrap yatoon-wrap yatoon-experience-admin"><h1><?php esc_html_e( 'Templates & import', 'yatoon-menu-online-ordering' ); ?></h1><?php yatoon_workflow_menu_tabs(); ?><?php if ( $message || $error ) : ?><div class="notice <?php echo $error ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( $error ?: $message ); ?></p></div><?php endif; ?>
    <?php $undo = get_transient( 'yatoon_menu_undo_' . get_current_user_id() ); if ( $undo ) : ?><div class="yatoon-card"><h2><?php esc_html_e( 'Undo the latest supported menu action', 'yatoon-menu-online-ordering' ); ?></h2><p><?php esc_html_e( 'Available for one hour. Undo checks for later edits and orders before restoring changed fields. Sort and deletion actions are excluded.', 'yatoon-menu-online-ordering' ); ?></p><form method="post"><?php wp_nonce_field( 'yatoon_menu_tools' ); ?><input type="hidden" name="undo_token" value="<?php echo esc_attr( $undo['token'] ); ?>"><button class="button" name="menu_tools_action" value="undo"><?php esc_html_e( 'Undo latest menu action', 'yatoon-menu-online-ordering' ); ?></button></form></div><?php endif; ?>
    <details class="yatoon-card" <?php echo $edit_id || ! $templates ? 'open' : ''; ?>><summary><?php esc_html_e( 'Create or edit an option template', 'yatoon-menu-online-ordering' ); ?></summary><p><?php esc_html_e( 'Maintain reusable sizes, extras or preferences here. Saving a template does not silently change any dish.', 'yatoon-menu-online-ordering' ); ?></p><form method="post"><?php wp_nonce_field( 'yatoon_menu_tools' ); ?><input type="hidden" name="template_id" value="<?php echo esc_attr( $edit_id ); ?>"><p><label><?php esc_html_e( 'Template name', 'yatoon-menu-online-ordering' ); ?> <input name="template_name" maxlength="100" required value="<?php echo esc_attr( $edit['name'] ); ?>"></label></p><input type="hidden" name="item_modifiers_json" id="yatoon-modifiers-json" value="<?php echo esc_attr( wp_json_encode( $edit['groups'] ) ); ?>"><div id="yatoon-modifier-builder"></div><button type="button" class="button" id="yatoon-add-modifier-group"><?php esc_html_e( '+ Add option group', 'yatoon-menu-online-ordering' ); ?></button><p><button name="menu_tools_action" value="save_template" class="button button-primary"><?php esc_html_e( 'Save template', 'yatoon-menu-online-ordering' ); ?></button></p></form></details>
    <div class="yatoon-card"><h2><?php esc_html_e( 'Apply a template to selected dishes', 'yatoon-menu-online-ordering' ); ?></h2><?php if ( ! $templates ) : ?><p><?php esc_html_e( 'Create a template above first.', 'yatoon-menu-online-ordering' ); ?></p><?php else : ?><form method="post" class="yatoon-confirm-sync"><?php wp_nonce_field( 'yatoon_menu_tools' ); ?><p><label><?php esc_html_e( 'Template', 'yatoon-menu-online-ordering' ); ?> <select name="template_id"><?php foreach ( $templates as $id => $template ) : ?><option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $template['name'] ); ?></option><?php endforeach; ?></select></label></p><div class="yatoon-template-dishes"><?php foreach ( yatoon_get_all_items() as $dish ) : ?><label><input type="checkbox" name="dish_ids[]" value="<?php echo (int) $dish->id; ?>"> <?php echo esc_html( $dish->name . ' · ' . $dish->category ); ?></label><?php endforeach; ?></div><p><label><?php esc_html_e( 'Synchronization scope', 'yatoon-menu-online-ordering' ); ?> <select name="sync_mode"><option value="append"><?php esc_html_e( 'Add new groups; stop if a name already exists', 'yatoon-menu-online-ordering' ); ?></option><option value="matching"><?php esc_html_e( 'Update matching group names; keep other groups', 'yatoon-menu-online-ordering' ); ?></option><option value="replace"><?php esc_html_e( 'Replace all option groups on selected dishes', 'yatoon-menu-online-ordering' ); ?></option></select></label></p><p><button name="menu_tools_action" value="apply_template" class="button button-primary"><?php esc_html_e( 'Review selection & apply', 'yatoon-menu-online-ordering' ); ?></button><span class="yatoon-sync-count" aria-live="polite"></span></p></form><details><summary><?php esc_html_e( 'Manage saved templates', 'yatoon-menu-online-ordering' ); ?></summary><?php foreach ( $templates as $id => $template ) : ?><form method="post" class="yatoon-template-manage"><?php wp_nonce_field( 'yatoon_menu_tools' ); ?><strong><?php echo esc_html( $template['name'] ); ?></strong> <a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'yatoon-menu-tools', 'template' => $id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'yatoon-menu-online-ordering' ); ?></a><input type="hidden" name="template_id" value="<?php echo esc_attr( $id ); ?>"><button class="button" name="menu_tools_action" value="delete_template"><?php esc_html_e( 'Delete template', 'yatoon-menu-online-ordering' ); ?></button></form><?php endforeach; ?></details><?php endif; ?></div>
    <div class="yatoon-card"><h2><?php esc_html_e( 'Import menu CSV', 'yatoon-menu-online-ordering' ); ?></h2><p><?php esc_html_e( 'Upload → map columns → review errors → confirm. Up to 500 dishes, 1 MB, UTF-8. Prices use a decimal point and the current store currency. New dishes start hidden; existing dishes are kept.', 'yatoon-menu-online-ordering' ); ?></p><form method="post" enctype="multipart/form-data"><?php wp_nonce_field( 'yatoon_menu_tools' ); ?><p><label><?php esc_html_e( 'CSV file', 'yatoon-menu-online-ordering' ); ?> <input type="file" name="menu_csv" accept=".csv,text/csv" required></label></p><p><label><?php esc_html_e( 'Column separator', 'yatoon-menu-online-ordering' ); ?> <select name="csv_delimiter"><option value=",">,</option><option value=";">;</option><option value="tab"><?php esc_html_e( 'Tab', 'yatoon-menu-online-ordering' ); ?></option></select></label> <button class="button" name="menu_tools_action" value="upload"><?php esc_html_e( 'Upload for preview', 'yatoon-menu-online-ordering' ); ?></button></p></form>
    <?php $draft = get_transient( $user_key ); if ( $draft ) : ?><hr><h3><?php esc_html_e( 'Match your columns', 'yatoon-menu-online-ordering' ); ?></h3><form method="post"><?php wp_nonce_field( 'yatoon_menu_tools' ); ?><input type="hidden" name="import_token" value="<?php echo esc_attr( $draft['token'] ); ?>"><div class="yatoon-form-grid"><?php foreach ( $draft['csv']['header'] as $index => $heading ) : ?><label><?php echo esc_html( $heading ); ?><select name="mapping[<?php echo (int) $index; ?>]"><option value=""><?php esc_html_e( 'Ignore this column', 'yatoon-menu-online-ordering' ); ?></option><?php foreach ( yatoon_menu_import_fields() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $draft['mapping'][ $index ] ?? ( $key === sanitize_key( $heading ) ? $key : '' ), $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label><?php endforeach; ?></div><p><button class="button" name="menu_tools_action" value="preview"><?php esc_html_e( 'Review import', 'yatoon-menu-online-ordering' ); ?></button></p></form>
    <?php if ( isset( $draft['preview'] ) ) : ?><h3><?php esc_html_e( 'Import review', 'yatoon-menu-online-ordering' ); ?></h3><?php foreach ( array_slice( $draft['preview']['errors'], 0, 30 ) as $row_error ) { echo '<p class="yatoon-import-error">' . esc_html( $row_error ) . '</p>'; } ?><p><?php echo esc_html( sprintf( /* translators: 1: number of valid dishes, 2: number of errors. */ __( '%1$d valid dishes; %2$d errors.', 'yatoon-menu-online-ordering' ), count( $draft['preview']['rows'] ), count( $draft['preview']['errors'] ) ) ); ?></p><div class="yatoon-import-preview"><?php foreach ( array_slice( $draft['preview']['rows'], 0, 30 ) as $row ) { echo '<p><strong>' . esc_html( $row['name'] ) . '</strong> · ' . esc_html( $row['category'] . ' · ' . yatoon_admin_money( $row['price'] ) ) . '</p>'; } ?></div><?php if ( ! $draft['preview']['errors'] && $draft['preview']['rows'] ) : ?><form method="post"><?php wp_nonce_field( 'yatoon_menu_tools' ); ?><input type="hidden" name="import_token" value="<?php echo esc_attr( $draft['token'] ); ?>"><p><label><input type="checkbox" name="confirm_import" value="1" required> <?php esc_html_e( 'I reviewed the mapped columns and will add these dishes as hidden.', 'yatoon-menu-online-ordering' ); ?></label></p><button name="menu_tools_action" value="commit" class="button button-primary"><?php esc_html_e( 'Confirm import', 'yatoon-menu-online-ordering' ); ?></button></form><?php endif; endif; endif; ?></div>
    <div class="yatoon-card"><h2><?php esc_html_e( 'Export your menu', 'yatoon-menu-online-ordering' ); ?></h2><p><?php esc_html_e( 'CSV contains basic dish fields for spreadsheet editing and preview import. JSON preserves options, availability, visibility and templates as a complete menu reference backup; it is not a full site backup.', 'yatoon-menu-online-ordering' ); ?></p><?php foreach ( array( 'csv' => __( 'Export CSV', 'yatoon-menu-online-ordering' ), 'json' => __( 'Export detailed JSON backup', 'yatoon-menu-online-ordering' ) ) as $format => $label ) : ?><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=yatoon_export_menu&format=' . $format ), 'yatoon_export_menu' ) ); ?>"><?php echo esc_html( $label ); ?></a> <?php endforeach; ?></div></div><?php
}

add_action( 'yatoon_after_modifier_field', function () {
    $templates = get_option( 'yatoon_menu_modifier_templates', array() );
    if ( ! $templates ) { echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=yatoon-menu-tools' ) ) . '">' . esc_html__( 'Create reusable option templates', 'yatoon-menu-online-ordering' ) . '</a></p>'; return; }
    echo '<p><label>' . esc_html__( 'Reuse option template', 'yatoon-menu-online-ordering' ) . ' <select id="yatoon-template-picker"><option value="">' . esc_html__( 'Choose a template…', 'yatoon-menu-online-ordering' ) . '</option>';
    foreach ( $templates as $id => $template ) { echo '<option value="' . esc_attr( $id ) . '" data-groups="' . esc_attr( wp_json_encode( $template['groups'] ) ) . '">' . esc_html( $template['name'] ) . '</option>'; }
    echo '</select></label> <button class="button" type="button" id="yatoon-template-load">' . esc_html__( 'Load into this dish', 'yatoon-menu-online-ordering' ) . '</button></p>';
} );
