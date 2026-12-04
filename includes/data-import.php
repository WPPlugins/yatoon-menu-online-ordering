<?php
/** Explicit migration previews; menu additions and isolated historical archives. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/data-import-formats.php';
require_once __DIR__ . '/data-import-admin.php';

function yatoon_import_prepare_records( $parsed, $mapping, $settings ) {
    $kind = $settings['kind']; $source = $settings['source']; $records = array(); $warnings = array();
    if ( 'gloriafood' === $parsed['type'] ) { $records = yatoon_import_gloria( $parsed['data'], $settings ); return is_wp_error( $records ) ? $records : array( $records, array( 'GloriaFood sizes are separate dishes. Review the chosen size-price interpretation against your live menu. Reattach photos and review schedules, order types, nutrition and default choices before publishing.' ) ); }
    if ( 'json' === $parsed['type'] ) {
        foreach ( $parsed['records'] as $row ) { if ( ! is_array( $row ) ) { return new WP_Error( 'row', __( 'Each JSON record must be an object.', 'yatoon-menu-online-ordering' ) ); } $row['currency'] = $row['currency'] ?? $parsed['currency']; $records[] = $row; }
        if ( 'yatoon' === $source ) { $warnings[] = 'Yatoon backup dishes, prices, options and dish text translations are imported hidden. Review schedules, visibility, translated option labels and reusable templates separately.'; }
        return array( $records, $warnings );
    }
    if ( ! is_array( $mapping ) ) { return new WP_Error( 'mapping', __( 'Match the columns before reviewing.', 'yatoon-menu-online-ordering' ) ); }
    $allowed = yatoon_import_fields( $kind );
    foreach ( $mapping as $field => $index ) {
        if ( '' === $index ) { unset( $mapping[ $field ] ); continue; }
        if ( ! isset( $allowed[ $field ] ) || ! is_scalar( $index ) || ! ctype_digit( (string) $index ) || ! isset( $parsed['header'][ (int) $index ] ) ) { return new WP_Error( 'mapping', __( 'Invalid column mapping.', 'yatoon-menu-online-ordering' ) ); }
    }
    $raw_rows = array(); $parents = array();
    foreach ( $parsed['rows'] as $i => $cells ) {
        $row = array(); foreach ( $mapping as $field => $index ) { $row[ $field ] = $cells[ (int) $index ]; }
        $raw = array_combine( array_map( 'yatoon_import_key', $parsed['header'] ), $cells );
        $raw_rows[] = array( $row, $raw );
        if ( 'menu' === $kind && 'woocommerce' === $source ) { foreach ( array( $raw['sku'] ?? '', isset( $raw['id'] ) ? 'id:' . $raw['id'] : '' ) as $key ) { if ( '' !== $key ) { $parents[ $key ] = $raw; } } }
    }
    foreach ( $raw_rows as $entry ) {
        list( $row, $raw ) = $entry;
        if ( 'menu' === $kind && 'woocommerce' === $source ) {
            $types = array_map( 'trim', explode( ',', $raw['type'] ?? 'simple' ) );
            if ( in_array( 'variable', $types, true ) ) {
                $has_child = false; foreach ( $raw_rows as $candidate ) { if ( in_array( $candidate[1]['parent'] ?? '', array_filter( array( $raw['sku'] ?? '', isset( $raw['id'] ) ? 'id:' . $raw['id'] : '' ) ), true ) ) { $has_child = true; break; } }
                if ( ! $has_child ) { return new WP_Error( 'variants', __( 'A variable product has no exported variations. Export parent products and their variations together.', 'yatoon-menu-online-ordering' ) ); }
                $warnings[] = 'WooCommerce variable parent rows are represented by their separately priced variations.'; continue;
            }
            if ( ! array_intersect( $types, array( 'simple', 'variation' ) ) ) { return new WP_Error( 'type', __( 'Grouped/external products need conversion to individual dishes before import.', 'yatoon-menu-online-ordering' ) ); }
            if ( in_array( 'variation', $types, true ) ) {
                $parent = $parents[ $raw['parent'] ?? '' ] ?? null;
                if ( ! $parent ) { return new WP_Error( 'parent', __( 'A variation is missing its parent product. Export both together.', 'yatoon-menu-online-ordering' ) ); }
                $attributes = array();
                foreach ( $raw as $key => $value ) { if ( preg_match( '/^attribute\d+values$/D', $key ) && '' !== trim( $value ) ) { $attributes[] = trim( $value ); } }
                if ( ! $attributes ) { return new WP_Error( 'variation', __( 'Variations need exported attribute values so customers can distinguish the dishes.', 'yatoon-menu-online-ordering' ) ); }
                $row['name'] = ( $parent['name'] ?? $row['name'] ?? '' ) . ' — ' . implode( ' / ', $attributes );
                $row['category'] = ( $row['category'] ?? '' ) ?: ( $parent['categories'] ?? '' );
                $row['description'] = ( $row['description'] ?? '' ) ?: ( $parent['description'] ?? $parent['shortdescription'] ?? '' );
                $row['image_url'] = ( $row['image_url'] ?? '' ) ?: ( $parent['images'] ?? '' );
            }
            if ( '' !== trim( $raw['saleprice'] ?? '' ) ) { $warnings[] = 'Regular prices are imported; sale prices and promotion dates need review.'; }
            foreach ( $raw as $key => $value ) { if ( false !== strpos( $key, 'addon' ) && '' !== trim( $value ) ) { return new WP_Error( 'addons', __( 'WooCommerce add-on extension metadata is not a portable options format. Map converted Yatoon options JSON instead; no add-on data is silently discarded.', 'yatoon-menu-online-ordering' ) ); } }
            if ( isset( $raw['instock'] ) && '0' === trim( $raw['instock'] ) ) { $row['stock_qty'] = '0'; }
            if ( ! empty( $row['image_url'] ) ) { $row['image_url'] = trim( explode( ',', $row['image_url'] )[0] ); }
            if ( ! empty( $row['category'] ) ) { $categories = preg_split( '/(?<!\\\\),/', $row['category'] ); $row['category'] = str_replace( '\\,', ',', trim( $categories[0] ) ); if ( count( $categories ) > 1 ) { $warnings[] = 'Only the first category is used for dishes with multiple WooCommerce categories.'; } }
            $row['source_notes'] = 'Variation dishes, schedules, add-on extensions and promotions must be reviewed before publishing.';
        }
        if ( 'menu' === $kind && 'restropress' === $source ) {
            $groups = yatoon_import_restro_groups( $raw ); if ( is_wp_error( $groups ) ) { return $groups; } if ( $groups ) { $row['modifiers'] = $groups; }
            if ( ! empty( $raw['defaultaddons'] ) ) { $warnings[] = 'RestroPress default selections are not auto-selected in Yatoon; review the imported options.'; }
            if ( ! empty( $row['category'] ) ) { $parts = explode( ' | ', $row['category'] ); $row['category'] = $parts[0]; if ( count( $parts ) > 1 ) { $warnings[] = 'Only the first RestroPress category path is used.'; } }
            if ( ! empty( $row['image_url'] ) && ctype_digit( trim( $row['image_url'] ) ) ) { $row['image_url'] = ''; $warnings[] = 'RestroPress attachment IDs are local to its site; add public image URLs manually.'; }
            if ( false !== strpos( $row['price'] ?? '', ': ' ) ) {
                foreach ( explode( ' | ', $row['price'] ) as $n => $part ) {
                    if ( ! preg_match( '/^(.+): (\d+(?:\.\d{1,2})?)$/D', $part, $m ) ) { return new WP_Error( 'price', __( 'Convert ambiguous RestroPress variable prices to separate rows.', 'yatoon-menu-online-ordering' ) ); }
                    $copy = $row; $copy['name'] = ( $row['name'] ?? '' ) . ' — ' . $m[1]; $copy['price'] = $m[2]; $copy['external_id'] = ( ( $row['external_id'] ?? '' ) ?: substr( hash( 'sha256', ( $row['category'] ?? '' ) . '|' . ( $row['name'] ?? '' ) ), 0, 32 ) ) . '/size-' . hash( 'sha256', $m[1] ); $records[] = $copy;
                }
                continue;
            }
        }
        $records[] = $row;
    }
    return array( $records, array_values( array_unique( $warnings ) ) );
}

function yatoon_import_normalize( $raw, $settings ) {
    foreach ( array( 'currency', 'external_id', 'id', 'name', 'category', 'price', 'description', 'image_url', 'email', 'phone', 'created_at', 'total' ) as $field ) {
        if ( isset( $raw[ $field ] ) && ! is_scalar( $raw[ $field ] ) ) { return new WP_Error( 'field', 'Text and numeric fields cannot contain arrays or objects: ' . $field ); }
    }
    $kind = $settings['kind']; $currency = strtoupper( yatoon_import_text( $raw['currency'] ?? '' ) ?: $settings['currency'] );
    if ( ! yatoon_currency_supported( $currency ) ) { return new WP_Error( 'currency', __( 'Choose a supported three-letter currency.', 'yatoon-menu-online-ordering' ) ); }
    $id = yatoon_import_text( $raw['external_id'] ?? $raw['id'] ?? '' );
    if ( strlen( $id ) > 191 ) { return new WP_Error( 'id', __( 'Source IDs must be no longer than 191 bytes.', 'yatoon-menu-online-ordering' ) ); }
    if ( 'menu' === $kind ) {
        if ( $currency !== yatoon_currency_code() ) { return new WP_Error( 'currency', __( 'Menu currency must match the store. No currency conversion is performed.', 'yatoon-menu-online-ordering' ) ); }
        $name = yatoon_import_text( $raw['name'] ?? '' ); $category = yatoon_menu_category_name( $raw['category'] ?? 'Uncategorized' );
        $description = yatoon_import_text( $raw['description'] ?? '', true );
        $price = yatoon_import_amount( $raw['price'] ?? '', $settings, $currency, 999999 );
        $groups = yatoon_import_groups( $raw['modifiers'] ?? $raw['modifiers_json'] ?? array() );
        $image = trim( yatoon_import_text( $raw['image_url'] ?? '' ) );
        $stock = $raw['stock_qty'] ?? -1; $max = $raw['max_per_order'] ?? 10;
        if ( '' === $stock ) { $stock = -1; } if ( '' === $max ) { $max = 10; }
        if ( ! $name || ! preg_match( '/^.{1,255}$/us', $name ) || is_wp_error( $category ) || is_wp_error( $price ) || is_wp_error( $groups ) || strlen( $description ) > 10000 || ! is_scalar( $stock ) || ! preg_match( '/^(?:-1|\d{1,7})$/D', (string) $stock ) || ! is_scalar( $max ) || ! ctype_digit( (string) $max ) || $max < 1 || $max > 1000 || ( $image && ! yatoon_import_image_url( $image ) ) ) { return new WP_Error( 'dish', is_wp_error( $groups ) ? $groups->get_error_message() : ( is_wp_error( $price ) ? $price->get_error_message() : 'Check dish name, category, price, image URL, stock and options.' ) ); }
        $translations = array(); $source_translations = $raw['translations'] ?? $raw['translations_json'] ?? array();
        if ( is_string( $source_translations ) ) { $source_translations = json_decode( $source_translations, true, 16 ); }
        if ( is_array( $source_translations ) ) {
            foreach ( array_intersect_key( $source_translations, yatoon_menu_translation_google_targets() ) as $locale => $translation ) {
                if ( ! is_array( $translation ) ) { continue; }
                $translations[ $locale ] = array( 'name' => yatoon_import_text( $translation['name'] ?? '' ), 'description' => yatoon_import_text( $translation['description'] ?? '', true ), 'category' => yatoon_import_text( $translation['category'] ?? '' ), '_origin' => 'manual' );
            }
        }
        return array( 'external_id' => $id ?: 'dish-' . hash( 'sha256', $category . '|' . $name ), 'name' => $name, 'description' => $description, 'category' => $category, 'price' => $price, 'image_url' => esc_url_raw( $image ), 'stock_qty' => (int) $stock, 'max_per_order' => (int) $max, 'modifiers_json' => wp_json_encode( $groups ), 'translations_json' => wp_json_encode( $translations ), 'currency' => $currency, 'source_notes' => yatoon_import_text( $raw['source_notes'] ?? 'Review schedules, tags, translation options and availability before publishing.' ) );
    }
    $name = yatoon_import_text( $raw['name'] ?? $raw['customer_name'] ?? '' );
    if ( ! $name ) { $name = trim( yatoon_import_text( $raw['first_name'] ?? '' ) . ' ' . yatoon_import_text( $raw['last_name'] ?? '' ) ); }
    $email = strtolower( trim( yatoon_import_text( $raw['email'] ?? $raw['customer_email'] ?? '' ) ) ); $phone = yatoon_import_text( $raw['phone'] ?? $raw['customer_phone'] ?? '' );
    if ( ( $email && ! is_email( $email ) ) || strlen( $email ) > 254 || strlen( $name ) > 255 || strlen( $phone ) > 80 ) { return new WP_Error( 'contact', __( 'Check the customer name, email and phone.', 'yatoon-menu-online-ordering' ) ); }
    $address = array(); foreach ( array( 'address', 'address2', 'city', 'state', 'postal_code', 'country' ) as $key ) { if ( ! empty( $raw[ $key ] ) ) { $address[] = yatoon_import_text( $raw[ $key ] ); } }
    $row = array( 'external_id' => $id, 'name' => $name, 'email' => $email, 'phone' => $phone, 'address' => implode( ', ', $address ), 'notes' => yatoon_import_text( $raw['notes'] ?? '', true ) );
    if ( strlen( $row['address'] ) > 2000 || strlen( $row['notes'] ) > 4000 ) { return new WP_Error( 'contact', __( 'Shorten the address or notes.', 'yatoon-menu-online-ordering' ) ); }
    if ( 'customers' === $kind ) {
        if ( ! $id && ! $email && ! $phone ) { return new WP_Error( 'contact', __( 'Customer records need a source ID, email or phone.', 'yatoon-menu-online-ordering' ) ); }
        $row['external_id'] = $id ?: 'contact-' . hash( 'sha256', $email ?: $phone );
        $row['marketing_consent'] = false; $row['account_created'] = false; return $row;
    }
    $id = $id ?: yatoon_import_text( $raw['order_number'] ?? '' ); $date = yatoon_import_date( $raw['created_at'] ?? '', $settings );
    if ( ! $id || is_wp_error( $date ) ) { return new WP_Error( 'order', is_wp_error( $date ) ? $date->get_error_message() : 'Historical orders require a source ID or order number.' ); }
    $row['external_id'] = $id; $row['order_number'] = yatoon_import_text( $raw['order_number'] ?? $id ); $row['created_at'] = $date; $row['currency'] = $currency;
    foreach ( array( 'total', 'subtotal', 'tax', 'discount', 'tip', 'fees' ) as $field ) {
        $amount = yatoon_import_amount( $raw[ $field ] ?? ( 'total' === $field ? '' : '0' ), $settings, $currency, 999999999, true );
        if ( is_wp_error( $amount ) ) { return new WP_Error( 'amount', $field . ': ' . $amount->get_error_message() ); } $row[ $field ] = $amount;
    }
    foreach ( array( 'status', 'payment_status', 'payment_method', 'fulfillment', 'customer_ref' ) as $field ) { $row[ $field ] = yatoon_import_text( $raw[ $field ] ?? '' ); if ( strlen( $row[ $field ] ) > 191 ) { return new WP_Error( 'order', __( 'Shorten order status and reference fields.', 'yatoon-menu-online-ordering' ) ); } }
    $items = $raw['items'] ?? $raw['items_json'] ?? '';
    if ( is_array( $items ) ) {
        $clean_items = array();
        foreach ( array_slice( $items, 0, 200 ) as $item ) {
            if ( ! is_array( $item ) ) { return new WP_Error( 'items', __( 'Order items must be text or a list of line-item objects.', 'yatoon-menu-online-ordering' ) ); }
            $line = array(); foreach ( array( 'name', 'qty', 'quantity', 'unit_price', 'price', 'line_total', 'notes' ) as $key ) { if ( isset( $item[ $key ] ) ) { $line[ $key ] = yatoon_import_text( $item[ $key ], true ); } } $clean_items[] = $line;
        }
        if ( count( $items ) > 200 ) { return new WP_Error( 'items', __( 'Use at most 200 line items per historical order.', 'yatoon-menu-online-ordering' ) ); } $items = $clean_items;
    }
    // Order line descriptions are an archive, never rehydrated as live/cart objects.
    $row['items'] = is_array( $items ) ? yatoon_import_text( wp_json_encode( $items ), true ) : yatoon_import_text( $items, true );
    if ( strlen( $row['items'] ) > 30000 ) { return new WP_Error( 'order', __( 'Order items exceed the 30 KB record limit.', 'yatoon-menu-online-ordering' ) ); }
    $row['payment_verified_by_yatoon'] = false; return $row;
}

function yatoon_import_preview( $parsed, $mapping, $settings ) {
    if ( ! isset( yatoon_import_sources()[ $settings['source'] ?? '' ] ) || ! in_array( $settings['kind'] ?? '', array( 'menu', 'orders', 'customers' ), true ) || ! preg_match( '/^.{1,160}$/us', $settings['store'] ?? '' ) ) { return new WP_Error( 'settings', __( 'Choose a source, data type and source store identifier.', 'yatoon-menu-online-ordering' ) ); }
    $prepared = yatoon_import_prepare_records( $parsed, $mapping, $settings ); if ( is_wp_error( $prepared ) ) { return $prepared; }
    list( $records, $warnings ) = $prepared; if ( ! $records || count( $records ) > 500 ) { return new WP_Error( 'limit', __( 'Use between 1 and 500 normalized records per import.', 'yatoon-menu-online-ordering' ) ); }
    $rows = array(); $errors = array(); $keys = array();
    foreach ( $records as $i => $raw ) {
        $row = yatoon_import_normalize( $raw, $settings );
        if ( is_wp_error( $row ) ) { $errors[] = sprintf( 'Record %d: %s', $i + 1, $row->get_error_message() ); continue; }
        $key = hash( 'sha256', $settings['source'] . '|' . $settings['store'] . '|' . $settings['kind'] . '|' . $row['external_id'] );
        $fingerprint = hash( 'sha256', wp_json_encode( $row ) );
        if ( isset( $keys[ $key ] ) ) { if ( $keys[ $key ] !== $fingerprint ) { $errors[] = 'The file has conflicting records with the same source ID.'; } else { $warnings[] = 'An identical source record appears more than once and will be imported once.'; } continue; }
        $keys[ $key ] = $fingerprint; $rows[] = array( 'key' => $key, 'fingerprint' => $fingerprint, 'data' => $row );
    }
    return array( 'settings' => $settings, 'rows' => $rows, 'errors' => $errors, 'warnings' => array_values( array_unique( $warnings ) ), 'store_currency' => yatoon_currency_code() );
}

function yatoon_import_install() {
    if ( '1' === get_option( 'yatoon_menu_import_schema' ) ) { return true; }
    global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    dbDelta( "CREATE TABLE {$wpdb->prefix}yatoon_import_records (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        record_key char(64) NOT NULL,
        fingerprint char(64) NOT NULL,
        batch_id varchar(36) NOT NULL,
        source varchar(30) NOT NULL,
        source_store varchar(160) NOT NULL,
        record_type varchar(12) NOT NULL,
        external_id varchar(191) NOT NULL,
        local_id bigint(20) unsigned NOT NULL DEFAULT 0,
        email_hash char(64) NOT NULL DEFAULT '',
        payload longtext NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY record_key (record_key),
        KEY record_type (record_type),
        KEY email_hash (email_hash),
        KEY batch_id (batch_id)
    ) ENGINE=InnoDB {$charset};" );
    $table = $wpdb->prefix . 'yatoon_import_records';
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) { return new WP_Error( 'schema', __( 'Could not create migration storage. No records were imported.', 'yatoon-menu-online-ordering' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Verify the newly created custom table directly.
    update_option( 'yatoon_menu_import_schema', '1', false ); return true;
}

function yatoon_import_email_hash( $email ) { return $email ? hash_hmac( 'sha256', strtolower( $email ), wp_salt( 'auth' ) ) : ''; }

function yatoon_import_commit( $preview ) {
    if ( ! current_user_can( 'manage_options' ) ) { return new WP_Error( 'forbidden', __( 'Only administrators can migrate data.', 'yatoon-menu-online-ordering' ) ); }
    if ( ! is_array( $preview ) || ! empty( $preview['errors'] ) || empty( $preview['rows'] ) || count( $preview['rows'] ) > 500 || ( $preview['store_currency'] ?? '' ) !== yatoon_currency_code() ) { return new WP_Error( 'preview', __( 'Review a valid import first. A currency change requires a new preview.', 'yatoon-menu-online-ordering' ) ); }
    $installed = yatoon_import_install(); if ( is_wp_error( $installed ) ) { return $installed; }
    $locks = array();
    foreach ( array( 'data_migration', 'checkout_inventory', 'menu_categories' ) as $scope ) {
        $lock = yatoon_acquire_lock( $scope, 120 );
        if ( is_wp_error( $lock ) ) { foreach ( array_reverse( $locks ) as $held ) { yatoon_release_lock( $held ); } return $lock; } $locks[] = $lock;
    }
    global $wpdb; $committed = false; $started = false; $settings = $preview['settings']; $batch = wp_generate_uuid4(); $added = 0; $skipped = 0; $conflicts = 0; $after = array(); $created = array();
    try {
        // All modified tables must support rollback; do not silently partially import on MyISAM.
        foreach ( array( $wpdb->prefix . 'yatoon_import_records', $wpdb->prefix . 'yatoon_menu_items', $wpdb->options ) as $table ) {
            $status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Transaction engine verification for fixed plugin tables.
            if ( ! $status || 'innodb' !== strtolower( $status->Engine ?? '' ) ) { return new WP_Error( 'engine', __( 'Migration requires InnoDB storage so a failed batch can be rolled back. Ask your host to check the plugin tables.', 'yatoon-menu-online-ordering' ) ); }
        }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'transaction', __( 'Could not start migration. No data was written.', 'yatoon-menu-online-ordering' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Explicit transaction boundary.
        $started = true;
        $categories = array_column( yatoon_menu_categories(), 'name' );
        $sort = (int) $wpdb->get_var( "SELECT MAX(sort_order) FROM {$wpdb->prefix}yatoon_menu_items" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Menu sort order is read under the inventory/category locks.
        foreach ( $preview['rows'] as $entry ) {
            $existing = $wpdb->get_row( $wpdb->prepare( "SELECT id,fingerprint,local_id FROM {$wpdb->prefix}yatoon_import_records WHERE record_key=%s", $entry['key'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live deduplication under the migration lock.
            if ( $existing ) { ++$skipped; if ( ! hash_equals( $existing->fingerprint, $entry['fingerprint'] ) ) { ++$conflicts; } continue; }
            $data = $entry['data']; $local_id = 0;
            if ( 'menu' === $settings['kind'] ) {
                $dish = array_intersect_key( $data, array_flip( array( 'name', 'description', 'price', 'category', 'image_url', 'stock_qty', 'max_per_order', 'modifiers_json', 'translations_json' ) ) );
                $dish += array( 'active' => 0, 'featured' => 0, 'sort_order' => ++$sort, 'availability_json' => '{}', 'tags' => '', 'location_keys' => '', 'created_at' => gmdate( 'Y-m-d H:i:s' ) );
                if ( false === $wpdb->insert( $wpdb->prefix . 'yatoon_menu_items', $dish ) ) { return new WP_Error( 'save', __( 'A dish could not be saved. The batch was rolled back.', 'yatoon-menu-online-ordering' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- New hidden dishes only; wpdb escapes all values.
                $local_id = (int) $wpdb->insert_id; $categories[] = $dish['category']; $after[ $local_id ] = array_merge( $dish, array( 'id' => $local_id ) ); $created[] = $local_id;
            }
            $stored = array( 'record_key' => $entry['key'], 'fingerprint' => $entry['fingerprint'], 'batch_id' => $batch, 'source' => $settings['source'], 'source_store' => $settings['store'], 'record_type' => $settings['kind'], 'external_id' => $data['external_id'], 'local_id' => $local_id, 'email_hash' => yatoon_import_email_hash( $data['email'] ?? '' ), 'payload' => wp_json_encode( $data ), 'created_at' => gmdate( 'Y-m-d H:i:s' ) );
            if ( false === $wpdb->insert( $wpdb->prefix . 'yatoon_import_records', $stored ) ) { return new WP_Error( 'save', __( 'The migration record could not be saved. The batch was rolled back.', 'yatoon-menu-online-ordering' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Isolated migration archive; wpdb escapes values.
            ++$added;
        }
        if ( $created && ! yatoon_menu_store_categories( array_values( array_unique( $categories ) ) ) ) { return new WP_Error( 'save', __( 'Categories could not be saved. The batch was rolled back.', 'yatoon-menu-online-ordering' ) ); }
        if ( false === $wpdb->query( 'COMMIT' ) ) { return new WP_Error( 'commit', __( 'The migration could not be confirmed.', 'yatoon-menu-online-ordering' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Explicit transaction boundary.
        $committed = true; if ( $created ) { yatoon_menu_record_undo( array(), $after, $created ); } yatoon_menu_category_cache_clear();
        return array( 'added' => $added, 'skipped' => $skipped, 'conflicts' => $conflicts, 'batch' => $batch );
    } finally {
        if ( $started && ! $committed ) { $wpdb->query( 'ROLLBACK' ); yatoon_menu_category_cache_clear(); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Roll back all additions on every failure path.
        foreach ( array_reverse( $locks ) as $held ) { yatoon_release_lock( $held ); }
    }
}

function yatoon_import_privacy_records( $email, $page ) {
    if ( '1' !== get_option( 'yatoon_menu_import_schema' ) ) { return array(); }
    global $wpdb;
    return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_import_records WHERE email_hash=%s ORDER BY id LIMIT 100 OFFSET %d", yatoon_import_email_hash( $email ), max( 0, ( (int) $page - 1 ) * 100 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded privacy export/erasure from the custom archive.
}

add_filter( 'wp_privacy_personal_data_exporters', function( $exporters ) {
    $exporters['yatoon-migration'] = array( 'exporter_friendly_name' => 'Yatoon imported customer/order archives', 'callback' => function( $email, $page = 1 ) {
        $rows = yatoon_import_privacy_records( $email, $page ); $data = array();
        foreach ( $rows as $row ) { $data[] = array( 'group_id' => 'yatoon-migration', 'group_label' => 'Imported restaurant records', 'item_id' => 'import-' . $row->id, 'data' => array( array( 'name' => 'Source', 'value' => $row->source . ' / ' . $row->source_store ), array( 'name' => 'Record', 'value' => $row->payload ) ) ); }
        return array( 'data' => $data, 'done' => count( $rows ) < 100 );
    } ); return $exporters;
} );

add_filter( 'wp_privacy_personal_data_erasers', function( $erasers ) {
    $erasers['yatoon-migration'] = array( 'eraser_friendly_name' => 'Yatoon imported customer/order archives', 'callback' => function( $email, $page = 1 ) {
        // Erasure removes the lookup hash, so always consume the first remaining page.
        $rows = yatoon_import_privacy_records( $email, 1 ); $removed = false; $retained = false; global $wpdb;
        foreach ( $rows as $row ) {
            $data = json_decode( $row->payload, true ); if ( ! is_array( $data ) ) { $data = array(); }
            foreach ( array( 'name', 'email', 'phone', 'address', 'notes', 'items', 'customer_ref', 'order_number', 'external_id' ) as $key ) { if ( isset( $data[ $key ] ) ) { $data[ $key ] = ''; } }
            $data['erased'] = true;
            $ok = $wpdb->update( $wpdb->prefix . 'yatoon_import_records', array( 'payload' => wp_json_encode( $data ), 'email_hash' => '', 'external_id' => 'erased-' . $row->id, 'fingerprint' => hash( 'sha256', 'erased|' . $row->record_key ) ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Anonymize contact data; retain a deduplication tombstone and financial totals.
            if ( false === $ok ) { $retained = true; } else { $removed = true; }
        }
        return array( 'items_removed' => $removed, 'items_retained' => $retained, 'messages' => $retained ? array( 'Some imported contact data could not be erased. Please retry.' ) : array(), 'done' => count( $rows ) < 100 || $retained );
    } ); return $erasers;
} );
