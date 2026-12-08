<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin stores orders, reservations and jobs in its own tables; they must be read and written live, so object caching would serve stale data.
defined('ABSPATH') || exit;
require_once __DIR__ . '/table-namespace.php';

function yatoon_menu_create_tables() {
    global $wpdb;

    $charset = $wpdb->get_charset_collate();
    $items   = $wpdb->prefix . 'yatoon_menu_items';
    $orders  = $wpdb->prefix . 'yatoon_menu_orders';
    $reservations = $wpdb->prefix . 'yatoon_reservations';

    $sql_items = "CREATE TABLE {$items} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(255) NOT NULL,
        description TEXT NULL,
        translations_json LONGTEXT NULL,
        price DECIMAL(10,2) NOT NULL DEFAULT 0,
        category VARCHAR(100) DEFAULT '',
        image_url TEXT NULL,
        sort_order INT DEFAULT 0,
        active TINYINT(1) DEFAULT 1,
        featured TINYINT(1) DEFAULT 0,
        modifiers_json LONGTEXT NULL,
        availability_json LONGTEXT NULL,
        stock_qty INT DEFAULT -1,
        max_per_order INT DEFAULT 10,
        tags VARCHAR(255) DEFAULT '',
        location_keys VARCHAR(255) DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id)
    ) ENGINE=InnoDB {$charset};";

    // PRO: includes payment_intent_id for Stripe webhook recovery
    $sql_orders = "CREATE TABLE {$orders} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        order_number VARCHAR(20) NOT NULL,
        customer_id BIGINT UNSIGNED DEFAULT 0,
        customer_name VARCHAR(255) NOT NULL,
        customer_phone VARCHAR(50) DEFAULT '',
        customer_email VARCHAR(255) DEFAULT '',
        items_json LONGTEXT NOT NULL,
        subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
        discount_total DECIMAL(10,2) NOT NULL DEFAULT 0,
        tax_total DECIMAL(10,2) NOT NULL DEFAULT 0,
        tip_total DECIMAL(10,2) NOT NULL DEFAULT 0,
        service_total DECIMAL(10,2) NOT NULL DEFAULT 0,
        total DECIMAL(10,2) NOT NULL DEFAULT 0,
        notes TEXT NULL,
        fulfillment_type VARCHAR(20) DEFAULT 'pickup',
        pickup_slot VARCHAR(120) DEFAULT '',
        payment_method VARCHAR(50) DEFAULT 'cash',
        payment_status VARCHAR(30) DEFAULT 'pending',
        payment_intent_id VARCHAR(100) DEFAULT '',
        coupon_code VARCHAR(100) DEFAULT '',
        tracking_token VARCHAR(64) DEFAULT '',
        location_name VARCHAR(255) DEFAULT '',
        status VARCHAR(30) DEFAULT 'new',
        notified_ready TINYINT(1) DEFAULT 0,
        order_meta LONGTEXT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        source VARCHAR(40) DEFAULT '',
        external_ref VARCHAR(100) DEFAULT '',
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY order_number (order_number),
        KEY customer_id (customer_id),
        KEY status (status),
        KEY status_created (status,created_at,id),
        KEY created_id (created_at,id),
        KEY payment_intent_id (payment_intent_id),
        KEY tracking_token (tracking_token),
        KEY source_ref (source,external_ref),
        KEY updated_id (updated_at,id)
    ) ENGINE=InnoDB {$charset};";

    $sql_reservations = "CREATE TABLE {$reservations} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        reservation_number VARCHAR(20) NOT NULL,
        customer_name VARCHAR(255) NOT NULL,
        customer_phone VARCHAR(50) DEFAULT '',
        customer_email VARCHAR(255) DEFAULT '',
        party_size INT DEFAULT 2,
        reservation_date DATE NOT NULL,
        reservation_time VARCHAR(20) NOT NULL,
        location_key VARCHAR(80) DEFAULT '',
        location_name VARCHAR(255) DEFAULT '',
        notes TEXT NULL,
        status VARCHAR(30) DEFAULT 'pending',
        table_label VARCHAR(120) DEFAULT '',
        seated_at DATETIME NULL,
        updated_at DATETIME NULL,
        duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 90,
        buffer_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 15,
        hold_expires_at DATETIME NULL,
        booking_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
        notification_version BIGINT UNSIGNED NULL,
        notification_updated_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY reservation_number (reservation_number),
        KEY reservation_date (reservation_date),
        KEY reservation_window (location_key,reservation_date,status),
        KEY reservation_expiry (status,hold_expires_at),
        KEY status (status)
    ) ENGINE=InnoDB {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql_items);
    dbDelta($sql_orders);
    dbDelta($sql_reservations);
    dbDelta("CREATE TABLE {$wpdb->prefix}yatoon_notification_jobs (
        job_key VARCHAR(64) NOT NULL,
        order_id BIGINT UNSIGNED NOT NULL,
        channel VARCHAR(30) NOT NULL,
        state VARCHAR(20) NOT NULL DEFAULT 'pending',
        attempts INT NOT NULL DEFAULT 0,
        next_attempt DATETIME NOT NULL,
        last_error TEXT NULL,
        PRIMARY KEY  (job_key),
        KEY next_attempt (next_attempt),
        KEY order_id (order_id)
    ) ENGINE=InnoDB {$charset};");
}

function yatoon_menu_seed_defaults() {
    global $wpdb;

    $table = esc_sql($wpdb->prefix . 'yatoon_menu_items');
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- One-time seed count against a fixed plugin table derived from $wpdb->prefix.
    $count = (int) $wpdb->get_var('SELECT COUNT(*) FROM `' . $table . '`'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom menu table seed count; table name is derived from $wpdb->prefix.
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

    if ($count > 0) {
        return;
    }

    $items = [
        [
            'name'        => 'Red Curry',
            'description' => 'Thai curry dish with sliced carrots, broccoli, peppers, mushrooms, snow peas, zucchini, and bamboo shoots.',
            'price'       => 12.50,
            'category'    => 'Entrees',
            'sort_order'  => 1,
            'modifiers'   => [
                [
                    'name'     => 'Rice',
                    'required' => true,
                    'max'      => 1,
                    'options'  => [
                        ['name' => 'Steamed Rice', 'price' => 0],
                        ['name' => 'Fried Rice', 'price' => 1.5],
                        ['name' => 'Noodles', 'price' => 2],
                    ],
                ],
            ],
        ],
        [
            'name'        => 'Teriyaki Chicken',
            'description' => 'Teriyaki chicken with vegetables and your choice of side.',
            'price'       => 12.50,
            'category'    => 'Entrees',
            'sort_order'  => 2,
            'modifiers'   => [
                [
                    'name'     => 'Side',
                    'required' => true,
                    'max'      => 1,
                    'options'  => [
                        ['name' => 'Steamed Rice', 'price' => 0],
                        ['name' => 'Fried Rice', 'price' => 1],
                    ],
                ],
            ],
        ],
        [
            'name'        => "General Tso's Chicken",
            'description' => 'Lightly fried chicken tossed in house sweet general sauce.',
            'price'       => 12.50,
            'category'    => 'Entrees',
            'sort_order'  => 3,
            'modifiers'   => [],
        ],
    ];

    foreach ($items as $item) {
        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $table,
            [
                'name'             => $item['name'],
                'description'      => $item['description'],
                'price'            => $item['price'],
                'category'         => $item['category'],
                'sort_order'       => $item['sort_order'],
                'active'           => 1,
                'featured'         => 0,
                'modifiers_json'   => wp_json_encode($item['modifiers']),
                'availability_json'=> wp_json_encode([]),
                'stock_qty'        => -1,
                'max_per_order'    => 10,
            ],
            ['%s', '%s', '%f', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%d']
        );
    }
}

function yatoon_menu_run_migrations() {
    if ( ! yatoon_menu_rename_shared_tables() ) { return; }
    if ('2' === get_option('yatoon_menu_namespace_schema') && get_option('yatoon_menu_schema_version', '') === YATOON_MENU_VERSION
        && (!function_exists('yatoon_payment_install_schema') || get_option('yatoon_menu_payment_schema_version','') === YATOON_MENU_VERSION)
        && get_option('yatoon_menu_translation_schema_version', '') === YATOON_MENU_VERSION
        && yatoon_orders_sync_columns()) { return; }
    global $wpdb;

    yatoon_menu_create_tables();
    $items  = $wpdb->prefix . 'yatoon_menu_items';
    $orders = $wpdb->prefix . 'yatoon_menu_orders';
    $reservations = $wpdb->prefix . 'yatoon_reservations';

    yatoon_maybe_add_column($items, 'translations_json',  'ALTER TABLE `' . esc_sql($items) . '` ADD COLUMN `translations_json` LONGTEXT NULL AFTER `description`');
    yatoon_maybe_add_column($items, 'featured',           'ALTER TABLE `' . esc_sql($items)  . '` ADD COLUMN `featured` TINYINT(1) DEFAULT 0 AFTER `active`');
    yatoon_maybe_add_column($items, 'modifiers_json',     'ALTER TABLE `' . esc_sql($items)  . '` ADD COLUMN `modifiers_json` LONGTEXT NULL AFTER `featured`');
    yatoon_maybe_add_column($items, 'availability_json',  'ALTER TABLE `' . esc_sql($items)  . '` ADD COLUMN `availability_json` LONGTEXT NULL AFTER `modifiers_json`');
    yatoon_maybe_add_column($items, 'stock_qty',          'ALTER TABLE `' . esc_sql($items)  . '` ADD COLUMN `stock_qty` INT DEFAULT -1 AFTER `availability_json`');
    yatoon_maybe_add_column($items, 'max_per_order',      'ALTER TABLE `' . esc_sql($items)  . '` ADD COLUMN `max_per_order` INT DEFAULT 10 AFTER `stock_qty`');
    yatoon_maybe_add_column($items, 'tags',               'ALTER TABLE `' . esc_sql($items)  . '` ADD COLUMN `tags` VARCHAR(255) DEFAULT \'\' AFTER `max_per_order`');
    yatoon_maybe_add_column($items, 'location_keys',      'ALTER TABLE `' . esc_sql($items)  . '` ADD COLUMN `location_keys` VARCHAR(255) DEFAULT \'\' AFTER `tags`');

    yatoon_maybe_add_column($orders, 'customer_id',       'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `customer_id` BIGINT UNSIGNED DEFAULT 0 AFTER `order_number`');
    yatoon_maybe_add_column($orders, 'subtotal',          'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER `items_json`');
    yatoon_maybe_add_column($orders, 'discount_total',    'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `discount_total` DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER `subtotal`');
    yatoon_maybe_add_column($orders, 'tax_total',         'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `tax_total` DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER `discount_total`');
    yatoon_maybe_add_column($orders, 'tip_total',         'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `tip_total` DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER `tax_total`');
    yatoon_maybe_add_column($orders, 'service_total',     'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `service_total` DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER `tip_total`');
    yatoon_maybe_add_column($orders, 'fulfillment_type',  'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `fulfillment_type` VARCHAR(20) DEFAULT \'pickup\' AFTER `notes`');
    yatoon_maybe_add_column($orders, 'pickup_slot',       'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `pickup_slot` VARCHAR(120) DEFAULT \'\' AFTER `fulfillment_type`');
    yatoon_maybe_add_column($orders, 'payment_method',    'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `payment_method` VARCHAR(50) DEFAULT \'cash\' AFTER `pickup_slot`');
    yatoon_maybe_add_column($orders, 'payment_status',    'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `payment_status` VARCHAR(30) DEFAULT \'pending\' AFTER `payment_method`');
    yatoon_maybe_add_column($orders, 'payment_intent_id', 'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `payment_intent_id` VARCHAR(100) DEFAULT \'\' AFTER `payment_status`');
    yatoon_maybe_add_column($orders, 'coupon_code',       'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `coupon_code` VARCHAR(100) DEFAULT \'\' AFTER `payment_intent_id`');
    yatoon_maybe_add_column($orders, 'tracking_token',    'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `tracking_token` VARCHAR(64) DEFAULT \'\' AFTER `coupon_code`');
    yatoon_maybe_add_column($orders, 'location_name',     'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `location_name` VARCHAR(255) DEFAULT \'\' AFTER `coupon_code`');
    yatoon_maybe_add_column($orders, 'order_meta',        'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `order_meta` LONGTEXT NULL AFTER `notified_ready`');
    // Integrations (POS, delivery platforms): where an order came from, its reference there, and when it last changed.
    yatoon_maybe_add_column($orders, 'source',            'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `source` VARCHAR(40) DEFAULT \'\' AFTER `created_at`');
    yatoon_maybe_add_column($orders, 'external_ref',      'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `external_ref` VARCHAR(100) DEFAULT \'\' AFTER `source`');
    yatoon_maybe_add_column($orders, 'updated_at',        'ALTER TABLE `' . esc_sql($orders) . '` ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `external_ref`');
    yatoon_maybe_add_column($reservations, 'table_label', 'ALTER TABLE `' . esc_sql($reservations) . '` ADD COLUMN `table_label` VARCHAR(120) DEFAULT \'\' AFTER `status`');
    yatoon_maybe_add_column($reservations, 'seated_at',   'ALTER TABLE `' . esc_sql($reservations) . '` ADD COLUMN `seated_at` DATETIME NULL AFTER `table_label`');
    yatoon_maybe_add_column($reservations, 'updated_at',  'ALTER TABLE `' . esc_sql($reservations) . '` ADD COLUMN `updated_at` DATETIME NULL AFTER `seated_at`');

    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $reservations)) !== $reservations) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        yatoon_menu_create_tables();
    }
    yatoon_menu_create_tables();
    foreach (['yatoon_menu_items','yatoon_menu_orders','yatoon_reservations','yatoon_notification_jobs'] as $suffix) {
        $table = $wpdb->prefix . $suffix;
        $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s', $table));
        if (!$status) { return; }
        if (strtolower((string) $status->Engine) !== 'innodb' && $wpdb->query('ALTER TABLE `' . esc_sql($table) . '` ENGINE=InnoDB') === false) { return; }
    }
    if (function_exists('yatoon_payment_install_schema')) {
        if (!yatoon_payment_install_schema()) { return; }
        update_option('yatoon_menu_payment_schema_version',YATOON_MENU_VERSION,false);
    }
    update_option('yatoon_menu_schema_version', YATOON_MENU_VERSION, false);
    update_option('yatoon_menu_translation_schema_version', YATOON_MENU_VERSION, false);
    $columns = $wpdb->get_col('SHOW COLUMNS FROM `' . esc_sql($orders) . '`'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Table name from $wpdb->prefix.
    if (!array_diff(array('source', 'external_ref', 'updated_at'), (array) $columns)) {
        update_option('yatoon_menu_order_sync_schema', '1', true);
        update_option('yatoon_menu_namespace_schema', '2', false);
    }
}
add_action('init', 'yatoon_menu_run_migrations', 5);

/** Whether the orders table has the source, external_ref and updated_at columns. */
function yatoon_orders_sync_columns() {
    return '1' === (string) get_option('yatoon_menu_order_sync_schema', '');
}

function yatoon_maybe_add_column($table, $column, $sql) {
    global $wpdb;

    $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    if (!$table_exists) {
        return;
    }

    $safe_table = esc_sql($table);
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration SQL uses fixed plugin schema definitions and a plugin table name derived from $wpdb->prefix.
    $exists = $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM `' . $safe_table . '` LIKE %s', $column)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Schema migration check; table name is derived from $wpdb->prefix.
    if (!$exists) {
        $wpdb->query($sql); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration SQL is assembled from fixed plugin schema definitions.
    }
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
}

function yatoon_setting($key, $default = '') {
    if (function_exists('yatoon_security_is_protected_setting') && yatoon_security_is_protected_setting($key) && !yatoon_security_can_use_pro_features()) {
        return yatoon_security_default_for_locked_setting($key, $default);
    }

    return get_option('yatoon_menu_' . $key, $default);
}

function yatoon_parse_delivery_zones($raw = null) {
    $raw   = $raw === null ? yatoon_setting('delivery_zones', '') : $raw;
    $lines = preg_split('/\r\n|\r|\n/', trim((string) $raw));
    $zones = [];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        $parts   = array_map('trim', explode('|', $line));
        $name    = sanitize_text_field($parts[0] ?? '');
        $matches = array_filter(array_map('sanitize_text_field', array_map('trim', explode(',', $parts[1] ?? ''))));

        if ($name === '' || empty($matches)) {
            continue;
        }

        $zones[] = [
            'name'    => $name,
            'matches' => array_values($matches),
            'minimum' => max(0, (float) ($parts[2] ?? 0)),
            'fee'     => max(0, (float) ($parts[3] ?? yatoon_setting('delivery_fee', 0))),
            'eta'     => sanitize_text_field($parts[4] ?? ''),
        ];
    }

    return $zones;
}

function yatoon_delivery_zones_to_text($zones) {
    $lines = [];

    foreach ((array) $zones as $zone) {
        $lines[] = implode('|', [
            sanitize_text_field($zone['name'] ?? ''),
            implode(',', array_map('sanitize_text_field', (array) ($zone['matches'] ?? []))),
            max(0, (float) ($zone['minimum'] ?? 0)),
            max(0, (float) ($zone['fee'] ?? 0)),
            sanitize_text_field($zone['eta'] ?? ''),
        ]);
    }

    return implode("\n", array_filter($lines));
}

function yatoon_match_delivery_zone($address, $postal_code = '') {
    $postal = strtoupper(preg_replace('/[\s-]+/','',trim((string)$postal_code)));
    if ($postal === '' || !preg_match('/^[A-Z0-9]{2,12}$/',$postal)) { return null; }
    foreach (yatoon_parse_delivery_zones() as $zone) {
        foreach ($zone['matches'] as $match) {
            $rule = strtoupper(preg_replace('/[\s-]+/','',trim($match)));
            if ($rule === $postal) { return $zone; }
            if (substr($rule,-1) === '*' && strlen($rule) >= 3 && strpos($postal,substr($rule,0,-1)) === 0) { return $zone; }
        }
    }
    return null;
}

function yatoon_get_table_labels() { return []; }

function yatoon_is_qr_table_label($label) { return false; }

function yatoon_format_table_label($label) {
    $label = trim((string) $label);
    if ($label === '') {
        return '';
    }

    return preg_match('/\b(table|spot|patio|bar|seat)\b/i', $label) ? $label : 'Table ' . $label;
}

function yatoon_ordering_page_url() {
    $page_id = absint(yatoon_setting('ordering_page_id', 0));
    if ($page_id) {
        $permalink = get_permalink($page_id);
        if ($permalink) {
            return $permalink;
        }
    }

    return home_url('/');
}

function yatoon_parse_locations($raw = null) { return ['main'=>['key'=>'main','name'=>yatoon_setting('location_name','Main Location'),'hours'=>yatoon_setting('business_hours',''),'address'=>yatoon_setting('restaurant_address','')]]; }

function yatoon_current_location_key() {
    $locations = yatoon_parse_locations();
    $requested = isset($_GET['yatoon_location']) ? sanitize_key(wp_unslash($_GET['yatoon_location'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public menu location selector.
    if ($requested && isset($locations[$requested])) {
        return $requested;
    }

    return array_key_first($locations);
}

function yatoon_get_location($key = '') {
    $locations = yatoon_parse_locations();
    $key = $key ? sanitize_key($key) : yatoon_current_location_key();
    return $locations[$key] ?? reset($locations);
}

function yatoon_parse_closed_dates($raw = null) {
    $raw      = $raw === null ? yatoon_setting('closed_dates', '') : $raw;
    $lines    = preg_split('/\r\n|\r|\n/', trim((string) $raw));
    $closures = [];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        $parts = array_map('trim', explode('|', $line, 2));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $parts[0] ?? '')) {
            continue;
        }

        $closures[$parts[0]] = sanitize_text_field($parts[1] ?? '');
    }

    return $closures;
}

function yatoon_closed_message_for_today() {
    $today    = wp_date('Y-m-d');
    $closures = yatoon_parse_closed_dates();

    if (!array_key_exists($today, $closures)) {
        return '';
    }

    return $closures[$today] ?: yatoon_setting('closed_message', 'Online ordering is closed today. Please choose another day.');
}

function yatoon_get_menu_items($include_hidden = false) {
    global $wpdb;

    $table = esc_sql($wpdb->prefix . 'yatoon_menu_items');
    $sql   = 'SELECT * FROM `' . $table . '`';
    if (!$include_hidden) {
        $sql .= ' WHERE active=1';
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';

    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table query assembled from fixed clauses.
    $items = $wpdb->get_results($sql); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom menu table query; SQL contains only a fixed plugin table name and fixed clauses.
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $prepared = array_map('yatoon_prepare_menu_item', $items);
    if (!$include_hidden) {
        $location_key = yatoon_current_location_key();
        $prepared = array_values(array_filter($prepared, static function ($item) use ($location_key) {
            return !yatoon_menu_category_is_hidden($item->category) && (empty($item->location_keys) || in_array($location_key, $item->location_keys, true));
        }));
    }

    return $prepared;
}

/** A request-local display snapshot; callers receive independent mutable objects. */
function yatoon_get_display_menu_items() {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return yatoon_get_menu_items();
    }
    static $snapshots = array();
    $key = get_current_blog_id() . '|' . yatoon_current_location_key();
    if (!isset($snapshots[$key])) {
        $snapshots[$key] = yatoon_get_menu_items();
        if (function_exists('wp_prime_option_caches')) {
            $options = array();
            foreach ($snapshots[$key] as $item) {
                if (!empty($item->image_url)) { $options[] = 'yatoon_menu_image_focus_' . (int) $item->id; }
            }
            wp_prime_option_caches($options);
        }
    }
    // Prepared modifiers/translations are arrays; PHP copies them on write after cloning.
    return array_map(static function ($item) { return clone $item; }, $snapshots[$key]);
}

function yatoon_get_all_items() {
    return yatoon_get_menu_items(true);
}

function yatoon_get_menu_item($id) {
    global $wpdb;

    $table = esc_sql($wpdb->prefix . 'yatoon_menu_items');
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table name is derived from $wpdb->prefix.
    $item  = $wpdb->get_row($wpdb->prepare('SELECT * FROM `' . $table . '` WHERE id=%d', $id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom menu table; table name is derived from $wpdb->prefix.
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    return $item ? yatoon_prepare_menu_item($item) : null;
}

function yatoon_prepare_menu_item($item) {
    if (!$item) {
        return null;
    }

    $item->price = yatoon_money_round($item->price);
    $item->modifiers_json    = $item->modifiers_json ?: '[]';
    $item->availability_json = $item->availability_json ?: '{}';
    $item->translations_json = isset($item->translations_json) ? $item->translations_json : '{}';
    $item->translations = yatoon_decode_json($item->translations_json, []);
    $item->modifiers         = yatoon_decode_json($item->modifiers_json, []);
    if(function_exists('yatoon_modifier_ids')){$item->modifiers=yatoon_modifier_ids($item->modifiers,$item->id??0);}
    foreach ($item->modifiers as &$group) { foreach ($group['options'] as &$option) { $option['price'] = yatoon_money_round($option['price'] ?? 0); } unset($option); } unset($group);
    $item->availability      = yatoon_decode_json($item->availability_json, []);
    $item->stock_qty         = isset($item->stock_qty) ? (int) $item->stock_qty : -1;
    $item->max_per_order     = isset($item->max_per_order) ? (int) $item->max_per_order : 10;
    $item->tags              = isset($item->tags) ? array_filter(array_map('trim', explode(',', $item->tags))) : [];
    $item->location_keys     = isset($item->location_keys) ? array_filter(array_map('sanitize_key', array_map('trim', explode(',', $item->location_keys)))) : [];

    return $item;
}

function yatoon_get_featured_items() {
    $items = yatoon_get_menu_items();
    return array_values(array_filter($items, static function ($item) {
        return !empty($item->featured);
    }));
}

function yatoon_get_orders($limit = 50) {
    global $wpdb;

    $table  = esc_sql($wpdb->prefix . 'yatoon_menu_orders');
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table name is derived from $wpdb->prefix.
    $orders = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom order table.
        $wpdb->prepare('SELECT * FROM `' . $table . '` ORDER BY created_at DESC LIMIT %d', $limit)
    ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

    return array_map('yatoon_prepare_order', $orders);
}

function yatoon_get_order($id) {
    if ( yatoon_menu_namespace_error() ) { return null; }
    global $wpdb;

    $table = esc_sql($wpdb->prefix . 'yatoon_menu_orders');
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table name is derived from $wpdb->prefix.
    $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM `' . $table . '` WHERE id=%d', $id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom order table; table name is derived from $wpdb->prefix.
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    return $order ? yatoon_prepare_order($order) : null;
}

function yatoon_get_reservations($limit = 100) {
    global $wpdb;
    $table = esc_sql($wpdb->prefix . 'yatoon_reservations');
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Custom reservation table.
    $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM `' . $table . '` ORDER BY reservation_date DESC, reservation_time DESC LIMIT %d', $limit)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    return $rows ?: [];
}

function yatoon_get_reservation($id) {
    global $wpdb;
    $table = esc_sql($wpdb->prefix . 'yatoon_reservations');
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Custom reservation table.
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM `' . $table . '` WHERE id=%d', $id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
}

function yatoon_generate_reservation_number() {
    return 'R' . yatoon_generate_order_number();
}

function yatoon_get_order_by_number($number) {
    if ( yatoon_menu_namespace_error() ) { return null; }
    global $wpdb;

    $table = esc_sql($wpdb->prefix . 'yatoon_menu_orders');
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table name is derived from $wpdb->prefix.
    $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM `' . $table . '` WHERE order_number=%s LIMIT 1', $number)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom order table; table name is derived from $wpdb->prefix.
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    return $order ? yatoon_prepare_order($order) : null;
}

// PRO only: look up order by Stripe payment_intent_id (for webhook dedup)
function yatoon_get_order_by_payment_intent($payment_intent_id) {
    if ( yatoon_menu_namespace_error() ) { return null; }
    global $wpdb;

    $table = esc_sql($wpdb->prefix . 'yatoon_menu_orders');
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table name is derived from $wpdb->prefix.
    $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM `' . $table . '` WHERE payment_intent_id=%s LIMIT 1', $payment_intent_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom order table; table name is derived from $wpdb->prefix.
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    return $order ? yatoon_prepare_order($order) : null;
}

function yatoon_get_orders_for_customer($user_id, $email = '') {
    global $wpdb;

    $table = esc_sql($wpdb->prefix . 'yatoon_menu_orders');

    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table name is derived from $wpdb->prefix.
    if ($user_id > 0) {
        $orders = $wpdb->get_results($wpdb->prepare('SELECT * FROM `' . $table . '` WHERE customer_id=%d ORDER BY created_at DESC LIMIT 25', $user_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom order table; table name is derived from $wpdb->prefix.
    } elseif ($email) {
        $orders = $wpdb->get_results($wpdb->prepare('SELECT * FROM `' . $table . '` WHERE customer_email=%s ORDER BY created_at DESC LIMIT 25', $email)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom order table; table name is derived from $wpdb->prefix.
    } else {
        $orders = [];
    }
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

    return array_map('yatoon_prepare_order', $orders);
}

function yatoon_prepare_order($order) {
    if (!$order) {
        return null;
    }

    $order->items      = yatoon_decode_json($order->items_json, []);
    $order->order_meta = yatoon_decode_json($order->order_meta ?: '{}', []);

    return $order;
}

function yatoon_decode_json($value, $default = []) {
    if (empty($value)) {
        return $default;
    }

    $decoded = json_decode((string) $value, true);
    return is_array($decoded) ? $decoded : $default;
}

function yatoon_generate_order_number() {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code  = '';

    for ($i = 0; $i < 8; $i++) {
        $code .= $chars[wp_rand(0, strlen($chars) - 1)];
    }

    return $code;
}

function yatoon_generate_unique_order_number() {
    do {
        $number = yatoon_generate_order_number();
        $exists = yatoon_get_order_by_number($number);
    } while ($exists);

    return $number;
}

function yatoon_user_favorites($user_id = 0) {
    $user_id = $user_id ?: get_current_user_id();
    if (!$user_id) {
        return [];
    }

    $favorites = get_user_meta($user_id, 'yatoon_favorites', true);
    return is_array($favorites) ? array_map('intval', $favorites) : [];
}

function yatoon_save_user_favorites($favorites, $user_id = 0) {
    $user_id = $user_id ?: get_current_user_id();
    if (!$user_id) {
        return false;
    }

    $favorites = array_values(array_unique(array_map('intval', $favorites)));
    update_user_meta($user_id, 'yatoon_favorites', $favorites);
    return true;
}

function yatoon_parse_coupon_rules() {
    $rules = preg_split('/\r\n|\r|\n/', (string) yatoon_setting('coupon_rules', yatoon_setting('coupons', '')));
    $out   = [];

    foreach ($rules as $rule) {
        $rule = trim($rule);
        if ($rule === '' || strpos($rule, '#') === 0) {
            continue;
        }

        $parts = array_map('trim', explode('|', $rule));
        if (count($parts) < 3) {
            continue;
        }

        $code       = strtoupper($parts[0]);
        $type       = strtolower($parts[1]) === 'percent' ? 'percent' : 'fixed';
        $out[$code] = [
            'code'    => $code,
            'type'    => $type,
            'amount'  => (float) $parts[2],
            'minimum' => isset($parts[3]) ? (float) $parts[3] : 0,
            'label'   => isset($parts[4]) ? $parts[4] : $code,
            'max_uses' => isset($parts[5]) ? max(0, (int) $parts[5]) : 0,
            'expires'  => (isset($parts[6]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $parts[6])) ? $parts[6] : '',
        ];
    }

    return $out;
}

function yatoon_get_coupon($code) {
    $code  = strtoupper(trim($code));
    $rules = yatoon_parse_coupon_rules();
    return $rules[$code] ?? null;
}
