<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin stores orders, reservations and jobs in its own tables; they must be read and written live, so object caching would serve stale data.
defined('ABSPATH') || exit;
require_once __DIR__ . '/category-visibility.php';

function yatoon_menu_category_name($value) {
    $name = trim(preg_replace('/\s+/u', ' ', sanitize_text_field(is_scalar($value) ? (string) $value : '')));
    return preg_match('/^.{1,100}$/us', $name) ? $name : new WP_Error('category_name', __( 'Enter a category name between 1 and 100 characters.', 'yatoon-menu-online-ordering' ));
}

/** Categories remain strings in the existing items table; the option also keeps empty categories. */
function yatoon_menu_categories() {
    global $wpdb;
    $categories = [];
    foreach ((array) get_option('yatoon_menu_categories', []) as $name) {
        $name = yatoon_menu_category_name($name);
        if (!is_wp_error($name)) { $categories[$name] = ['name'=>$name, 'count'=>0]; }
    }
    $rows = $wpdb->get_results("SELECT CAST(category AS BINARY) AS category, COUNT(*) AS item_count FROM {$wpdb->prefix}yatoon_menu_items GROUP BY CAST(category AS BINARY) ORDER BY category");
    foreach ((array) $rows as $row) {
        $name = (string) $row->category !== '' ? (string) $row->category : 'Uncategorized';
        if (!isset($categories[$name])) { $categories[$name] = ['name'=>$name, 'count'=>0]; }
        $categories[$name]['count'] += (int) $row->item_count;
    }
    $ranks = array_flip((array)get_option('yatoon_menu_category_order', []));
    uksort($categories, static function($a,$b) use($ranks) { $rank = ($ranks[$a] ?? PHP_INT_MAX) <=> ($ranks[$b] ?? PHP_INT_MAX); return $rank ?: strnatcasecmp((string)$a,(string)$b); });
    return $categories;
}

/** Convert submitted numeric positions into category order, rejecting gaps and duplicates. */
function yatoon_menu_category_order_from_positions($names, $positions) {
    $names = array_values((array) $names);
    if (!is_array($positions) || count($positions) !== count($names) || array_keys($positions) !== array_keys($names)) {
        return new WP_Error('category_order', __( 'Enter one order number for every category.', 'yatoon-menu-online-ordering' ));
    }
    $ordered = [];
    foreach ($names as $index => $name) {
        $raw_position = $positions[$index] ?? '';
        if (!is_scalar($raw_position) || !preg_match('/^[1-9][0-9]*$/', (string) $raw_position)) {
            return new WP_Error('category_order', __( 'Order numbers must be whole numbers.', 'yatoon-menu-online-ordering' ));
        }
        $position = (int) $raw_position;
        if ($position < 1 || $position > count($names) || isset($ordered[$position - 1])) {
            return new WP_Error('category_order', __( 'Use every order number once, from 1 through the total number of categories.', 'yatoon-menu-online-ordering' ));
        }
        $ordered[$position - 1] = $name;
    }
    ksort($ordered);
    return array_values($ordered);
}

/** Identify the exact category names and order that the administrator edited. */
function yatoon_menu_category_order_snapshot($names) {
    return hash('sha256', wp_json_encode(array_values($names)));
}

/** Validate and save under the same lock as category changes. */
function yatoon_menu_save_category_order($positions, $snapshot) {
    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_menu')) { return 'error'; }
    $lock = yatoon_acquire_lock('menu_categories');
    if (is_wp_error($lock)) { return 'error'; }
    try {
        $names = array_column(yatoon_menu_categories(), 'name');
        if (!is_string($snapshot) || !hash_equals(yatoon_menu_category_order_snapshot($names), $snapshot)) { return 'stale'; }
        $ordered = yatoon_menu_category_order_from_positions($names, $positions);
        if (is_wp_error($ordered)) { return 'invalid'; }
        return update_option('yatoon_menu_category_order', $ordered, false) || get_option('yatoon_menu_category_order', []) === $ordered ? 'saved' : 'error';
    } finally {
        yatoon_release_lock($lock);
    }
}

function yatoon_menu_category_from_request($request, $choice = 'item_category_choice', $custom = 'item_category') {
    $selected = isset($request[$choice]) ? wp_unslash($request[$choice]) : '';
    return yatoon_menu_category_name($selected !== '' ? $selected : wp_unslash($request[$custom] ?? ''));
}

function yatoon_menu_category_cache_clear() {
    foreach (['yatoon_menu_categories', 'yatoon_menu_category_order', 'yatoon_menu_kitchen_category_units', 'yatoon_menu_hidden_categories', 'yatoon_menu_setup_dish_batches', 'alloptions', 'notoptions'] as $key) { wp_cache_delete($key, 'options'); }
}

function yatoon_menu_store_categories($names) {
    $names = array_values(array_unique($names));
    return update_option('yatoon_menu_categories', $names, false) || get_option('yatoon_menu_categories', []) === $names;
}

/** Rename/move every dish, including hidden dishes, without touching saved order snapshots. */
function yatoon_menu_category_change($action, $source, $target = '') {
    if (in_array($action,array('hide','show'),true)) { return yatoon_menu_category_visibility_change($action,$source); }
    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_menu')) { return new WP_Error('forbidden', __( 'You cannot manage menu categories.', 'yatoon-menu-online-ordering' )); }
    $source = yatoon_menu_category_name($source);
    if (is_wp_error($source)) { return $source; }
    if (!in_array($action, ['add','rename','delete'], true)) { return new WP_Error('category_action', __( 'Invalid category action.', 'yatoon-menu-online-ordering' )); }
    global $wpdb;
    $lock = yatoon_acquire_lock('menu_categories');
    if (is_wp_error($lock)) { return $lock; }
    $committed = false; $started = false;
    try {
        $categories = yatoon_menu_categories();
        $names = array_column($categories, 'name');
        if ($action === 'add') {
            foreach ($names as $name) { if (strcasecmp($source, $name) === 0) { return new WP_Error('category_exists', __( 'That category already exists.', 'yatoon-menu-online-ordering' )); } }
            $names[] = $source;
        } else {
            if (!isset($categories[$source])) { return new WP_Error('category_missing', __( 'This category has changed. Reload the page and try again.', 'yatoon-menu-online-ordering' )); }
            if ($action === 'rename' || $target !== '' || $categories[$source]['count'] > 0) {
                $target = yatoon_menu_category_name($target);
                if (is_wp_error($target)) { return new WP_Error('category_target', __( 'Choose where to move the dishes, or enter the new category name.', 'yatoon-menu-online-ordering' )); }
                if ($target === $source) { return new WP_Error('category_same', __( 'Choose a different category.', 'yatoon-menu-online-ordering' )); }
                if ($action === 'rename') {
                    foreach ($names as $name) { if ($name !== $source && strcasecmp($target, $name) === 0) { return new WP_Error('category_exists', __( 'That name already exists. Delete and move the dishes to merge categories.', 'yatoon-menu-online-ordering' )); } }
                } elseif (!isset($categories[$target]) && $target !== 'Uncategorized') { return new WP_Error('category_target', __( 'Choose an existing destination category.', 'yatoon-menu-online-ordering' )); }
            }
            $names = array_values(array_diff($names, [$source]));
            if ($action === 'rename' || $target !== '') { $names[] = $target; }
        }
        if ($wpdb->query('START TRANSACTION') === false) { return new WP_Error('category_save', __( 'Could not start saving categories.', 'yatoon-menu-online-ordering' )); }
        $started = true;
        if ($action !== 'add' && $target !== '') {
            if ($source === 'Uncategorized') {
                $moved = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}yatoon_menu_items SET category=%s WHERE CAST(category AS BINARY)=CAST(%s AS BINARY) OR category='' OR category IS NULL", $target, $source));
            } else {
                $moved = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}yatoon_menu_items SET category=%s WHERE CAST(category AS BINARY)=CAST(%s AS BINARY)", $target, $source));
            }
            if ($moved === false) { return new WP_Error('category_save', __( 'Category changes could not be saved. No dishes were deleted.', 'yatoon-menu-online-ordering' )); }
        }
        $weights = (array)get_option('yatoon_menu_kitchen_category_units',array());
        $order = (array)get_option('yatoon_menu_category_order',array());
        if ($action === 'rename') {
            if (array_key_exists($source,$weights)) { $weights[$target]=$weights[$source]; unset($weights[$source]); }
            $order=array_map(static function($name) use($source,$target){return $name===$source?$target:$name;},$order);
        } elseif ($action === 'delete') { unset($weights[$source]); $order=array_values(array_diff($order,array($source))); }
        if ((get_option('yatoon_menu_kitchen_category_units',array())!==$weights && !update_option('yatoon_menu_kitchen_category_units',$weights,false)) || (get_option('yatoon_menu_category_order',array())!==$order && !update_option('yatoon_menu_category_order',$order,false))) { return new WP_Error('category_save',__( 'Category settings could not be saved. Please retry.', 'yatoon-menu-online-ordering' )); }
        $hidden=(array)get_option('yatoon_menu_hidden_categories',array());
        if ($action!=='add') {
            $was_hidden=in_array($source,$hidden,true);
            $hidden=array_values(array_diff($hidden,array($source)));
            if ($action==='rename' && $was_hidden) { $hidden[]=$target; }
        }
        if (!yatoon_menu_store_hidden_categories($hidden) || !yatoon_menu_store_categories($names) || $wpdb->query('COMMIT') === false) { return new WP_Error('category_save', __( 'Category changes could not be saved. Please retry.', 'yatoon-menu-online-ordering' )); }
        $committed = true;
        return true;
    } finally {
        if ($started && !$committed) { $wpdb->query('ROLLBACK'); yatoon_menu_category_cache_clear(); }
        yatoon_release_lock($lock);
    }
}

function yatoon_menu_save_item($item_id, $data, $formats) {
    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_menu')) { return new WP_Error('forbidden', __( 'You cannot save menu items.', 'yatoon-menu-online-ordering' )); }
    $category = yatoon_menu_category_name($data['category']);
    if (is_wp_error($category)) { return $category; }
    global $wpdb;
    $inventory = yatoon_acquire_lock('checkout_inventory');if(is_wp_error($inventory)){return $inventory;}
    $lock = yatoon_acquire_lock('menu_categories');
    if (is_wp_error($lock)) { yatoon_release_lock($inventory); return $lock; }
    $committed = false; $started = false;
    try {
        $names = array_column(yatoon_menu_categories(), 'name');
        if (!empty($_POST['item_category_choice']) && !in_array($category, $names, true)) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the admin handler that calls this function.
         { return new WP_Error('category_changed', __( 'The selected category changed. Choose a category again.', 'yatoon-menu-online-ordering' )); }
        foreach ($names as $name) { if (strcasecmp($name,$category) === 0) { $category = $name; break; } }
        $data['category'] = $category;
        if ($item_id && isset($_POST['item_original_stock']) && isset($data['stock_qty']) && (int) $data['stock_qty'] === intval(wp_unslash($_POST['item_original_stock']))) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the calling admin handler.
            $stock_index=array_search('stock_qty',array_keys($data),true);unset($data['stock_qty']);if($stock_index!==false){unset($formats[$stock_index]);$formats=array_values($formats);}
        }
        if ($wpdb->query('START TRANSACTION') === false) { return new WP_Error('item_save', __( 'Could not start saving this item.', 'yatoon-menu-online-ordering' )); }
        $started = true;
        if ($item_id) { $ok = $wpdb->update($wpdb->prefix.'yatoon_menu_items', $data, ['id'=>$item_id], $formats, ['%d']); }
        else { $ok = $wpdb->insert($wpdb->prefix.'yatoon_menu_items', $data, $formats); $item_id = (int) $wpdb->insert_id; }
        if ($ok === false || !$item_id || !yatoon_menu_store_categories(array_merge($names, [$category])) || $wpdb->query('COMMIT') === false) { return new WP_Error('item_save', __( 'This item could not be saved. Please retry.', 'yatoon-menu-online-ordering' )); }
        $committed = true;
        $units = isset($_POST['item_kitchen_units']) && is_scalar($_POST['item_kitchen_units']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['item_kitchen_units']))) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the item editor handler that calls this function.
        if ($units !== null) {
            if ($units === '') { delete_option('yatoon_menu_kitchen_item_units_'.$item_id); }
            elseif (preg_match('/^\d{1,2}$/D',$units)) { update_option('yatoon_menu_kitchen_item_units_'.$item_id,max(0,min(20,(int)$units)),false); }
        }
        if(isset($_POST['image_focus_x'],$_POST['image_focus_y'])){ // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the calling admin handler.
            update_option('yatoon_menu_image_focus_'.$item_id,[max(0,min(100,intval(wp_unslash($_POST['image_focus_x'])))),max(0,min(100,intval(wp_unslash($_POST['image_focus_y']))))],false); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        }
        return (int) $item_id;
    } finally {
        if ($started && !$committed) { $wpdb->query('ROLLBACK'); yatoon_menu_category_cache_clear(); }
        yatoon_release_lock($lock);yatoon_release_lock($inventory);
    }
}

function yatoon_render_category_picker($current = '', $choice = 'item_category_choice', $custom = 'item_category', $id = 'yatoon-item-category', $required = true, $custom_value = '') {
    $categories = yatoon_menu_categories();
    if ($current !== '' && !isset($categories[$current])) { $categories[$current] = ['name'=>$current,'count'=>0]; }
    ?>
    <div class="yatoon-category-picker" data-category-required="<?php echo $required ? '1' : '0'; ?>">
      <label for="<?php echo esc_attr($id); ?>" class="screen-reader-text"><?php esc_html_e( 'Category', 'yatoon-menu-online-ordering' ); ?></label>
      <select id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($choice); ?>" class="yatoon-category-select">
        <option value=""><?php esc_html_e( '+ Add a new category…', 'yatoon-menu-online-ordering' ); ?></option>
        <?php foreach ($categories as $category) : $name = $category['name']; ?><option value="<?php echo esc_attr($name); ?>" <?php selected($current,$name); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?>
      </select>
      <label class="yatoon-category-new"><span><?php esc_html_e( 'New category name', 'yatoon-menu-online-ordering' ); ?></span><input type="text" name="<?php echo esc_attr($custom); ?>" maxlength="100" autocomplete="off" value="<?php echo esc_attr($custom_value); ?>" placeholder="<?php esc_attr_e( 'e.g. Main dishes', 'yatoon-menu-online-ordering' ); ?>"></label>
      <a href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-categories')); ?>" target="_blank" rel="noopener noreferrer" class="yatoon-category-manage"><?php esc_html_e( 'Manage categories', 'yatoon-menu-online-ordering' ); ?> <span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'yatoon-menu-online-ordering' ); ?></span></a>
    </div>
    <?php
}

add_action('admin_menu', 'yatoon_menu_categories_menu', 20);
function yatoon_menu_categories_menu() {
    $admin = current_user_can('manage_options');
    if (!$admin && !current_user_can('yatoon_manage_menu')) { return; }
    add_submenu_page($admin ? 'yatoon-menu' : 'yatoon-menu-items', 'Menu Categories', 'Categories', $admin ? 'manage_options' : 'yatoon_manage_menu', 'yatoon-menu-categories', 'yatoon_admin_categories_page');
}

function yatoon_admin_categories_page() {
    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_menu')) { return; }
    $message = '';
    if (isset($_POST['yatoon_category_action'])) {
        check_admin_referer('yatoon_menu_categories');
        $result = yatoon_menu_category_change(sanitize_key(wp_unslash($_POST['yatoon_category_action'])), sanitize_text_field(wp_unslash($_POST['category_name'] ?? '')), sanitize_text_field(wp_unslash($_POST['category_target'] ?? '')));
        $message = is_wp_error($result) ? $result->get_error_message() : 'Categories saved. Your dishes have been kept.';
        echo '<div class="notice '.(is_wp_error($result)?'notice-error':'notice-success').'"><p>'.esc_html($message).'</p></div>';
    }
    $categories = yatoon_menu_categories();
    if (isset($_GET['category_order_result'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice flag set by the nonce-checked save handler.
        $result = sanitize_key(wp_unslash($_GET['category_order_result'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ($result === 'saved') { echo '<div class="notice notice-success"><p>'.esc_html__('Category order saved.','yatoon-menu-online-ordering').'</p></div>'; }
        elseif ($result === 'invalid') { echo '<div class="notice notice-error"><p>'.esc_html__('Use each order number once, from 1 through the total number of categories.','yatoon-menu-online-ordering').'</p></div>'; }
        elseif ($result === 'stale') { echo '<div class="notice notice-error"><p>'.esc_html__('Categories changed while you were editing. Review the current order below and try again.','yatoon-menu-online-ordering').'</p></div>'; }
        elseif ($result === 'error') { echo '<div class="notice notice-error"><p>'.esc_html__('Category order could not be saved. Please retry.','yatoon-menu-online-ordering').'</p></div>'; }
    }
    ?>
    <div class="wrap yatoon-wrap yatoon-categories-page"><h1><?php esc_html_e( 'Menu categories', 'yatoon-menu-online-ordering' ); ?></h1><p><?php esc_html_e( 'Organize your dishes. Renaming a category updates all its dishes. Deleting a category moves its dishes; it never deletes them.', 'yatoon-menu-online-ordering' ); ?></p>
      <div class="yatoon-card"><h2><?php esc_html_e( 'Add a category', 'yatoon-menu-online-ordering' ); ?></h2><form method="post" class="yatoon-category-add-form"><?php wp_nonce_field('yatoon_menu_categories'); ?><label><?php esc_html_e( 'Category name', 'yatoon-menu-online-ordering' ); ?> <input type="text" name="category_name" required maxlength="100" placeholder="<?php esc_attr_e( 'e.g. Desserts', 'yatoon-menu-online-ordering' ); ?>"></label><button class="button button-primary" name="yatoon_category_action" value="add"><?php esc_html_e( 'Add category', 'yatoon-menu-online-ordering' ); ?></button></form></div>
      <?php if ($categories) : ?>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="yatoon-category-order-form" class="yatoon-category-order-form"><?php wp_nonce_field('yatoon_category_order'); ?><input type="hidden" name="action" value="yatoon_category_order_save"><input type="hidden" name="order_snapshot" value="<?php echo esc_attr(yatoon_menu_category_order_snapshot(array_column($categories, 'name'))); ?>"><button class="button button-primary" type="submit"><?php esc_html_e('Save category order','yatoon-menu-online-ordering'); ?></button><span id="yatoon-category-order-help"><?php esc_html_e('1 appears first. Change a number to move a category; the others shift automatically. Save when finished.','yatoon-menu-online-ordering'); ?></span><span id="yatoon-category-order-status" role="status" aria-live="polite" data-changed-message="<?php echo esc_attr__('Order updated. Save category order to apply your changes.','yatoon-menu-online-ordering'); ?>"></span></form>
      <?php endif; ?>
      <div class="yatoon-category-list">
      <?php foreach (array_values($categories) as $position => $category) : $name = $category['name']; ?>
      <section class="yatoon-card yatoon-category-card"><h2><?php echo esc_html($name); ?> <small><?php echo (int)$category['count']; ?> <?php esc_html_e( 'dishes', 'yatoon-menu-online-ordering' ); ?></small></h2><div class="yatoon-category-sort"><label><?php esc_html_e('Order number','yatoon-menu-online-ordering'); ?><span class="screen-reader-text"><?php echo esc_html($name); ?></span><input type="number" form="yatoon-category-order-form" name="positions[<?php echo (int)$position; ?>]" data-category-position aria-describedby="yatoon-category-order-help" min="1" max="<?php echo (int)count($categories); ?>" step="1" required value="<?php echo (int)$position + 1; ?>"></label></div>
        <?php yatoon_menu_category_visibility_control($name); ?>
        <form method="post" class="yatoon-category-rename-form"><?php wp_nonce_field('yatoon_menu_categories'); ?><input type="hidden" name="category_name" value="<?php echo esc_attr($name); ?>"><label><?php esc_html_e( 'Category name', 'yatoon-menu-online-ordering' ); ?> <input type="text" name="category_target" value="<?php echo esc_attr($name); ?>" required maxlength="100"></label><button class="button" name="yatoon_category_action" value="rename"><?php esc_html_e( 'Rename', 'yatoon-menu-online-ordering' ); ?></button></form>
        <details class="yatoon-category-delete"><summary><?php esc_html_e( 'Delete this category', 'yatoon-menu-online-ordering' ); ?></summary><form method="post"><?php wp_nonce_field('yatoon_menu_categories'); ?><input type="hidden" name="category_name" value="<?php echo esc_attr($name); ?>">
          <?php if ($category['count'] > 0) : ?><p>Choose where to move all <?php echo (int)$category['count']; ?> <?php esc_html_e( 'dishes first.', 'yatoon-menu-online-ordering' ); ?></p><label><?php esc_html_e( 'Move dishes to', 'yatoon-menu-online-ordering' ); ?> <select name="category_target" required><option value=""><?php esc_html_e( 'Choose a category…', 'yatoon-menu-online-ordering' ); ?></option><?php $destinations = array_column($categories, 'name'); if (!in_array('Uncategorized',$destinations,true)) { $destinations[]='Uncategorized'; } foreach ($destinations as $target) : if ($target===$name) { continue; } ?><option value="<?php echo esc_attr($target); ?>"><?php echo esc_html($target); ?></option><?php endforeach; ?></select></label><?php else : ?><p><?php esc_html_e( 'This category is empty. No dishes will be affected.', 'yatoon-menu-online-ordering' ); ?></p><?php endif; ?>
          <p><button class="button yatoon-category-delete-button" name="yatoon_category_action" value="delete"><?php esc_html_e( 'Delete category', 'yatoon-menu-online-ordering' ); ?></button></p>
        </form></details>
      </section>
      <?php endforeach; ?>
      <?php if (!$categories) : ?><div class="yatoon-card"><p><?php esc_html_e( 'No categories yet. Add one above or enter a category when adding your first dish.', 'yatoon-menu-online-ordering' ); ?></p></div><?php endif; ?>
      </div><p><?php if ($categories) : ?><button class="button button-primary" type="submit" form="yatoon-category-order-form"><?php esc_html_e('Save category order','yatoon-menu-online-ordering'); ?></button> <?php endif; ?><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add')); ?>"><?php esc_html_e( 'Add menu item', 'yatoon-menu-online-ordering' ); ?></a> <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-items')); ?>"><?php esc_html_e( 'Back to menu items', 'yatoon-menu-online-ordering' ); ?></a></p>
    </div>
    <?php
}

function yatoon_setup_parse_dishes($rows, $currency) {
    if (!is_array($rows) || count($rows) > 200) { return new WP_Error('setup_dishes', __( 'Add up to 200 dishes in setup. You can add more under Menu Items.', 'yatoon-menu-online-ordering' )); }
    $dishes = [];
    foreach ($rows as $row) {
        if (!is_array($row)) { return new WP_Error('setup_dishes', __( 'Check the dish details and try again.', 'yatoon-menu-online-ordering' )); }
        $name = sanitize_text_field(wp_unslash($row['name'] ?? ''));
        $price = sanitize_text_field(wp_unslash($row['price'] ?? ''));
        $choice = wp_unslash($row['category_choice'] ?? '');
        $custom = wp_unslash($row['category'] ?? '');
        if ($name === '' && $price === '' && $choice === '' && $custom === '') { continue; }
        $category = yatoon_menu_category_from_request($row, 'category_choice', 'category');
        if ($name === '' || !preg_match('/^.{1,255}$/us',$name) || !is_numeric($price) || !is_finite((float)$price) || (float)$price < 0 || (float)$price > 999999 || is_wp_error($category)) { return new WP_Error('setup_dishes', __( 'Each dish needs a name, a valid price and a category.', 'yatoon-menu-online-ordering' )); }
        if (abs((float)$price-round((float)$price,(int)$currency['decimals'])) > 0.000001) { return new WP_Error('setup_dishes', __( 'Dish prices must use the decimal places of your selected currency.', 'yatoon-menu-online-ordering' )); }
        $description = mb_substr(sanitize_textarea_field(wp_unslash($row['description'] ?? '')), 0, 1000);
        $dishes[] = ['name'=>$name,'price'=>(float)$price,'category'=>$category,'description'=>$description];
    }
    return $dishes;
}

/** Save a setup submission once, including when a browser resends it after a timeout. */
function yatoon_setup_save_dishes($dishes, $batch) {
    if (!$dishes) { return []; }
    if (!current_user_can('manage_options')) { return new WP_Error('forbidden', __( 'You cannot add dishes through setup.', 'yatoon-menu-online-ordering' )); }
    if (!is_string($batch) || !preg_match('/^[A-Za-z0-9_-]{20,64}$/',$batch)) { return new WP_Error('setup_batch', __( 'Reload setup before adding dishes.', 'yatoon-menu-online-ordering' )); }
    global $wpdb;
    $lock = yatoon_acquire_lock('menu_categories');
    if (is_wp_error($lock)) { return $lock; }
    $committed = false; $started = false;
    try {
        $batches = (array)get_option('yatoon_menu_setup_dish_batches',[]);
        $fingerprint = hash('sha256',wp_json_encode($dishes));
        if (isset($batches[$batch])) {
            return hash_equals($batches[$batch]['fingerprint'],$fingerprint) ? $batches[$batch]['ids'] : new WP_Error('setup_changed',__( 'These dishes were already saved with different details. Use Menu Items to edit them.', 'yatoon-menu-online-ordering' ));
        }
        $names = array_column(yatoon_menu_categories(), 'name');
        if ($wpdb->query('START TRANSACTION') === false) { return new WP_Error('setup_dishes',__( 'Could not start adding dishes.', 'yatoon-menu-online-ordering' )); }
        $started = true;
        $ids = [];
        foreach ($dishes as $dish) {
            $data = ['name'=>$dish['name'],'description'=>(string)($dish['description'] ?? ''),'price'=>$dish['price'],'category'=>$dish['category'],'image_url'=>'','sort_order'=>0,'active'=>1,'featured'=>0,'modifiers_json'=>'[]','availability_json'=>'[]','stock_qty'=>-1,'max_per_order'=>10,'tags'=>'','location_keys'=>''];
            if ($wpdb->insert($wpdb->prefix.'yatoon_menu_items',$data,['%s','%s','%f','%s','%s','%d','%d','%d','%s','%s','%d','%d','%s','%s']) === false || !$wpdb->insert_id) { return new WP_Error('setup_dishes',__( 'Dishes could not be saved. No new dishes were kept; please retry.', 'yatoon-menu-online-ordering' )); }
            $ids[] = (int)$wpdb->insert_id;
            $names[] = $dish['category'];
        }
        $batches[$batch] = ['fingerprint'=>$fingerprint,'ids'=>$ids,'created'=>time()];
        $batches = array_filter($batches, static function($saved) { return empty($saved['created']) || $saved['created'] >= time()-2*DAY_IN_SECONDS; });
        if (!yatoon_menu_store_categories($names) || !update_option('yatoon_menu_setup_dish_batches',$batches,false) || $wpdb->query('COMMIT') === false) { return new WP_Error('setup_dishes',__( 'Dishes could not be saved. Please retry.', 'yatoon-menu-online-ordering' )); }
        $committed = true;
        return $ids;
    } finally {
        if ($started && !$committed) { $wpdb->query('ROLLBACK'); yatoon_menu_category_cache_clear(); }
        yatoon_release_lock($lock);
    }
}

function yatoon_render_setup_dish($index, $row = []) {
    $name = sanitize_text_field(wp_unslash($row['name'] ?? ''));
    $price = sanitize_text_field(wp_unslash($row['price'] ?? ''));
    $category = sanitize_text_field(wp_unslash($row['category_choice'] ?? ''));
    $custom = sanitize_text_field(wp_unslash($row['category'] ?? ''));
    if ($category === '' && $custom === '' && !$row) {
        $existing = array_column(yatoon_menu_categories(), 'name');
        if ($existing) { $category = (string) $existing[0]; } else { $custom = 'Main dishes'; }
    }
    $prefix = 'setup_dishes[' . $index . ']';
    ?>
    <div class="yatoon-setup-dish">
      <label><?php esc_html_e( 'Dish name', 'yatoon-menu-online-ordering' ); ?> <input type="text" name="<?php echo esc_attr($prefix); ?>[name]" maxlength="255" class="yatoon-setup-dish-name" autocomplete="off" value="<?php echo esc_attr($name); ?>"></label>
      <label><span><?php esc_html_e( 'Price (', 'yatoon-menu-online-ordering' ); ?><span class="yatoon-setup-price-symbol"><?php echo esc_html(yatoon_setting('currency_symbol','$')); ?></span>)</span><input type="number" name="<?php echo esc_attr($prefix); ?>[price]" min="0" max="999999" step="0.01" class="yatoon-setup-dish-price" value="<?php echo esc_attr($price); ?>"></label>
      <div><span class="yatoon-field-label"><?php esc_html_e( 'Category', 'yatoon-menu-online-ordering' ); ?></span><?php yatoon_render_category_picker($category, $prefix.'[category_choice]', $prefix.'[category]', 'setup-category-'.$index, false, $custom); ?></div>
      <input type="hidden" class="yatoon-setup-dish-description" name="<?php echo esc_attr($prefix); ?>[description]" value="<?php echo esc_attr(sanitize_textarea_field(wp_unslash($row['description'] ?? ''))); ?>">
      <button type="button" class="button yatoon-setup-remove-dish"><?php esc_html_e( 'Remove dish', 'yatoon-menu-online-ordering' ); ?></button>
    </div>
    <?php
}
