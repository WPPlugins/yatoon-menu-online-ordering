<?php
/** Restaurant workspace: shared UI and bounded, staff-only order queries. */
defined('ABSPATH') || exit;
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only page, filter and paging parameters on capability-checked admin screens; every state-changing order action verifies a nonce.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned order table; live order status must not be cached.

// Staff AJAX uses the staff member's language, independent of the public menu language.
foreach (array('yatoon_staff_orders','yatoon_collect_cash','yatoon_cancel_order','yatoon_update_order_status','yatoon_accept_reviewed_payment','yatoon_workflow_order','yatoon_workflow_retry','yatoon_workflow_eta','yatoon_workflow_reprint') as $yatoon_staff_action) {
    add_action('wp_ajax_'.$yatoon_staff_action,static function() { $GLOBALS['yatoon_email_language']=get_user_locale(); },0);
}

function yatoon_staff_is_page() {
    $page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    $sdk = function_exists('yatoon_menu_fs') ? yatoon_menu_fs() : null;
    if (is_object($sdk) && method_exists($sdk,'is_activation_mode') && $sdk->is_activation_mode()) { return false; }
    return is_admin() && !wp_doing_ajax() && (strpos($page,'yatoon-menu') === 0 || $page === 'yatoon-cooking-prefs');
}
add_filter('admin_body_class', function($classes) {
    return yatoon_staff_is_page() ? $classes.' yatoon-workspace-page' : $classes;
});
add_action('admin_enqueue_scripts', function() {
    if (!yatoon_staff_is_page()) { return; }
    wp_enqueue_style('yatoon-staff-workspace',YATOON_MENU_URL.'assets/css/staff-workspace.css',array('yatoon-admin-refresh'),YATOON_MENU_VERSION.'.'.filemtime(YATOON_MENU_PATH.'assets/css/staff-workspace.css'));
    wp_enqueue_script('yatoon-admin-search',YATOON_MENU_URL.'assets/js/admin-search.js',array(),YATOON_MENU_VERSION.'.'.filemtime(YATOON_MENU_PATH.'assets/js/admin-search.js'),true);
    if (sanitize_key(wp_unslash($_GET['page'] ?? '')) !== 'yatoon-menu-orders') { return; }
    wp_enqueue_script('yatoon-staff-workspace',YATOON_MENU_URL.'assets/js/staff-workspace.js',array('jquery','wp-i18n','yatoon-restaurant-time'),YATOON_MENU_VERSION . '.' . filemtime( YATOON_MENU_PATH . 'assets/js/staff-workspace.js' ),true);
    wp_set_script_translations('yatoon-staff-workspace','yatoon-menu-online-ordering',YATOON_MENU_PATH.'languages');
    wp_localize_script('yatoon-staff-workspace','yatoonStaff',array('url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('yatoon_admin_nonce'),'interval'=>max(5000,(int)apply_filters('yatoon_staff_poll_interval_ms',15000))));
},100);

/** Pages a staff member can jump to from the sidebar search box, with plain-language keywords. */
function yatoon_staff_search_targets($links) {
    global $submenu;
    $keywords = array(
        'yatoon-menu-orders' => 'orders queue accept pickup delivery customers',
        'yatoon-menu-kitchen' => 'kitchen tickets prep board',
        'yatoon-menu-items' => 'dishes items prices stock sold out list unlist',
        'yatoon-menu-add' => 'add new dish item photo tags allergens spicy modifiers translations',
        'yatoon-menu-categories' => 'categories sections order reorder',
        'yatoon-menu-reservations' => 'reservations bookings tables party',
        'yatoon-menu-reports' => 'reports sales revenue analytics export',
        'yatoon-menu' => 'settings restaurant name logo currency tax tip fee accounts login payments stripe appearance theme colors layout dietary filter hero',
        'yatoon-menu-experience' => 'checkout language translations languages customer experience',
        'yatoon-menu-delivery' => 'delivery fee zones postal codes radius minimum',
        'yatoon-menu-couriers' => 'couriers drivers dispatch',
        'yatoon-menu-hours' => 'hours opening holidays closed schedule kitchen capacity',
        'yatoon-menu-printer' => 'printer receipt ticket cloudprnt epson',
        'yatoon-menu-qr-tables' => 'qr code table dine in',
        'yatoon-menu-tables' => 'tables floor dine in board',
        'yatoon-menu-gift-cards' => 'gift cards vouchers',
        'yatoon-menu-loyalty' => 'loyalty points rewards',
        'yatoon-menu-pos' => 'square pos sync catalog',
        'yatoon-menu-ai' => 'ai import menu photo',
        'yatoon-menu-marketing' => 'marketing email sms coupons campaigns',
        'yatoon-menu-reviews' => 'reviews google yelp invitations',
        'yatoon-menu-account' => 'account license upgrade plan billing',
        'yatoon-menu-insights' => 'analytics integrations schema seo tag manager pixel',
        'yatoon-menu-contact' => 'contact support help',
        'yatoon-menu-checks' => 'launch checks health test',
        'yatoon-menu-operations' => 'operations center',
        'yatoon-menu-setup' => 'setup wizard guide start',
        'yatoon-menu-overview' => 'overview summary dashboard',
        'yatoon-menu-tools' => 'templates import export undo backup',
        'yatoon-menu-translation' => 'translation languages',
    );
    $labels = array();
    foreach ($links as $link) { if ($link[3]) { $labels['yatoon-menu'.($link[0] ? '-'.$link[0] : '')] = $link[1]; } }
    foreach (array('yatoon-menu','yatoon-menu-items') as $parent) {
        foreach ((array)($submenu[$parent] ?? array()) as $item) {
            if (isset($item[0],$item[1],$item[2]) && current_user_can($item[1]) && 0 === strpos((string)$item[2],'yatoon-menu')) { $labels[$item[2]] = wp_strip_all_tags($item[0]); }
        }
    }
    $targets = array();
    foreach ($labels as $slug => $label) {
        $label = trim(preg_replace('/\s+/u',' ',preg_replace('/\d+/','',$label)));
        if ('' === $label) { continue; }
        $targets[] = array('l'=>$label,'u'=>admin_url('admin.php?page='.$slug),'k'=>strtolower($label.' '.($keywords[$slug] ?? '')));
    }
    return $targets;
}

function yatoon_staff_sidebar() {
    $page = sanitize_key(wp_unslash($_GET['page'] ?? ''));
    $links = array(
        array('orders',__('Orders','yatoon-menu-online-ordering'),'clipboard',yatoon_menu_can_manage_orders()),
        array('kitchen',__('Kitchen','yatoon-menu-online-ordering'),'food',yatoon_menu_can_manage_kitchen()),
        array('items',__('Menu','yatoon-menu-online-ordering'),'carrot',yatoon_menu_manager_allowed()),
        array('reservations',__('Reservations','yatoon-menu-online-ordering'),'calendar-alt',current_user_can('manage_options')||current_user_can('yatoon_manage_reservations')),
        array('reports',__('Reports','yatoon-menu-online-ordering'),'chart-bar',YATOON_MENU_EDITION==='premium' && (current_user_can('manage_options')||current_user_can('yatoon_menu_view_reports'))),
        array('',__('Settings','yatoon-menu-online-ordering'),'admin-generic',current_user_can('manage_options')),
    );
    $groups = yatoon_admin_nav_groups();
    $group_key = '';
    foreach ($groups as $key=>$group) { if (in_array($page,$group['pages'],true)) { $group_key=$key; break; } }
    $active_slug = array('operate'=>'orders','menu'=>'items','grow'=>'reports','settings'=>'','overview'=>'');
    ?>
    <aside class="ys-sidebar" aria-label="<?php esc_attr_e('Restaurant navigation','yatoon-menu-online-ordering'); ?>">
      <a class="ys-brand" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-'.(yatoon_menu_can_manage_orders()?'orders':'kitchen'))); ?>">YATOON<span>.</span></a>
      <div class="ys-restaurant"><?php echo esc_html(yatoon_setting('restaurant_name',__('Restaurant','yatoon-menu-online-ordering'))); ?><small><?php echo esc_html(YATOON_MENU_EDITION === 'premium' ? __('Pro workspace','yatoon-menu-online-ordering') : __('Restaurant workspace','yatoon-menu-online-ordering')); ?></small></div>
      <?php if (yatoon_menu_manager_allowed() || current_user_can('manage_options')) : ?>
      <div class="ys-search" role="search" data-targets="<?php echo esc_attr(wp_json_encode(yatoon_staff_search_targets($links))); ?>" data-dishes-url="<?php echo esc_url(yatoon_menu_manager_allowed() ? admin_url('admin.php?page=yatoon-menu-items&menu_search=') : ''); ?>" data-dish-label="<?php echo esc_attr__('Find dish', 'yatoon-menu-online-ordering'); ?>">
        <label class="screen-reader-text" for="ys-search-input"><?php esc_html_e('Search pages and dishes','yatoon-menu-online-ordering'); ?></label>
        <input id="ys-search-input" type="search" placeholder="<?php esc_attr_e('Search…','yatoon-menu-online-ordering'); ?>" autocomplete="off" aria-controls="ys-search-results" aria-expanded="false">
        <ul id="ys-search-results" class="ys-search-results" role="listbox" hidden></ul>
      </div>
      <?php endif; ?>
      <nav class="ys-primary-nav">
      <?php foreach ($links as $link) : if (!$link[3]) { continue; } $slug='yatoon-menu'.($link[0] ? '-'.$link[0] : ''); $active=$page===$slug || (!in_array($page,array('yatoon-menu-orders','yatoon-menu-kitchen','yatoon-menu-reservations'),true) && ($active_slug[$group_key] ?? null)===$link[0]); ?>
        <a href="<?php echo esc_url(admin_url('admin.php?page='.$slug)); ?>"<?php echo $active?' class="is-active" aria-current="page"':''; ?>><span class="dashicons dashicons-<?php echo esc_attr($link[2]); ?>" aria-hidden="true"></span><?php echo esc_html($link[1]); ?></a>
      <?php endforeach; ?>
      </nav>
      <?php if (current_user_can('manage_options')) : global $submenu; ?>
      <details class="ys-tools"><summary><?php esc_html_e('More tools','yatoon-menu-online-ordering'); ?></summary>
      <?php
      // Grouped by job, alphabetical inside each group. Menu pages already sit in the Menu page tabs, so they are not repeated here.
      $tool_groups = array(
          '' => array('yatoon-menu-overview'),
          __('Ordering & delivery','yatoon-menu-online-ordering') => array('yatoon-menu-experience','yatoon-menu-delivery','yatoon-menu-couriers','yatoon-menu-hours'),
          __('Dining room','yatoon-menu-online-ordering') => array('yatoon-menu-printer','yatoon-menu-qr-tables','yatoon-menu-tables'),
          __('Payments & rewards','yatoon-menu-online-ordering') => array('yatoon-menu-gift-cards','yatoon-menu-loyalty','yatoon-menu-pos'),
          __('Marketing','yatoon-menu-online-ordering') => array('yatoon-menu-ai','yatoon-menu-marketing','yatoon-menu-reviews'),
          __('System','yatoon-menu-online-ordering') => array('yatoon-menu-account','yatoon-menu-insights','yatoon-menu-contact','yatoon-menu-checks','yatoon-menu-operations','yatoon-menu-setup'),
      );
      $tool_hidden = array('yatoon-menu-orders','yatoon-menu-kitchen','yatoon-menu-items','yatoon-menu-reservations','yatoon-menu-reports','yatoon-menu','yatoon-menu-add','yatoon-menu-categories','yatoon-cooking-prefs','yatoon-menu-translation','yatoon-menu-tools','yatoon-menu-migration');
      $tool_items = array();
      foreach ((array)($submenu['yatoon-menu'] ?? array()) as $item) { if (current_user_can($item[1]) && !in_array($item[2],$tool_hidden,true)) { $tool_items[$item[2]] = wp_strip_all_tags($item[0]); } }
      $placed = array();
      foreach ($tool_groups as $tool_group_label => $tool_slugs) { foreach ($tool_slugs as $tool_slug) { $placed[] = $tool_slug; } }
      // A page added later that is not listed above still shows, at the end of System.
      $tool_groups[__('System','yatoon-menu-online-ordering')] = array_merge($tool_groups[__('System','yatoon-menu-online-ordering')], array_values(array_diff(array_keys($tool_items), $placed)));
      foreach ($tool_groups as $tool_group_label => $tool_slugs) :
          $tool_slugs = array_values(array_filter($tool_slugs, function ($tool_slug) use ($tool_items) { return isset($tool_items[$tool_slug]); }));
          if (!$tool_slugs) { continue; }
          if ('' !== $tool_group_label) : ?><span class="ys-tools-group"><?php echo esc_html($tool_group_label); ?></span><?php endif;
          foreach ($tool_slugs as $tool_slug) : ?>
        <a href="<?php echo esc_url(admin_url('admin.php?page='.$tool_slug)); ?>"<?php echo $page===$tool_slug?' aria-current="page"':''; ?>><?php echo esc_html($tool_items[$tool_slug]); ?></a>
      <?php endforeach; endforeach; ?></details><?php endif; ?>
      <?php if (function_exists('yatoon_admin_view_toggle_link')) { echo yatoon_admin_view_toggle_link(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the helper. ?><?php } ?>
      <a class="ys-wordpress" href="<?php echo esc_url(admin_url()); ?>"><span class="dashicons dashicons-wordpress" aria-hidden="true"></span><?php esc_html_e('WordPress dashboard','yatoon-menu-online-ordering'); ?></a>
    </aside>
    <?php
    yatoon_staff_breadcrumb($page,$group_key,$links);
    global $submenu;
    if (!current_user_can('manage_options') || empty($submenu['yatoon-menu']) || in_array($page,array('yatoon-menu-orders','yatoon-menu-kitchen'),true)) { return; }
    // Preserve every secondary feature and SDK account link in the appropriate section.
    $available = array();
    foreach ($submenu['yatoon-menu'] as $item) { if (current_user_can($item[1])) { $available[$item[2]]=wp_strip_all_tags($item[0]); } }
    $secondary = $groups[$group_key]['pages'] ?? array();
    if ($group_key === 'settings' || $group_key === 'overview' || !$group_key) {
        $known = array(); foreach ($groups as $group) { $known=array_merge($known,$group['pages']); }
        $secondary=array_merge($groups['settings']['pages'],array('yatoon-menu-overview'),array_diff(array_keys($available),$known));
    }
    $secondary=array_values(array_intersect(array_unique($secondary),array_keys($available)));
    if (count($secondary)>1) {
        echo '<nav class="ys-secondary-nav" aria-label="'.esc_attr__('Section pages','yatoon-menu-online-ordering').'">';
        foreach ($secondary as $slug) {
            echo '<a href="'.esc_url(admin_url('admin.php?page='.$slug)).'"'.($page===$slug?' class="is-active" aria-current="page"':'').'>'.esc_html($available[$slug]).'</a>';
        }
        echo '</nav>';
    }
}

/** Navigation trail uses registered, accessible page labels. */
function yatoon_staff_breadcrumb($page,$group_key,$links) {
    global $submenu, $title;
    $available=array(); foreach(array('yatoon-menu','yatoon-menu-items') as $parent){foreach((array)($submenu[$parent]??array()) as $item){if(isset($item[1],$item[2]) && current_user_can($item[1]))$available[$item[2]]=wp_strip_all_tags($item[0]);}}
    $root=''; foreach($links as $link){if($link[3]){$root='yatoon-menu'.($link[0]?'-'.$link[0]:'');break;}} if(!$root)return;
    $parents=array('operate'=>'yatoon-menu-orders','menu'=>'yatoon-menu-items','grow'=>'yatoon-menu-reports','settings'=>'yatoon-menu','overview'=>'yatoon-menu');
    $parent=$parents[$group_key]??''; if(in_array($page,array('yatoon-menu-orders','yatoon-menu-kitchen','yatoon-menu-reservations','yatoon-menu-items','yatoon-menu-reports','yatoon-menu'),true))$parent=$page;
    $labels=array(); foreach($links as $link){if($link[3])$labels['yatoon-menu'.($link[0]?'-'.$link[0]:'')]=$link[1];}
    $current=$available[$page]??($labels[$page]??wp_strip_all_tags((string)$title));
    echo '<nav class="ys-breadcrumb" aria-label="'.esc_attr__('Breadcrumb','yatoon-menu-online-ordering').'"><a href="'.esc_url(admin_url('admin.php?page='.$root)).'">'.esc_html__('Yatoon','yatoon-menu-online-ordering').'</a>';
    if($parent && $parent!==$page && isset($labels[$parent]))echo '<span aria-hidden="true">›</span><a href="'.esc_url(admin_url('admin.php?page='.$parent)).'">'.esc_html($labels[$parent]).'</a>';
    if($current!=='')echo '<span aria-hidden="true">›</span><span aria-current="page">'.esc_html($current).'</span>';
    echo '</nav>';
}

function yatoon_staff_statuses() {
    return array('active'=>__('Active','yatoon-menu-online-ordering'),'all'=>__('All orders','yatoon-menu-online-ordering'),
        'new'=>__('New','yatoon-menu-online-ordering'),'preparing'=>__('Preparing','yatoon-menu-online-ordering'),
        'ready'=>__('Ready for pickup','yatoon-menu-online-ordering'),'done'=>__('Completed','yatoon-menu-online-ordering'),
        'payment_attention'=>__('Payment review','yatoon-menu-online-ordering'),'cancelled'=>__('Cancelled','yatoon-menu-online-ordering'),
        'awaiting_payment'=>__('Awaiting payment','yatoon-menu-online-ordering'),'payment_expired'=>__('Payment expired','yatoon-menu-online-ordering'));
}

/** Only allow scalar, bounded filter values; dates are interpreted in the restaurant timezone. */
function yatoon_staff_filters($input) {
    $text = static function($key,$default='') use ($input) { return isset($input[$key]) && is_string($input[$key]) ? sanitize_text_field(wp_unslash($input[$key])) : $default; };
    $view = sanitize_key($text('view','active'));
    if (!isset(yatoon_staff_statuses()[$view])) { $view='active'; }
    $filters=array('page'=>'yatoon-menu-orders','view'=>$view,'q'=>mb_substr($text('q'),0,120),'date_from'=>'','date_to'=>'','location'=>'','paged'=>max(1,min(100000,absint($text('paged','1')))),'layout'=>$text('layout')==='board'?'board':'list');
    foreach (array('date_from','date_to') as $key) {
        $value=$text($key);
        $date=preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value) ? DateTimeImmutable::createFromFormat('!Y-m-d',$value,wp_timezone()) : false;
        if ($date && $date->format('Y-m-d')===$value) { $filters[$key]=$value; }
    }
    if ($filters['date_from'] && $filters['date_to'] && $filters['date_to']<$filters['date_from']) { $filters['date_to']=$filters['date_from']; }
    $location=sanitize_key($text('location'));
    if (isset(yatoon_parse_locations()[$location])) { $filters['location']=$location; }
    return $filters;
}

function yatoon_staff_order_query($filters) {
    global $wpdb;
    $where=array('1=%d'); $values=array(1);
    if ($filters['q'] !== '') {
        $where[]='(order_number LIKE %s OR customer_name LIKE %s OR customer_phone LIKE %s OR customer_email LIKE %s OR items_json LIKE %s)';
        $like='%'.$wpdb->esc_like($filters['q']).'%';
        for ($i=0;$i<5;$i++) { $values[]=$like; }
    }
    foreach (array('date_from'=>'>=','date_to'=>'<') as $field=>$operator) {
        if (!$filters[$field]) { continue; }
        $date=new DateTimeImmutable($filters[$field].' 00:00:00',wp_timezone());
        if ($field==='date_to') { $date=$date->modify('+1 day'); }
        $where[]='created_at '.$operator.' %s'; $values[]=$date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
    if ($filters['location'] !== '') {
        $locations=yatoon_parse_locations();
        // Exact JSON key matching, with a name fallback for pre-location-key orders only.
        $where[]='(order_meta LIKE %s OR ((order_meta IS NULL OR order_meta NOT LIKE %s) AND location_name=%s))';
        $encoded=wp_json_encode($filters['location']);
        $values[]='%'.$wpdb->esc_like('"location_key":'.$encoded).'%';
        $values[]='%'.$wpdb->esc_like('"location_key":').'%';
        $values[]=$locations[$filters['location']]['name'];
    }
    $base=implode(' AND ',$where);
    $counts_sql="SELECT status,COUNT(*) AS amount FROM {$wpdb->prefix}yatoon_menu_orders WHERE {$base} GROUP BY status";
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $base holds only fixed clauses with %s/%d placeholders; every value is bound by prepare().
    $groups=$wpdb->get_results($wpdb->prepare($counts_sql,$values));
    if ($groups === null || $groups === false) { return new WP_Error('orders_read',__('Orders could not be loaded. Please retry.','yatoon-menu-online-ordering')); }
    $counts=array_fill_keys(array_keys(yatoon_staff_statuses()),0);
    foreach ($groups as $group) { $counts[$group->status]=(int)$group->amount; $counts['all']+=(int)$group->amount; }
    $counts['active']=$counts['new']+$counts['preparing']+$counts['ready']+$counts['payment_attention'];
    if ($filters['view']==='active') { $where[]="status IN ('new','preparing','ready','payment_attention')"; }
    elseif ($filters['view']!=='all') { $where[]='status=%s'; $values[]=$filters['view']; }
    $total=$counts[$filters['view']]; $per_page=25; $pages=max(1,(int)ceil($total/$per_page));
    $filters['paged']=min($filters['paged'],$pages);
    $direction=in_array($filters['view'],array('active','new','preparing','ready','payment_attention'),true)?'ASC':'DESC';
    $sql="SELECT * FROM {$wpdb->prefix}yatoon_menu_orders WHERE ".implode(' AND ',$where)." ORDER BY created_at {$direction},id {$direction} LIMIT %d OFFSET %d";
    $values[]=$per_page; $values[]=($filters['paged']-1)*$per_page;
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed clauses and a whitelisted ASC/DESC direction; every value is bound by prepare().
    $rows=$wpdb->get_results($wpdb->prepare($sql,$values));
    if ($rows === null || $rows === false) { return new WP_Error('orders_read',__('Orders could not be loaded. Please retry.','yatoon-menu-online-ordering')); }
    return array('orders'=>array_map('yatoon_prepare_order',$rows),'counts'=>$counts,'total'=>$total,'pages'=>$pages,'filters'=>$filters,'per_page'=>$per_page);
}

function yatoon_staff_url($filters,$changes=array()) {
    return add_query_arg(array_filter(array_merge($filters,$changes),static function($v){ return $v!==''; }),admin_url('admin.php'));
}

function yatoon_staff_status_badge($status) {
    $labels=yatoon_staff_statuses();
    return '<span class="ys-status ys-status-'.esc_attr(sanitize_html_class($status)).'">'.esc_html($labels[$status] ?? ucwords(str_replace('_',' ',$status))).'</span>';
}

function yatoon_staff_payment_text($order) {
    $labels=array('pending'=>__('Unpaid','yatoon-menu-online-ordering'),'paid'=>__('Paid','yatoon-menu-online-ordering'),'refunded'=>__('Refunded','yatoon-menu-online-ordering'),
        'partially_refunded'=>__('Partly refunded','yatoon-menu-online-ordering'),'disputed'=>__('Disputed','yatoon-menu-online-ordering'),'chargeback'=>__('Chargeback','yatoon-menu-online-ordering'));
    return $labels[$order->payment_status] ?? ucwords(str_replace('_',' ',$order->payment_status));
}

function yatoon_staff_order_row($order,$filters,$selected) {
    $qty=0; foreach ((array)$order->items as $item) { $qty+=(int)($item['qty'] ?? 0); }
    $dish=$order->items[0]['name'] ?? __('Order','yatoon-menu-online-ordering');
    $more=count((array)$order->items)-1;
    $when=get_date_from_gmt($order->created_at,get_option('date_format').' '.get_option('time_format'));
    /* translators: %d: number of items in the order. */
    $count_label=sprintf($qty===1?__('%d item','yatoon-menu-online-ordering'):__('%d items','yatoon-menu-online-ordering'),$qty);
    ?>
    <a class="ys-order<?php echo $selected===(int)$order->id?' is-selected':''; ?>" href="<?php echo esc_url(yatoon_staff_url($filters,array('order_id'=>$order->id))); ?>" data-ys-select="<?php echo (int)$order->id; ?>"<?php echo $selected===(int)$order->id?' aria-current="true"':''; ?>>
      <span class="ys-order-number">#<?php echo esc_html($order->order_number); ?></span>
      <span class="ys-order-summary"><strong><?php echo esc_html($dish.($more>0?' +'.$more:'')); ?></strong><small><?php echo esc_html($order->customer_name.' · '.$count_label); ?></small><small><?php echo esc_html($when); ?></small></span>
      <span class="ys-order-time"><strong><?php echo esc_html(yatoon_order_pickup_display($order, 'staff')); ?></strong><small><?php echo esc_html(yatoon_fulfillment_label($order->fulfillment_type)); ?></small></span>
      <span class="ys-order-state"><?php echo yatoon_staff_status_badge($order->status); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the helper. ?><small><?php echo esc_html(yatoon_staff_payment_text($order)); ?></small></span>
    </a>
    <?php
}

/** Forms work without JavaScript; the workspace progressively enhances them to AJAX. */
function yatoon_staff_action_fields($order,$operation) {
    echo '<input type="hidden" name="nonce" value="'.esc_attr(wp_create_nonce('yatoon_admin_nonce')).'">';
    echo '<input type="hidden" name="action" value="yatoon_staff_order_action"><input type="hidden" name="operation" value="'.esc_attr($operation).'"><input type="hidden" name="order_id" value="'.(int)$order->id.'"><input type="hidden" name="from" value="'.esc_attr($order->status).'">';
}

function yatoon_staff_order_detail($order) {
    if (!$order) { echo '<div class="ys-empty">'.esc_html__('Select an order to see its details.','yatoon-menu-online-ordering').'</div>'; return; }
    $currency=yatoon_order_currency($order);
    $actions=array('new'=>array('preparing',__('Accept & start preparing','yatoon-menu-online-ordering')),'preparing'=>array('ready',__('Mark ready for pickup','yatoon-menu-online-ordering')),'ready'=>array('done',__('Confirm pickup','yatoon-menu-online-ordering')));
    $cash=in_array($order->payment_method,array('cash','manual'),true) && empty($order->order_meta['payment_attempt']) && $order->payment_status==='pending' && in_array($order->status,array('new','preparing','ready','done'),true);
    ?>
    <div class="ys-detail-top"><span class="ys-eyebrow"><?php esc_html_e('Order details','yatoon-menu-online-ordering'); ?></span><h2>#<?php echo esc_html($order->order_number); ?></h2><?php echo yatoon_staff_status_badge($order->status); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the helper. ?><p><?php echo esc_html($order->customer_name); ?></p></div>
    <?php if (isset($actions[$order->status])) : ?><form class="ys-action-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php yatoon_staff_action_fields($order,$actions[$order->status][0]); ?><button class="ys-button ys-button-primary" type="submit"><?php echo esc_html($actions[$order->status][1]); ?></button></form><?php endif; ?>
    <div class="ys-detail-section"><div class="ys-detail-pair"><span><?php esc_html_e('Pickup time','yatoon-menu-online-ordering'); ?></span><strong><?php echo esc_html(yatoon_order_pickup_display($order, 'staff')); ?></strong></div><div class="ys-detail-pair"><span><?php esc_html_e('Service','yatoon-menu-online-ordering'); ?></span><span><?php echo esc_html(yatoon_fulfillment_label($order->fulfillment_type)); ?></span></div>
    <?php if ($order->location_name) : ?><div class="ys-detail-pair"><span><?php esc_html_e('Location','yatoon-menu-online-ordering'); ?></span><span><?php echo esc_html($order->location_name); ?></span></div><?php endif; ?>
    <?php if (!empty($order->order_meta['table_label'])) : ?><p><?php echo esc_html(yatoon_format_table_label($order->order_meta['table_label'])); ?></p><?php endif; ?>
    <details class="ys-contact"><summary><?php esc_html_e('Contact & delivery','yatoon-menu-online-ordering'); ?></summary>
    <?php if ($order->customer_phone) : ?><p><a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/','',$order->customer_phone)); ?>"><?php echo esc_html($order->customer_phone); ?></a></p><?php endif; ?>
    <?php if ($order->customer_email) : ?><p><a href="mailto:<?php echo esc_attr($order->customer_email); ?>"><?php echo esc_html($order->customer_email); ?></a></p><?php endif; ?>
    <?php if (!empty($order->order_meta['delivery_address'])) : ?><p><?php echo esc_html($order->order_meta['delivery_address']); ?></p><?php endif; ?></details></div>
    <div class="ys-detail-section"><h3><?php esc_html_e('Items','yatoon-menu-online-ordering'); ?></h3><ul class="ys-items">
    <?php foreach ((array)$order->items as $item) : ?><li><div><strong><?php echo esc_html(($item['qty'] ?? 0).' × '.($item['name'] ?? '')); ?></strong><span><?php echo esc_html(yatoon_money_label($item['line_total'] ?? 0,$currency)); ?></span></div>
      <?php foreach ((array)($item['modifiers'] ?? array()) as $group) : ?><small><?php echo esc_html(($group['group'] ?? '').': '.implode(', ',array_column((array)($group['options'] ?? array()),'name'))); ?></small><?php endforeach; ?>
      <?php if (!empty($item['special_instructions'])) : ?><p class="ys-note"><?php echo esc_html($item['special_instructions']); ?></p><?php endif; ?></li><?php endforeach; ?></ul>
      <?php if ($order->notes) : ?><p class="ys-note"><strong><?php esc_html_e('Note','yatoon-menu-online-ordering'); ?>:</strong> <?php echo esc_html($order->notes); ?></p><?php endif; ?></div>
    <div class="ys-detail-section">
      <?php foreach (array('subtotal'=>__('Subtotal','yatoon-menu-online-ordering'),'discount_total'=>__('Discount','yatoon-menu-online-ordering'),'tax_total'=>yatoon_tax_line_label(yatoon_order_tax_inclusive($order)),'delivery_fee'=>__('Delivery fee','yatoon-menu-online-ordering'),'service_fee'=>__('Service fee','yatoon-menu-online-ordering'),'tip_total'=>__('Tip','yatoon-menu-online-ordering')) as $field=>$label) : $yatoon_fee_split = yatoon_order_fee_breakdown($order); $yatoon_amount = in_array($field, array('delivery_fee','service_fee'), true) ? $yatoon_fee_split[$field==='delivery_fee'?'delivery':'service'] : (float) $order->$field; if ($field!=='subtotal' && !$yatoon_amount) { continue; } ?><div class="ys-detail-pair"><span><?php echo esc_html($label); ?></span><span><?php echo esc_html(($field==='discount_total'?'-':'').yatoon_money_label($yatoon_amount,$currency)); ?></span></div><?php endforeach; ?>
      <?php $yatoon_gift_used = (float) (yatoon_order_meta_of($order)['gift_card']['amount'] ?? 0); if ($yatoon_gift_used > 0) : ?><div class="ys-detail-pair"><span><?php esc_html_e('Gift card','yatoon-menu-online-ordering'); ?></span><span><?php echo esc_html('-'.yatoon_money_label($yatoon_gift_used,$currency)); ?></span></div><?php endif; ?>
      <div class="ys-detail-pair ys-total"><strong><?php echo $yatoon_gift_used > 0 ? esc_html__('Amount due','yatoon-menu-online-ordering') : esc_html__('Total','yatoon-menu-online-ordering'); ?></strong><strong><?php echo esc_html(yatoon_money_label($order->total,$currency)); ?></strong></div>
      <div class="ys-detail-pair"><span><?php echo esc_html($order->payment_method==='gift_card' ? __('Gift card','yatoon-menu-online-ordering') : ucwords(str_replace('_',' ',$order->payment_method))); ?></span><strong><?php echo esc_html(yatoon_staff_payment_text($order)); ?></strong></div>
      <?php foreach (array('payment_problem','payment_alert') as $field) : if (!empty($order->order_meta[$field])) : ?><p class="ys-warning"><?php echo esc_html($order->order_meta[$field]); ?></p><?php endif; endforeach; ?>
      <?php if ($cash) : ?><form class="ys-action-form ys-cash-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php yatoon_staff_action_fields($order,'cash'); ?><label><input type="checkbox" name="payment_received" value="1" required> <?php esc_html_e('I have received this payment','yatoon-menu-online-ordering'); ?></label><button class="ys-button" type="submit"><?php esc_html_e('Confirm cash collected','yatoon-menu-online-ordering'); ?></button></form><?php endif; ?>
    </div>

    <?php do_action('yatoon_staff_order_detail_after', $order); ?>
    <?php if ($order->status==='payment_attention') : ?><button class="ys-button ys-button-primary" type="button" data-ys-review="<?php echo (int)$order->id; ?>"><?php esc_html_e('Accept after reviewing payment','yatoon-menu-online-ordering'); ?></button><?php endif; ?>
    <div class="ys-detail-tools"><a class="ys-button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=yatoon_print_order_ticket&order_id='.(int)$order->id),'yatoon_print_order_ticket_'.(int)$order->id)); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Print ticket','yatoon-menu-online-ordering'); ?></a><button class="ys-button yatoon-workflow-open" data-order-id="<?php echo (int)$order->id; ?>" type="button"><?php esc_html_e('Time & notifications','yatoon-menu-online-ordering'); ?></button></div>
    <?php if (($cash || ($order->payment_method==='gift_card' && $order->payment_status==='paid' && in_array($order->status,array('new','preparing','ready'),true))) && $order->status!=='done') : ?><details class="ys-cancel"><summary><?php esc_html_e('Cancel this order','yatoon-menu-online-ordering'); ?></summary><form class="ys-action-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php yatoon_staff_action_fields($order,'cancel'); ?><label><?php esc_html_e('Cancellation reason','yatoon-menu-online-ordering'); ?><textarea name="reason" rows="2" maxlength="1000"></textarea></label><label><input type="checkbox" name="restock" value="1" <?php checked($order->status,'new'); ?>> <?php esc_html_e('Return these items to tracked stock','yatoon-menu-online-ordering'); ?></label><p class="ys-muted"><?php esc_html_e('Leave this unchecked if the food has already been used. The order history is retained.','yatoon-menu-online-ordering'); ?></p><button type="submit" class="ys-button ys-button-danger"><?php esc_html_e('Confirm cancellation','yatoon-menu-online-ordering'); ?></button></form></details><?php endif; ?>
    <?php if ($order->status==='cancelled') : ?><p class="ys-note"><?php esc_html_e('Cancelled','yatoon-menu-online-ordering'); ?><?php echo !empty($order->order_meta['cancellation_reason'])?': '.esc_html($order->order_meta['cancellation_reason']):''; ?></p><?php endif; ?>
    <?php
}

function yatoon_staff_orders_fragments($result,$selected_id=0) {
    $filters=$result['filters']; $labels=yatoon_staff_statuses();
    $selected=$selected_id ? yatoon_get_order($selected_id) : ($result['orders'][0] ?? null);
    if (!$selected && $result['orders']) { $selected=$result['orders'][0]; }
    $selected_id=$selected ? (int)$selected->id : 0;
    ob_start();
    foreach (array('new','preparing','ready','done') as $status) { ?>
      <a class="ys-metric ys-metric-<?php echo esc_attr($status); ?><?php echo $filters['view']===$status?' is-active':''; ?>" href="<?php echo esc_url(yatoon_staff_url($filters,array('view'=>$status,'paged'=>1))); ?>" data-ys-view="<?php echo esc_attr($status); ?>"<?php echo $filters['view']===$status?' aria-current="true"':''; ?>><span><?php echo esc_html($labels[$status]); ?></span><strong><?php echo esc_html(number_format_i18n($result['counts'][$status])); ?></strong></a>
    <?php }
    $metrics=ob_get_clean();
    ob_start();
    if (!$result['orders']) { echo '<div class="ys-empty">'.esc_html__('No orders match these filters.','yatoon-menu-online-ordering').'</div>'; }
    elseif ($filters['layout']==='board') {
        $columns=array_unique(array_merge(array('new','preparing','ready','done','payment_attention','cancelled','awaiting_payment','payment_expired'),array_column($result['orders'],'status')));
        echo '<div class="ys-board">';
        foreach ($columns as $status) {
            $orders=array_filter($result['orders'],static function($o) use ($status) { return $o->status===$status; });
            if (!$orders && !in_array($status,array('new','preparing','ready'),true)) { continue; }
            echo '<section class="ys-board-column"><h3>'.esc_html($labels[$status] ?? ucwords(str_replace('_',' ',$status))).' <span>'.(int)($result['counts'][$status] ?? 0).'</span></h3>';
            foreach ($orders as $order) { yatoon_staff_order_row($order,$filters,$selected_id); }
            if (!$orders) { echo '<p class="ys-muted">'.esc_html__('No orders on this page.','yatoon-menu-online-ordering').'</p>'; }
            echo '</section>';
        }
        echo '</div>';
    } else {
        echo '<div class="ys-order-list">'; foreach ($result['orders'] as $order) { yatoon_staff_order_row($order,$filters,$selected_id); } echo '</div>';
    }
    $list=ob_get_clean();
    ob_start(); yatoon_staff_order_detail($selected); $detail=ob_get_clean();
    ob_start();
    $start=$result['total'] ? ($filters['paged']-1)*$result['per_page']+1 : 0; $end=min($result['total'],$filters['paged']*$result['per_page']);
    /* translators: 1: first order number shown on this page, 2: last order number shown, 3: total number of orders. */
    echo '<span>'.esc_html(sprintf(__('%1$s–%2$s of %3$s orders','yatoon-menu-online-ordering'),number_format_i18n($start),number_format_i18n($end),number_format_i18n($result['total']))).'</span><div class="ys-page-links">';
    if ($filters['paged']>1) { echo '<a class="ys-button" data-ys-page="'.absint($filters['paged']-1).'" href="'.esc_url(yatoon_staff_url($filters,array('paged'=>$filters['paged']-1))).'">'.esc_html__('Previous','yatoon-menu-online-ordering').'</a>'; }
    /* translators: 1: current page number, 2: total number of pages. */
    echo '<span>'.esc_html(sprintf(__('Page %1$d of %2$d','yatoon-menu-online-ordering'),absint($filters['paged']),absint($result['pages']))).'</span>';
    if ($filters['paged']<$result['pages']) { echo '<a class="ys-button" data-ys-page="'.absint($filters['paged']+1).'" href="'.esc_url(yatoon_staff_url($filters,array('paged'=>$filters['paged']+1))).'">'.esc_html__('Next','yatoon-menu-online-ordering').'</a>'; }
    echo '</div>'; $pagination=ob_get_clean();
    return array('metrics'=>$metrics,'list'=>$list,'detail'=>$detail,'pagination'=>$pagination,'selected'=>$selected_id,'filters'=>$filters,'attention'=>$result['counts']['payment_attention'],'total'=>$result['total'],'server_time'=>time());
}

function yatoon_staff_orders_page() {
    if (!yatoon_menu_can_manage_orders()) { return; }
    $filters=yatoon_staff_filters($_GET); $result=yatoon_staff_order_query($filters);
    if (is_wp_error($result)) { echo '<div class="wrap"><h1>'.esc_html__('Orders','yatoon-menu-online-ordering').'</h1><p role="alert">'.esc_html($result->get_error_message()).'</p></div>'; return; }
    $parts=yatoon_staff_orders_fragments($result,absint($_GET['order_id'] ?? 0)); $filters=$parts['filters'];
    $accepting=yatoon_ordering_accepting_orders();
    /* translators: %d: preparation time in minutes. */
    $service_text=$accepting ? sprintf(__('Accepting orders · %d min prep','yatoon-menu-online-ordering'),yatoon_service_prep_minutes()) : __('Ordering paused','yatoon-menu-online-ordering');
    ?>
    <div class="wrap ys-orders" id="yatoon-staff-orders" data-selected="<?php echo (int)$parts['selected']; ?>">
      <h1><?php esc_html_e('Orders','yatoon-menu-online-ordering'); ?></h1>
      <header class="ys-heading"><p><?php echo esc_html(yatoon_setting('restaurant_name',__('Restaurant','yatoon-menu-online-ordering')).' · '.wp_timezone_string()); ?></p><div class="ys-service<?php echo $accepting?'':' is-paused'; ?>"><span></span><?php echo esc_html($service_text); ?></div></header>
      <?php if (function_exists('yatoon_ordering_receiver_notice')) { yatoon_ordering_receiver_notice(); } ?>
      <div class="ys-utility-row"><details class="ys-service-tools"><summary><?php esc_html_e('Service controls','yatoon-menu-online-ordering'); ?></summary><?php yatoon_workflow_ops_bar(false); ?></details><details class="ys-alert-tools"><summary><span class="ys-alert-summary"><?php esc_html_e('Sound & alerts','yatoon-menu-online-ordering'); ?></span></summary><div class="ys-alert-host"></div></details></div>
      <div class="ys-metrics" data-ys-fragment="metrics"><?php echo $parts['metrics']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fragment built from escaped output above. ?></div>
      <form class="ys-filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" aria-label="<?php esc_attr_e('Order filters','yatoon-menu-online-ordering'); ?>">
        <input type="hidden" name="page" value="yatoon-menu-orders"><input type="hidden" name="paged" value="<?php echo (int)$filters['paged']; ?>"><input type="hidden" name="layout" value="<?php echo esc_attr($filters['layout']); ?>">
        <label class="ys-filter-view"><span class="screen-reader-text"><?php esc_html_e('Order status','yatoon-menu-online-ordering'); ?></span><select name="view"><?php foreach (yatoon_staff_statuses() as $key=>$label) : ?><option value="<?php echo esc_attr($key); ?>" <?php selected($filters['view'],$key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
        <label class="ys-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e('Search orders','yatoon-menu-online-ordering'); ?></span><input name="q" type="search" maxlength="120" value="<?php echo esc_attr($filters['q']); ?>" placeholder="<?php esc_attr_e('Order, customer or dish','yatoon-menu-online-ordering'); ?>"></label>
        <label><span><?php esc_html_e('From','yatoon-menu-online-ordering'); ?></span><input type="date" name="date_from" value="<?php echo esc_attr($filters['date_from']); ?>"></label><label><span><?php esc_html_e('To','yatoon-menu-online-ordering'); ?></span><input type="date" name="date_to" value="<?php echo esc_attr($filters['date_to']); ?>"></label>
        <?php if (count(yatoon_parse_locations())>1) : ?><label><span class="screen-reader-text"><?php esc_html_e('Location','yatoon-menu-online-ordering'); ?></span><select name="location"><option value=""><?php esc_html_e('All locations','yatoon-menu-online-ordering'); ?></option><?php foreach(yatoon_parse_locations() as $key=>$location) : ?><option value="<?php echo esc_attr($key); ?>" <?php selected($filters['location'],$key); ?>><?php echo esc_html($location['name']); ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <button class="ys-button" type="submit"><?php esc_html_e('Apply','yatoon-menu-online-ordering'); ?></button><a class="ys-reset" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-orders&view=active')); ?>"><?php esc_html_e('Reset','yatoon-menu-online-ordering'); ?></a>
      </form>
      <div class="ys-toolbar">
          <div class="ys-layout-switch" aria-label="<?php esc_attr_e('Order layout','yatoon-menu-online-ordering'); ?>"><button type="button" class="ys-button<?php echo $filters['layout']==='list'?' is-active':''; ?>" data-ys-layout="list" aria-pressed="<?php echo $filters['layout']==='list'?'true':'false'; ?>"><?php esc_html_e('List','yatoon-menu-online-ordering'); ?></button>
          <button type="button" class="ys-button<?php echo $filters['layout']==='board'?' is-active':''; ?>" data-ys-layout="board" aria-pressed="<?php echo $filters['layout']==='board'?'true':'false'; ?>"><?php esc_html_e('Kitchen board','yatoon-menu-online-ordering'); ?></button>
          </div><a class="ys-attention" data-ys-view="payment_attention" href="<?php echo esc_url(yatoon_staff_url($filters,array('view'=>'payment_attention','paged'=>1))); ?>"><?php esc_html_e('Payment review','yatoon-menu-online-ordering'); ?> <span data-ys-attention><?php echo (int)$parts['attention']; ?></span></a><?php if ((current_user_can('manage_options') || current_user_can('yatoon_menu_view_reports')) && yatoon_security_feature_allowed('reports')) : ?><a class="ys-button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=yatoon_export_orders_csv&range=all'),'yatoon_export_orders_csv')); ?>"><?php esc_html_e('Export all orders','yatoon-menu-online-ordering'); ?></a><?php endif; ?><div class="ys-sync"><span class="ys-sync-text" role="status"><?php esc_html_e('Ready to sync','yatoon-menu-online-ordering'); ?></span><button type="button" class="ys-button" data-ys-refresh><?php esc_html_e('Refresh','yatoon-menu-online-ordering'); ?></button>
          </div>
          </div>
      <p class="ys-feedback" role="status" aria-live="polite"></p>
      <div class="ys-workarea"><section class="ys-results" aria-label="<?php esc_attr_e('Order list','yatoon-menu-online-ordering'); ?>"><div data-ys-fragment="list"><?php echo $parts['list']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fragment built from escaped output above. ?></div><nav class="ys-pagination" data-ys-fragment="pagination" aria-label="<?php esc_attr_e('Order pages','yatoon-menu-online-ordering'); ?>"><?php echo $parts['pagination']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fragment built from escaped output above. ?></nav></section><aside class="ys-detail" data-ys-fragment="detail" aria-label="<?php esc_attr_e('Order details','yatoon-menu-online-ordering'); ?>"><?php echo $parts['detail']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fragment built from escaped output above. ?></aside></div>
      <p class="ys-scope-note"><?php esc_html_e('Counts use the search, dates and location above. Blank dates include all dates. The kitchen board shows the current page.','yatoon-menu-online-ordering'); ?></p>
      <noscript><p><?php esc_html_e('Automatic updates need JavaScript. Filters, order links and action forms still work.','yatoon-menu-online-ordering'); ?></p></noscript>
    </div>
    <?php
}

add_action('wp_ajax_yatoon_staff_orders',function() {
    check_ajax_referer('yatoon_admin_nonce','nonce');
    if (!yatoon_menu_can_manage_orders()) { wp_send_json_error(__('Unauthorized','yatoon-menu-online-ordering'),403); }
    $result=yatoon_staff_order_query(yatoon_staff_filters($_POST));
    if (is_wp_error($result)) { wp_send_json_error($result->get_error_message(),503); }
    wp_send_json_success(yatoon_staff_orders_fragments($result,absint($_POST['order_id'] ?? 0)));
});

add_action('admin_post_yatoon_staff_order_action',function() {
    check_admin_referer('yatoon_admin_nonce','nonce');
    if (!yatoon_menu_can_manage_orders()) { wp_die(esc_html__('Unauthorized','yatoon-menu-online-ordering')); }
    $id=absint($_POST['order_id'] ?? 0); $op=sanitize_key(wp_unslash($_POST['operation'] ?? ''));
    if ($op==='cash') {
        $result=isset($_POST['payment_received']) && $_POST['payment_received']==='1' ? yatoon_collect_cash_payment($id) : new WP_Error('confirm',__('Confirm that you received the payment first.','yatoon-menu-online-ordering'));
    } elseif ($op==='cancel') {
        $result=yatoon_cancel_unpaid_order($id,sanitize_key(wp_unslash($_POST['from'] ?? '')),isset($_POST['restock']) && $_POST['restock']==='1',sanitize_textarea_field(wp_unslash($_POST['reason'] ?? '')));
    } else {
        $result=yatoon_workflow_transition($id,$op,sanitize_key(wp_unslash($_POST['from'] ?? '')));
    }
    if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message())); }
    wp_safe_redirect(add_query_arg(array('page'=>'yatoon-menu-orders','order_id'=>$id),admin_url('admin.php'))); exit;
});
