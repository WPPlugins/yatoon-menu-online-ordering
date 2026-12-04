<?php
/** Bounded, non-executable menu and archive import formats. */
defined( 'ABSPATH' ) || exit;

function yatoon_import_text( $value, $multiline = false ) {
    return is_scalar( $value ) ? ( $multiline ? sanitize_textarea_field( (string) $value ) : sanitize_text_field( (string) $value ) ) : '';
}

function yatoon_import_key( $value ) {
    return preg_replace( '/[^\p{L}\p{N}]/u', '', strtolower( yatoon_import_text( $value ) ) );
}

function yatoon_import_image_url( $url ) {
    if ( ! is_string( $url ) || ! wp_http_validate_url( $url ) ) { return false; }
    $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
    return 'localhost' !== $host && ( ! filter_var( $host, FILTER_VALIDATE_IP ) || false !== filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) );
}

function yatoon_import_sources() {
    return array( 'generic' => 'Universal CSV / JSON', 'yatoon' => 'Yatoon menu JSON backup', 'woocommerce' => 'WooCommerce / Orderable / WPCafe CSV', 'restropress' => 'RestroPress CSV', 'gloriafood' => 'GloriaFood Fetch Menu JSON / report CSV' );
}

function yatoon_import_fields( $kind ) {
    $common = array( 'external_id' => 'Source ID', 'name' => 'Name', 'description' => 'Description', 'price' => 'Price', 'category' => 'Category', 'image_url' => 'Image URL', 'stock_qty' => 'Stock (-1 = unlimited)', 'max_per_order' => 'Maximum per order', 'modifiers' => 'Options (Yatoon JSON)', 'currency' => 'Currency' );
    if ( 'menu' === $kind ) { return $common; }
    $contact = array( 'external_id' => 'Source ID', 'name' => 'Customer name', 'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone', 'address' => 'Address', 'address2' => 'Address line 2', 'city' => 'City', 'state' => 'State', 'postal_code' => 'Postal code', 'country' => 'Country', 'notes' => 'Notes' );
    return 'customers' === $kind ? $contact : array_merge( $contact, array( 'order_number' => 'Order number', 'customer_ref' => 'Source customer ID', 'created_at' => 'Order date', 'total' => 'Total', 'subtotal' => 'Subtotal', 'tax' => 'Tax', 'discount' => 'Discount amount', 'tip' => 'Tip', 'fees' => 'Fees', 'currency' => 'Currency', 'status' => 'Source order status', 'payment_status' => 'Source payment status (unverified)', 'payment_method' => 'Payment method', 'fulfillment' => 'Pickup / delivery / dine-in', 'items' => 'Order items (text or JSON)' ) );
}

function yatoon_import_aliases( $kind ) {
    return array(
        'external_id' => 'external_id|source_id|id|payment id|order id|customer id|client id|编号|订单ID|客户ID',
        'name' => 'name|post_title|item name|dish name|customer name|client name|full name|菜名|菜品名称|姓名|客户姓名',
        'price' => 'price|rpress_price|regular price|价格|售价', 'category' => 'category|categories|分类',
        'description' => 'description|post_content|short description|post_excerpt|描述|简介',
        'image_url' => 'image_url|images|featured image|_thumbnail_id|image|图片|图片链接',
        'stock_qty' => 'stock_qty|stock|库存', 'max_per_order' => 'max_per_order|maximum per order|限购数量',
        'modifiers' => 'modifiers|modifiers_json|options_json', 'currency' => 'currency|货币|币种',
        'first_name' => 'first_name|billing first name|first|名', 'last_name' => 'last_name|billing last name|last|姓',
        'email' => 'email|email address|customer email|client email|billing email|邮箱|电子邮箱',
        'phone' => 'phone|telephone|customer phone|client phone|billing phone|mobile|电话|手机号',
        'address' => 'address|address line1|billing address 1|delivery address|地址', 'address2' => 'address2|address line2|address line 2|billing address 2',
        'city' => 'city|billing city|城市', 'state' => 'state|billing state', 'postal_code' => 'postal_code|postcode|zip|zip / postal code|billing postcode|邮编', 'country' => 'country|country/region|billing country|国家',
        'notes' => 'notes|note|special instruction|备注', 'order_number' => 'order_number|order number|payment number|订单号',
        'customer_ref' => 'customer_ref|customer id|client id', 'created_at' => 'created_at|date|order date|date created|created|日期|下单时间',
        'total' => 'total|amount|order total|grand total|总额|总计', 'subtotal' => 'subtotal|小计', 'tax' => 'tax|tax total|税费',
        'discount' => 'discount amount|discount total|discount_total|折扣金额', 'tip' => 'tip|tips|tip total|小费', 'fees' => 'fees|service total|运费',
        'status' => 'status|order status|order_status|状态', 'payment_status' => 'payment_status|payment status|付款状态', 'payment_method' => 'payment_method|payment method|gateway|支付方式',
        'fulfillment' => 'fulfillment|fulfillment type|service type|service_type|order type|取餐方式', 'items' => 'items|items_json|line_items|products (verbose)|products|菜品|商品明细',
    );
}

function yatoon_import_auto_mapping( $header, $kind ) {
    $mapping = array(); $keys = array_map( 'yatoon_import_key', $header );
    foreach ( yatoon_import_fields( $kind ) as $field => $label ) {
        $aliases = explode( '|', yatoon_import_aliases( $kind )[ $field ] ?? $field );
        foreach ( $aliases as $alias ) {
            $index = array_search( yatoon_import_key( $alias ), $keys, true );
            if ( false !== $index ) { $mapping[ $field ] = $index; break; }
        }
    }
    // An order's Customer ID belongs to its contact reference, not its identity.
    if ( 'orders' === $kind && isset( $mapping['external_id'], $mapping['customer_ref'] ) && $mapping['external_id'] === $mapping['customer_ref'] ) { unset( $mapping['external_id'] ); }
    foreach ( $header as $i => $heading ) {
        if ( 'orders' === $kind && preg_match( '/^(amount|total|subtotal|tax|tips?|discount)\s*\([^)]*\)$/i', trim($heading), $match ) ) {
            $base = strtolower($match[1]); $field = array('amount'=>'total','tips'=>'tip')[$base] ?? $base; if (!isset($mapping[$field])) { $mapping[$field] = $i; }
        }
    }
    return $mapping;
}

function yatoon_import_parse( $content, $source, $kind, $delimiter = ',' ) {
    if ( ! is_string( $content ) || strlen( $content ) > 5242880 || ! preg_match( '//u', $content ) || false !== strpos( $content, "\0" ) ) { return new WP_Error( 'file', __( 'Use a UTF-8 CSV or JSON file no larger than 5 MB. Save Excel files as CSV UTF-8 first.', 'yatoon-menu-online-ordering' ) ); }
    $content = preg_replace( '/^\xEF\xBB\xBF/', '', $content );
    if ( in_array( substr( ltrim( $content ), 0, 1 ), array( '{', '[' ), true ) ) {
        $data = json_decode( $content, true, 32 );
        if ( ! is_array( $data ) || JSON_ERROR_NONE !== json_last_error() ) { return new WP_Error( 'json', __( 'The JSON structure is invalid or too deeply nested.', 'yatoon-menu-online-ordering' ) ); }
        if ( 'yatoon-history-archive-v1' === ( $data['format'] ?? '' ) ) { return new WP_Error( 'archive', __( 'This reference archive is for offline review. Convert its record objects into a universal import file to migrate to another store.', 'yatoon-menu-online-ordering' ) ); }
        if ( 'gloriafood' === $source && 'menu' === $kind ) { return array( 'type' => 'gloriafood', 'data' => $data ); }
        if ( 'yatoon-menu-backup-v1' === ( $data['format'] ?? '' ) ) {
            if ( 'menu' !== $kind || ! is_array( $data['dishes'] ?? null ) ) { return new WP_Error( 'kind', __( 'This Yatoon backup contains menu dishes, not customer or order records.', 'yatoon-menu-online-ordering' ) ); }
            $records = $data['dishes'];
        } else {
            if ( isset( $data['kind'] ) && $data['kind'] !== $kind ) { return new WP_Error( 'kind', __( 'The selected data type does not match this JSON file.', 'yatoon-menu-online-ordering' ) ); }
            $records = $data['records'] ?? $data;
        }
        if ( ! is_array( $records ) || ! $records || array_keys( $records ) !== range( 0, count( $records ) - 1 ) || count( $records ) > 500 ) { return new WP_Error( 'rows', __( 'Use a JSON list with 1 to 500 records.', 'yatoon-menu-online-ordering' ) ); }
        return array( 'type' => 'json', 'records' => $records, 'currency' => yatoon_import_text( $data['currency'] ?? '' ) );
    }
    if ( ! in_array( $delimiter, array( ',', ';', "\t" ), true ) ) { return new WP_Error( 'delimiter', __( 'Choose comma, semicolon or tab as the separator.', 'yatoon-menu-online-ordering' ) ); }
    $stream = new SplTempFileObject( 6291456 ); $stream->fwrite( $content ); $stream->rewind(); $stream->setCsvControl( $delimiter, '"', '' );
    $header = $stream->fgetcsv(); $rows = array();
    if ( ! is_array( $header ) || count( $header ) < 2 || count( $header ) > 100 ) { return new WP_Error( 'header', __( 'The CSV needs 2 to 100 columns and a header row. Check the separator.', 'yatoon-menu-online-ordering' ) ); }
    $header = array_map( 'yatoon_import_text', $header ); $keys = array_map( 'yatoon_import_key', $header );
    if ( in_array( '', $keys, true ) || count( array_unique( $keys ) ) !== count( $keys ) ) { return new WP_Error( 'header', __( 'Give every column a different, nonempty heading.', 'yatoon-menu-online-ordering' ) ); }
    while ( ! $stream->eof() ) {
        $row = $stream->fgetcsv(); if ( array( null ) === $row || false === $row ) { continue; }
        if ( count( $rows ) >= 500 || count( $row ) !== count( $header ) ) { return new WP_Error( 'rows', __( 'Use up to 500 records, with the same columns on every row. Split larger exports into files.', 'yatoon-menu-online-ordering' ) ); }
        $rows[] = $row;
    }
    if ( ! $rows ) { return new WP_Error( 'empty', __( 'The file contains no records.', 'yatoon-menu-online-ordering' ) ); }
    return array( 'type' => 'csv', 'header' => $header, 'rows' => $rows );
}

function yatoon_import_amount( $value, $settings, $currency, $limit = 999999999, $signed = false ) {
    $value = is_scalar( $value ) ? trim( (string) $value ) : '';
    if ( 'comma' === ( $settings['decimal'] ?? 'dot' ) ) { if ( false !== strpos( $value, '.' ) ) { return new WP_Error( 'amount', __( 'Use a decimal comma without thousands separators.', 'yatoon-menu-online-ordering' ) ); } $value = str_replace( ',', '.', $value ); }
    if ( ! preg_match( $signed ? '/^-?\d+(?:\.\d{1,2})?$/D' : '/^\d+(?:\.\d{1,2})?$/D', $value ) || abs( (float) $value ) > $limit || ( 0 === yatoon_currency_decimals( $currency ) && (float) $value !== floor( (float) $value ) ) ) { return new WP_Error( 'amount', __( 'Use a numeric amount without a currency symbol or thousands separators; dish and option prices cannot be negative.', 'yatoon-menu-online-ordering' ) ); }
    return number_format( (float) $value, yatoon_currency_decimals( $currency ), '.', '' );
}

function yatoon_import_groups( $raw, $gloria = false ) {
    if ( is_string( $raw ) ) { $raw = '' === trim( $raw ) ? array() : json_decode( $raw, true, 16 ); }
    if ( ! is_array( $raw ) || count( $raw ) > 20 ) { return new WP_Error( 'options', __( 'Use an options JSON list with no more than 20 groups.', 'yatoon-menu-online-ordering' ) ); }
    $out = array(); $names = array();
    foreach ( $raw as $i => $g ) {
        if ( ! is_array( $g ) || ! is_array( $g['options'] ?? null ) || ! $g['options'] || count( $g['options'] ) > 50 ) { return new WP_Error( 'options', __( 'Each option group needs 1 to 50 choices.', 'yatoon-menu-online-ordering' ) ); }
        $name = yatoon_import_text( $g['name'] ?? '' );
        if ( ! $name || strlen( $name ) > 300 || isset( $names[ $name ] ) || (int) ( $g['force_min'] ?? $g['min'] ?? 0 ) > 1 || ! empty( $g['allow_quantity'] ) ) { return new WP_Error( 'options', __( 'Option names must be unique. Minimum selections above one and repeated quantities require manual conversion before import.', 'yatoon-menu-online-ordering' ) ); }
        $names[ $name ] = true; $options = array();
        foreach ( $g['options'] as $j => $o ) {
            $label = is_array( $o ) ? yatoon_import_text( $o['name'] ?? '' ) : '';
            $price = is_array( $o ) ? yatoon_import_amount( $o['price'] ?? '0', array(), yatoon_currency_code(), 999999 ) : new WP_Error( 'option', __( 'Invalid option.', 'yatoon-menu-online-ordering' ) );
            if ( ! $label || strlen( $label ) > 300 || is_wp_error( $price ) ) { return new WP_Error( 'options', __( 'Check option names and non-negative option prices.', 'yatoon-menu-online-ordering' ) ); }
            $options[] = array( 'id' => 'o-' . substr( hash( 'sha256', $i . '|' . $j . '|' . $label ), 0, 24 ), 'name' => $label, 'price' => (float) $price );
        }
        $max = $g[ $gloria ? 'force_max' : 'max' ] ?? 1;
        if ( ! is_scalar( $max ) || ! preg_match( '/^\d+$/D', (string) $max ) || (int) $max > count( $options ) ) { return new WP_Error( 'options', __( 'Check the maximum choices for each option group.', 'yatoon-menu-online-ordering' ) ); }
        $out[] = array( 'id' => 'g-' . substr( hash( 'sha256', $i . '|' . $name ), 0, 24 ), 'name' => $name, 'required' => ! empty( $g['required'] ), 'max' => (int) $max ?: count( $options ), 'options' => $options );
    }
    return $out;
}

function yatoon_import_gloria( $data, $settings ) {
    if ( ! is_array( $data['categories'] ?? null ) || count( $data['categories'] ) > 500 ) { return new WP_Error( 'gloriafood', __( 'Choose the original GloriaFood Fetch Menu JSON response.', 'yatoon-menu-online-ordering' ) ); }
    $rows = array();
    foreach ( $data['categories'] as $category ) {
        if ( ! is_array( $category ) || ! is_array( $category['items'] ?? null ) ) { return new WP_Error( 'gloriafood', __( 'Invalid category/items structure.', 'yatoon-menu-online-ordering' ) ); }
        foreach ( $category['items'] as $item ) {
            if ( ! is_array( $item ) || ! is_scalar( $data['restaurant_id'] ?? null ) || ! is_scalar( $item['id'] ?? null ) || '' === (string) $item['id'] ) { return new WP_Error( 'gloriafood', __( 'GloriaFood restaurant and item IDs are required.', 'yatoon-menu-online-ordering' ) ); }
            $sizes = $item['sizes'] ?? array(); if ( ! is_array( $sizes ) ) { return new WP_Error( 'gloriafood', __( 'Invalid sizes list.', 'yatoon-menu-online-ordering' ) ); }
            foreach ( $sizes ?: array( array( 'name' => '', 'price' => '0' ) ) as $size ) {
                if ( ! is_array( $size ) || ( $sizes && ( ! is_scalar( $size['id'] ?? null ) || '' === (string) $size['id'] ) ) || count( $rows ) >= 500 ) { return new WP_Error( 'limit', __( 'Keep all size IDs and split the menu into batches of at most 500 dishes, including sizes.', 'yatoon-menu-online-ordering' ) ); }
                $base = yatoon_import_amount( $item['price'] ?? '', array(), yatoon_currency_code(), 999999 );
                $extra = yatoon_import_amount( $size['price'] ?? '', array(), yatoon_currency_code(), 999999 );
                if ( is_wp_error( $base ) || is_wp_error( $extra ) ) { return new WP_Error( 'price', __( 'Check GloriaFood item and size prices.', 'yatoon-menu-online-ordering' ) ); }
                $groups = array();
                foreach ( array( $category['groups'] ?? array(), $item['groups'] ?? array(), $size['groups'] ?? array() ) as $level ) {
                    if ( ! is_array( $level ) ) { return new WP_Error( 'options', __( 'Invalid GloriaFood group list.', 'yatoon-menu-online-ordering' ) ); }
                    foreach ( $level as $group ) { if ( ! is_array( $group ) || ( isset( $group['id'] ) && ! is_scalar( $group['id'] ) ) ) { return new WP_Error( 'options', __( 'Invalid GloriaFood group.', 'yatoon-menu-online-ordering' ) ); } $groups[ (string) ( $group['id'] ?? count( $groups ) ) ] = $group; }
                }
                $clean = yatoon_import_groups( array_values( $groups ), true ); if ( is_wp_error( $clean ) ) { return $clean; }
                $notes = 'Review imported size pricing, option defaults, service restrictions, schedules and allergen notes before publishing. Fetch Menu does not provide usable dish photos.';
                $allergens = $item['extras']['menu_item_allergens_values'] ?? array();
                $allergens = is_array( $allergens ) ? implode( ', ', array_map( static function( $a ) { return is_array( $a ) ? yatoon_import_text( $a['name'] ?? '' ) : ''; }, $allergens ) ) : '';
                $rows[] = array( 'external_id' => (string) ( $data['restaurant_id'] ?? 'restaurant' ) . '/' . (string) ( $item['id'] ?? '' ) . '/' . (string) ( $size['id'] ?? 'base' ), 'name' => yatoon_import_text( $item['name'] ?? '' ) . ( ! empty( $size['name'] ) ? ' — ' . yatoon_import_text( $size['name'] ) : '' ), 'category' => $category['name'] ?? '', 'description' => yatoon_import_text( $item['description'] ?? '', true ) . ( $allergens ? "\nSource allergen notes: " . $allergens : '' ), 'price' => $sizes && 'absolute' === ( $settings['gloria_size'] ?? 'add' ) ? $extra : number_format( (float) $base + (float) $extra, 2, '.', '' ), 'currency' => $data['currency'] ?? '', 'modifiers' => $clean, 'source_notes' => $notes );
            }
        }
    }
    return $rows;
}

function yatoon_import_restro_groups( $r ) {
    if ( empty( $r['addonprices'] ) ) { return empty( $r['addons'] ) ? array() : new WP_Error( 'options', __( 'Export Add-on Prices, Max Add-ons and Add-ons Required together, or convert options to Yatoon JSON.', 'yatoon-menu-online-ordering' ) ); }
    $values = array();
    foreach ( array( 'maxaddons', 'addonsrequired' ) as $key ) {
        foreach ( explode( ' | ', $r[ $key ] ?? '' ) as $segment ) { $pair = explode( '=>', $segment, 2 ); if ( 2 === count( $pair ) ) { $values[ $key ][ trim( $pair[0] ) ] = trim( $pair[1] ); } }
    }
    $groups = array();
    foreach ( explode( ' | ', $r['addonprices'] ) as $segment ) {
        $pair = explode( ': ', $segment, 2 ); if ( 2 !== count( $pair ) ) { return new WP_Error( 'options', __( 'Ambiguous RestroPress add-on export. Convert it to the options JSON template.', 'yatoon-menu-online-ordering' ) ); }
        $name = trim( $pair[0] ); $opts = array();
        if ( ! isset( $values['maxaddons'][ $name ], $values['addonsrequired'][ $name ] ) ) { return new WP_Error( 'options', __( 'RestroPress option limits/requirements are missing. Export all add-on columns.', 'yatoon-menu-online-ordering' ) ); }
        foreach ( explode( ', ', $pair[1] ) as $value ) {
            if ( ! preg_match( '/^(.+)=(\d+(?:\.\d{1,2})?)$/D', trim( $value ), $m ) ) { return new WP_Error( 'options', __( 'Variable add-on prices or ambiguous labels need conversion to the options JSON template.', 'yatoon-menu-online-ordering' ) ); }
            $opts[] = array( 'name' => $m[1], 'price' => $m[2] );
        }
        $groups[] = array( 'name' => $name, 'max' => $values['maxaddons'][ $name ], 'required' => in_array( strtolower( $values['addonsrequired'][ $name ] ), array( 'yes', '1', 'true' ), true ), 'options' => $opts );
    }
    return yatoon_import_groups( $groups );
}

function yatoon_import_date( $value, $settings ) {
    if ( ! is_string( $value ) || false !== strpos( $value, "\0" ) ) { return new WP_Error( 'date', __( 'Use a date string without control characters.', 'yatoon-menu-online-ordering' ) ); }
    $value = trim( yatoon_import_text( $value ) );
    try { $tz = new DateTimeZone( $settings['timezone'] ?? wp_timezone_string() ); } catch ( Exception $e ) { return new WP_Error( 'date', __( 'Choose a valid source timezone.', 'yatoon-menu-online-ordering' ) ); }
    $formats = array( '!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d', '!Y-m-d\TH:i:sP', '!Y-m-d\TH:i:s.uP', '!Y-m-d\TH:i:s' );
    if ( 'dmy' === ( $settings['date_format'] ?? '' ) ) { $formats = array( '!d/m/Y H:i:s', '!d/m/Y H:i', '!d/m/Y' ); }
    if ( 'mdy' === ( $settings['date_format'] ?? '' ) ) { $formats = array( '!m/d/Y H:i:s', '!m/d/Y H:i', '!m/d/Y' ); }
    if ( 'iso' === ($settings['date_format'] ?? 'iso') && 'Z' === substr($value,-1) ) { $formats = array('!Y-m-d\TH:i:s\Z','!Y-m-d\TH:i:s.u\Z'); $tz = new DateTimeZone('UTC'); }
    foreach ( $formats as $format ) {
        $date = DateTimeImmutable::createFromFormat( $format, $value, $tz ); $errors = DateTimeImmutable::getLastErrors();
        if ( $date && ( false === $errors || ( ! $errors['warning_count'] && ! $errors['error_count'] ) ) && $date->format( substr( $format, 1 ) ) === $value ) { return $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ); }
    }
    return new WP_Error( 'date', __( 'Use an exact date matching the selected format. ISO examples: 2026-10-22 14:30:00 or 2026-10-22T14:30:00+00:00.', 'yatoon-menu-online-ordering' ) );
}
