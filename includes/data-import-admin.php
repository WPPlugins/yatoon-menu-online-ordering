<?php
/** Administrator-only migration UI and private archive downloads. */
defined( 'ABSPATH' ) || exit;

function yatoon_import_post( $key, $default = '' ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only after yatoon_data_import nonce verification in the page POST handler.
    return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : $default;
}

function yatoon_import_gloria_fetch( $key ) {
    if ( ! current_user_can( 'manage_options' ) ) { return new WP_Error( 'forbidden', __( 'Only administrators can connect a migration source.', 'yatoon-menu-online-ordering' ) ); }
    if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9._~+\/-]{6,256}$/D', $key ) ) { return new WP_Error( 'key', __( 'Enter the Fetch Menu integration key from GloriaFood.', 'yatoon-menu-online-ordering' ) ); }
    $response = wp_remote_get( 'https://pos.globalfoodsoft.com/pos/menu', array( 'timeout' => 20, 'redirection' => 0, 'limit_response_size' => 5242881, 'headers' => array( 'Authorization' => $key, 'Glf-Api-Version' => '2', 'Accept' => 'application/json' ) ) );
    if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return new WP_Error( 'fetch', __( 'GloriaFood could not return this menu. Check that the key uses the Fetch Menu template, or upload an exported JSON file.', 'yatoon-menu-online-ordering' ) ); }
    return wp_remote_retrieve_body( $response );
}

function yatoon_import_settings_from_post() {
    return array( 'source' => yatoon_import_post( 'import_source', 'generic' ), 'kind' => yatoon_import_post( 'import_kind', 'menu' ), 'store' => yatoon_import_post( 'import_store' ), 'currency' => strtoupper( yatoon_import_post( 'import_currency', yatoon_currency_code() ) ), 'decimal' => yatoon_import_post( 'import_decimal', 'dot' ), 'date_format' => yatoon_import_post( 'import_date_format', 'iso' ), 'timezone' => yatoon_import_post( 'import_timezone', wp_timezone_string() ), 'gloria_size' => yatoon_import_post( 'import_gloria_size', 'add' ) );
}

function yatoon_import_handle_post() {
    if ( ! current_user_can( 'manage_options' ) ) { return new WP_Error( 'forbidden', __( 'Only administrators can migrate data.', 'yatoon-menu-online-ordering' ) ); }
    check_admin_referer( 'yatoon_data_import' );
    $key = 'yatoon_data_import_' . get_current_user_id(); $action = yatoon_import_post( 'migration_action' );
    if ( 'discard' === $action ) { delete_transient( $key ); return 'The pending preview was discarded.'; }
    if ( in_array( $action, array( 'upload', 'fetch' ), true ) ) {
        $settings = yatoon_import_settings_from_post();
        if ( ! isset( yatoon_import_sources()[ $settings['source'] ] ) || ! in_array( $settings['kind'], array( 'menu', 'orders', 'customers' ), true ) || '' === $settings['store'] || ! yatoon_currency_supported( $settings['currency'] ) ) { return new WP_Error( 'settings', __( 'Choose a source, record type, currency and source store identifier.', 'yatoon-menu-online-ordering' ) ); }
        if ( 'fetch' === $action ) {
            if ( 'gloriafood' !== $settings['source'] || 'menu' !== $settings['kind'] ) { return new WP_Error( 'fetch', __( 'Fetch Menu connects only GloriaFood menu data. Upload report CSV files for customers or historical orders.', 'yatoon-menu-online-ordering' ) ); }
            $content = yatoon_import_gloria_fetch( yatoon_import_post( 'gloriafood_key' ) );
        } else {
            $file = $_FILES['migration_file'] ?? array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File metadata is type checked; only a bounded, verified uploaded file is read.
            if ( ! is_array( $file ) || ! isset( $file['error'], $file['size'], $file['tmp_name'] ) || ! is_int( $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_numeric( $file['size'] ) || $file['size'] > 5242880 || ! is_string( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) { return new WP_Error( 'file', __( 'Choose an uploaded CSV or JSON file no larger than 5 MB.', 'yatoon-menu-online-ordering' ) ); }
            $content = file_get_contents( $file['tmp_name'], false, null, 0, 5242881 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the verified PHP-uploaded temporary file, with a hard size bound.
        }
        if ( is_wp_error( $content ) ) { return $content; }
        $delimiter = yatoon_import_post( 'import_delimiter', ',' ); $delimiter = 'tab' === $delimiter ? "\t" : $delimiter;
        $parsed = yatoon_import_parse( $content, $settings['source'], $settings['kind'], $delimiter ); if ( is_wp_error( $parsed ) ) { return $parsed; }
        $mapping = 'csv' === $parsed['type'] ? yatoon_import_auto_mapping( $parsed['header'], $settings['kind'] ) : array();
        $draft = array( 'parsed' => $parsed, 'settings' => $settings, 'mapping' => $mapping, 'token' => wp_generate_password( 32, false, false ) );
        if ( 'csv' !== $parsed['type'] ) { $preview = yatoon_import_preview( $parsed, $mapping, $settings ); if ( is_wp_error( $preview ) ) { return $preview; } $draft['preview'] = $preview; }
        if ( ! set_transient( $key, $draft, HOUR_IN_SECONDS ) ) { return new WP_Error( 'save', __( 'The private preview could not be saved. No records were imported.', 'yatoon-menu-online-ordering' ) ); }
        return 'Review the source, columns and records below. Nothing has been imported yet.';
    }
    $draft = get_transient( $key ); $token = yatoon_import_post( 'import_token' );
    if ( ! is_array( $draft ) || ! is_string( $draft['token'] ?? null ) || ! hash_equals( $draft['token'], $token ) ) { return new WP_Error( 'expired', __( 'The preview expired or was replaced. Upload the file again.', 'yatoon-menu-online-ordering' ) ); }
    if ( 'preview' === $action ) {
        $mapping = array();
        foreach ( yatoon_import_fields( $draft['settings']['kind'] ) as $field => $label ) { $mapping[ $field ] = yatoon_import_post( 'map_' . $field ); }
        $preview = yatoon_import_preview( $draft['parsed'], $mapping, $draft['settings'] ); if ( is_wp_error( $preview ) ) { return $preview; }
        $draft['mapping'] = $mapping; $draft['preview'] = $preview;
        if ( ! set_transient( $key, $draft, HOUR_IN_SECONDS ) ) { return new WP_Error( 'save', __( 'The preview could not be saved.', 'yatoon-menu-online-ordering' ) ); }
        return 'Review the normalized records and all warnings before confirming.';
    }
    if ( 'commit' !== $action || '1' !== yatoon_import_post( 'confirm_migration' ) ) { return new WP_Error( 'confirm', __( 'Review and confirm this import first.', 'yatoon-menu-online-ordering' ) ); }
    // A user-scoped lock protects against two tabs reusing/replacing a draft.
    $lock = yatoon_acquire_lock( 'migration_preview|' . get_current_user_id(), 120 ); if ( is_wp_error( $lock ) ) { return $lock; }
    try {
        $current = get_transient( $key );
        if ( ! is_array( $current ) || ! hash_equals( $current['token'], $token ) || ! isset( $current['preview'] ) ) { return new WP_Error( 'expired', __( 'This preview is no longer available.', 'yatoon-menu-online-ordering' ) ); }
        $result = yatoon_import_commit( $current['preview'] ); if ( is_wp_error( $result ) ) { return $result; }
        $latest = get_transient( $key );
        if ( is_array( $latest ) && hash_equals( $latest['token'], $token ) ) { delete_transient( $key ); }
        return sprintf( 'Imported: %1$d. Already imported and kept: %2$d (including %3$d changed source records). Existing dishes and records were not overwritten.', $result['added'], $result['skipped'], $result['conflicts'] );
    } finally { yatoon_release_lock( $lock ); }
}

add_action( 'admin_menu', function() {
    add_submenu_page( 'yatoon-menu', __( 'Import & migration', 'yatoon-menu-online-ordering' ), __( 'Import & migration', 'yatoon-menu-online-ordering' ), 'manage_options', 'yatoon-menu-migration', 'yatoon_import_admin_page' );
}, 45 );

function yatoon_import_admin_page() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) ); }
    $message = ''; $error = '';
    if ( isset( $_POST['migration_action'] ) ) { check_admin_referer( 'yatoon_data_import' ); $result = yatoon_import_handle_post(); if ( is_wp_error( $result ) ) { $error = $result->get_error_message(); } else { $message = $result; } }
    $draft = get_transient( 'yatoon_data_import_' . get_current_user_id() );
    echo '<div class="wrap yatoon-wrap"><h1>' . esc_html__( 'Import & migration', 'yatoon-menu-online-ordering' ) . '</h1>';
    if ( function_exists( 'yatoon_workflow_menu_tabs' ) ) { yatoon_workflow_menu_tabs(); }
    if ( $error || $message ) { echo '<div class="notice ' . ( $error ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( $error ?: $message ) . '</p></div>'; }
    echo '<div class="yatoon-card"><p>' . esc_html__( 'Import menus, historical orders and customer contacts. New dishes stay hidden for review. Orders and contacts are private historical archives: they do not enter the kitchen, charge payments, send messages, award points, create accounts or grant marketing consent. Historical totals are not included in live sales reports.', 'yatoon-menu-online-ordering' ) . '</p><p>' . esc_html__( 'Up to 500 records and 5 MB per file. Split larger exports into files. Use the same source and store identifier across batches so source IDs remain unique. Existing records are kept on repeated imports, including records changed in the source.', 'yatoon-menu-online-ordering' ) . '</p></div>';
    echo '<div class="yatoon-card"><h2>' . esc_html__( '1. Choose a source and file', 'yatoon-menu-online-ordering' ) . '</h2><form method="post" enctype="multipart/form-data">'; wp_nonce_field( 'yatoon_data_import' );
    echo '<table class="form-table"><tr><th>' . esc_html__( 'Source', 'yatoon-menu-online-ordering' ) . '</th><td><select name="import_source">';
    foreach ( yatoon_import_sources() as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; } echo '</select></td></tr><tr><th>' . esc_html__( 'Data type', 'yatoon-menu-online-ordering' ) . '</th><td><select name="import_kind">';
    foreach ( array( 'menu' => 'Menu dishes', 'orders' => 'Historical orders', 'customers' => 'Customer contacts' ) as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; }
    echo '</select></td></tr>';
    foreach ( array( 'import_store' => array( 'Source store identifier', '', 'e.g. gloria-main-street. Keep it unchanged across files from this store.' ), 'import_currency' => array( 'Source currency', yatoon_currency_code(), 'Three-letter code. Menu currency must match the current store; historical order currencies are retained.' ), 'import_timezone' => array( 'Source timezone', wp_timezone_string(), 'Used only when dates do not contain a UTC offset.' ) ) as $name => $field ) {
        echo '<tr><th><label for="' . esc_attr( $name ) . '">' . esc_html( $field[0] ) . '</label></th><td><input id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $field[1] ) . '" required maxlength="160"><p class="description">' . esc_html( $field[2] ) . '</p></td></tr>';
    }
    foreach ( array( 'import_delimiter' => array( 'CSV separator', array( ',' => 'Comma', ';' => 'Semicolon', 'tab' => 'Tab' ) ), 'import_decimal' => array( 'Decimal separator', array( 'dot' => 'Point: 12.50', 'comma' => 'Comma: 12,50' ) ), 'import_date_format' => array( 'Date format', array( 'iso' => 'ISO: 2026-10-22 14:30:00', 'dmy' => 'Day/month/year: 22/10/2026 14:30', 'mdy' => 'Month/day/year: 10/22/2026 14:30' ) ), 'import_gloria_size' => array( 'GloriaFood size prices', array( 'add' => 'Add size amount to item base price', 'absolute' => 'Size amount is the full price' ) ) ) as $name => $field ) {
        echo '<tr><th>' . esc_html( $field[0] ) . '</th><td><select name="' . esc_attr( $name ) . '">'; foreach ( $field[1] as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; } echo '</select></td></tr>';
    }
    echo '<tr><th>' . esc_html__( 'CSV or JSON file', 'yatoon-menu-online-ordering' ) . '</th><td><input type="file" name="migration_file" accept=".csv,.json,text/csv,application/json"></td></tr></table><p><button class="button button-primary" name="migration_action" value="upload">' . esc_html__( 'Upload for preview', 'yatoon-menu-online-ordering' ) . '</button></p><details><summary>' . esc_html__( 'Or read a GloriaFood menu using its Fetch Menu key', 'yatoon-menu-online-ordering' ) . '</summary><p>' . esc_html__( 'Select GloriaFood and Menu dishes above. Create a Fetch Menu integration in GloriaFood under Others → 3rd party integrations → Enabled integrations. The key is used only for this read request and is not saved. Fetch Menu does not include historical orders, customer exports or usable photos.', 'yatoon-menu-online-ordering' ) . '</p><input type="password" name="gloriafood_key" autocomplete="off" value=""> <button class="button" name="migration_action" value="fetch">' . esc_html__( 'Read menu for preview', 'yatoon-menu-online-ordering' ) . '</button></details></form></div>';
    if ( is_array( $draft ) ) {
        echo '<div class="yatoon-card"><h2>' . esc_html__( '2. Review this import', 'yatoon-menu-online-ordering' ) . '</h2><p>' . esc_html( $draft['settings']['source'] . ' / ' . $draft['settings']['store'] . ' / ' . $draft['settings']['kind'] . ' / ' . $draft['settings']['currency'] ) . '</p>';
        if ( 'csv' === $draft['parsed']['type'] ) {
            echo '<form method="post">'; wp_nonce_field( 'yatoon_data_import' ); echo '<input type="hidden" name="import_token" value="' . esc_attr( $draft['token'] ) . '"><table class="form-table">';
            foreach ( yatoon_import_fields( $draft['settings']['kind'] ) as $field => $label ) {
                echo '<tr><th>' . esc_html( $label ) . '</th><td><select name="map_' . esc_attr( $field ) . '"><option value="">' . esc_html__( 'Not present / ignore', 'yatoon-menu-online-ordering' ) . '</option>';
                foreach ( $draft['parsed']['header'] as $i => $heading ) { echo '<option value="' . (int) $i . '" ' . selected( (string) ( $draft['mapping'][ $field ] ?? '' ), (string) $i, false ) . '>' . esc_html( $heading . ' — ' . yatoon_import_text( $draft['parsed']['rows'][0][ $i ] ?? '' ) ) . '</option>'; } echo '</select></td></tr>';
            }
            echo '</table><button class="button" name="migration_action" value="preview">' . esc_html__( 'Validate mapped records', 'yatoon-menu-online-ordering' ) . '</button></form>';
        }
        if ( isset( $draft['preview'] ) ) {
            $preview = $draft['preview'];
            foreach ( $preview['warnings'] as $warning ) { echo '<p class="notice notice-warning inline">' . esc_html( $warning ) . '</p>'; }
            foreach ( array_slice( $preview['errors'], 0, 30 ) as $row_error ) { echo '<p class="notice notice-error inline">' . esc_html( $row_error ) . '</p>'; }
            echo '<p>' . esc_html( sprintf( '%1$d valid records; %2$d errors. First 20 records shown.', count( $preview['rows'] ), count( $preview['errors'] ) ) ) . '</p>';
            foreach ( array_slice( $preview['rows'], 0, 20 ) as $entry ) {
                echo '<details><summary>' . esc_html( $entry['data']['name'] ?: $entry['data']['external_id'] ) . ' · ' . esc_html( $entry['data']['price'] ?? $entry['data']['total'] ?? $entry['data']['email'] ?? '' ) . '</summary>'; yatoon_import_record_details( $entry['data'], $draft['settings']['kind'] ); echo '</details>';
            }
            if ( ! $preview['errors'] && $preview['rows'] ) { echo '<form method="post">'; wp_nonce_field( 'yatoon_data_import' ); echo '<input type="hidden" name="import_token" value="' . esc_attr( $draft['token'] ) . '"><p><label><input type="checkbox" name="confirm_migration" value="1" required> ' . esc_html__( 'I reviewed the source, currency, prices and warnings. Add hidden dishes or historical records without overwriting existing data.', 'yatoon-menu-online-ordering' ) . '</label></p><button class="button button-primary" name="migration_action" value="commit">' . esc_html__( 'Confirm migration', 'yatoon-menu-online-ordering' ) . '</button></form>'; }
        }
        echo '<form method="post">'; wp_nonce_field( 'yatoon_data_import' ); echo '<p><button class="button" name="migration_action" value="discard">' . esc_html__( 'Discard pending preview', 'yatoon-menu-online-ordering' ) . '</button></p></form></div>';
    }
    echo '<div class="yatoon-card"><h2>' . esc_html__( 'Templates and source export help', 'yatoon-menu-online-ordering' ) . '</h2><p>' . esc_html__( 'Orderable/WPCafe menus: export WooCommerce Products, including variable parents and variations. RestroPress: export menu CSV with all add-on columns. GloriaFood: export customers and orders separately from Reports → Lists/List View as CSV. Excel XLS/XLSX files must first be saved as CSV UTF-8. Localized headings can be matched manually.', 'yatoon-menu-online-ordering' ) . '</p>';
    foreach ( array( 'menu', 'orders', 'customers' ) as $kind ) { $url = wp_nonce_url( admin_url( 'admin-post.php?action=yatoon_migration_template&kind=' . $kind ), 'yatoon_migration_template' ); echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( ucfirst( $kind ) . ' CSV template' ) . '</a> '; }
    echo '</div>'; yatoon_import_archive_ui(); echo '</div>';
}

function yatoon_import_record_details( $data, $kind ) {
    if ( ! is_array( $data ) ) { return; }
    $labels = yatoon_import_fields( $kind );
    $labels['source_notes'] = 'Review notes'; $labels['created_at'] = 'Order date (UTC)';
    echo '<table class="widefat"><tbody>';
    foreach ( $labels as $key => $label ) {
        if ( ! isset( $data[ $key ] ) || '' === $data[ $key ] || 'modifiers' === $key ) { continue; }
        echo '<tr><th style="width:30%">' . esc_html( $label ) . '</th><td style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html( yatoon_import_text( $data[ $key ], true ) ) . '</td></tr>';
    }
    echo '</tbody></table>';
    if ( 'menu' === $kind ) {
        foreach ( (array) json_decode( $data['modifiers_json'] ?? '[]', true ) as $group ) {
            echo '<p><strong>' . esc_html( $group['name'] ) . '</strong> · ' . esc_html( ! empty( $group['required'] ) ? 'Required' : 'Optional' ) . ' · ' . esc_html( 'Maximum choices: ' . $group['max'] ) . '<br>';
            foreach ( $group['options'] as $option ) { echo esc_html( $option['name'] . ' (+' . $option['price'] . ')' ) . '<br>'; } echo '</p>';
        }
    }
}

function yatoon_import_archive_ui() {
    echo '<div class="yatoon-card"><h2>' . esc_html__( 'Imported history and contacts', 'yatoon-menu-online-ordering' ) . '</h2>';
    if ( '1' !== get_option( 'yatoon_menu_import_schema' ) ) { echo '<p>' . esc_html__( 'No migration archive yet.', 'yatoon-menu-online-ordering' ) . '</p></div>'; return; }
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Administrator-only read-only archive navigation; every mutation/download verifies its own nonce.
    $kind = isset( $_GET['history_kind'] ) ? sanitize_key( wp_unslash( $_GET['history_kind'] ) ) : 'orders'; if ( ! in_array( $kind, array( 'menu', 'orders', 'customers' ), true ) ) { $kind = 'orders'; }
    $page = isset( $_GET['history_page'] ) ? max( 1, absint( $_GET['history_page'] ) ) : 1;
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    foreach ( array( 'menu', 'orders', 'customers' ) as $type ) { echo '<a class="button" href="' . esc_url( add_query_arg( array( 'page' => 'yatoon-menu-migration', 'history_kind' => $type ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( ucfirst( $type ) ) . '</a> '; }
    global $wpdb;
    $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id,source,source_store,record_type,external_id,payload,local_id FROM {$wpdb->prefix}yatoon_import_records WHERE record_type=%s ORDER BY id DESC LIMIT 51 OFFSET %d", $kind, min( 1000000, $page - 1 ) * 50 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Private paginated archive, using placeholders for filters.
    echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Source', 'yatoon-menu-online-ordering' ) . '</th><th>' . esc_html__( 'Source ID', 'yatoon-menu-online-ordering' ) . '</th><th>' . esc_html__( 'Record', 'yatoon-menu-online-ordering' ) . '</th></tr></thead><tbody>';
    foreach ( array_slice( $rows, 0, 50 ) as $row ) { $data = json_decode( $row->payload, true ); echo '<tr><td>' . esc_html( $row->source . ' / ' . $row->source_store ) . '</td><td>' . esc_html( $row->external_id ) . '</td><td><details><summary>' . esc_html( ($data['name'] ?? '') ?: (($data['order_number'] ?? '') ?: $row->external_id) ) . '</summary>'; yatoon_import_record_details( $data, $kind ); echo '</details></td></tr>'; }
    echo '</tbody></table><p>';
    foreach ( array( $page > 1 ? $page - 1 : 0 => 'Previous', count( $rows ) > 50 ? $page + 1 : 0 => 'Next' ) as $number => $label ) { if ( $number ) { echo '<a class="button" href="' . esc_url( add_query_arg( array( 'page' => 'yatoon-menu-migration', 'history_kind' => $kind, 'history_page' => $number ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( $label ) . '</a> '; } }
    $url = wp_nonce_url( admin_url( 'admin-post.php?action=yatoon_migration_export&kind=' . $kind ), 'yatoon_migration_export' );
    echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Download reference archive (JSON)', 'yatoon-menu-online-ordering' ) . '</a></p></div>';
}

add_action( 'admin_post_yatoon_migration_template', function() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) ); } check_admin_referer( 'yatoon_migration_template' );
    $kind = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : 'menu'; if ( ! in_array( $kind, array( 'menu', 'orders', 'customers' ), true ) ) { wp_die( esc_html__( 'Invalid data type.', 'yatoon-menu-online-ordering' ) ); }
    $stream = new SplTempFileObject(); $stream->fputcsv( array_keys( yatoon_import_fields( $kind ) ), ',', '"', '' ); $stream->rewind();
    nocache_headers(); header( 'Content-Type: text/csv; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="yatoon-' . $kind . '-template.csv"' );
    echo "\xEF\xBB\xBF"; while ( ! $stream->eof() ) { echo $stream->fgets(); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSV template headings, not HTML or request data.
    exit;
} );

add_action( 'admin_post_yatoon_migration_export', function() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) ); } check_admin_referer( 'yatoon_migration_export' );
    $kind = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : 'orders'; if ( ! in_array( $kind, array( 'menu', 'orders', 'customers' ), true ) || '1' !== get_option( 'yatoon_menu_import_schema' ) ) { wp_die( esc_html__( 'No archive for this data type.', 'yatoon-menu-online-ordering' ) ); }
    nocache_headers(); header( 'Content-Type: application/json; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="yatoon-' . $kind . '-archive.json"' ); header( 'X-Content-Type-Options: nosniff' );
    // Each entry retains its source identity; JSON is a reference archive, not a live order import.
    echo '{"format":"yatoon-history-archive-v1","kind":' . wp_json_encode( $kind ) . ',"records":['; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON response, escaped by wp_json_encode.
    global $wpdb; $last = 0; $first = true;
    do {
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id,source,source_store,payload FROM {$wpdb->prefix}yatoon_import_records WHERE record_type=%s AND id>%d ORDER BY id LIMIT 100", $kind, $last ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stream the private archive using prepared, bounded pagination.
        foreach ( $rows as $row ) { if ( ! $first ) { echo ','; } $first = false; $last = (int) $row->id; echo wp_json_encode( array( 'source' => $row->source, 'source_store' => $row->source_store, 'record' => json_decode( $row->payload, true ) ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Downloaded JSON, never rendered as HTML.
    } while ( count( $rows ) === 100 );
    echo ']}'; exit;
} );
