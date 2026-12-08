<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin stores orders, reservations and jobs in its own tables; they must be read and written live, so object caching would serve stale data.
/** Restaurant workflow, contact preferences, and honest operational feedback.
 * @package Yatoon_Menu
 */
defined( 'ABSPATH' ) || exit;

/** Contact requirements are decided on the server for the selected service and payment. */
function yatoon_contact_requirements( $fulfillment = 'pickup', $payment = 'cash' ) {
    $online = ! in_array( $payment, array( 'cash', 'manual' ), true );
    return array(
        'phone' => yatoon_security_feature_allowed( 'sms' ) && (bool) yatoon_setting( 'sms_enabled', 0 ) || 'required' === yatoon_setting( 'phone_policy', 'required' ) || 'delivery' === $fulfillment,
        'email' => $online || 'required' === yatoon_setting( 'email_policy', 'optional' ),
    );
}

/** Dialling preferences never change the store currency or merchant account country. */
function yatoon_phone_countries() {
    return array(
        '' => array( __( 'International / other', 'yatoon-menu-online-ordering' ), '', '' ),
        'GB' => array( __( 'United Kingdom', 'yatoon-menu-online-ordering' ), '44', '07700 900001' ),
        'US' => array( __( 'United States', 'yatoon-menu-online-ordering' ), '1', '202 555 0123' ),
        'CA' => array( __( 'Canada', 'yatoon-menu-online-ordering' ), '1', '416 555 0123' ),
        'AU' => array( __( 'Australia', 'yatoon-menu-online-ordering' ), '61', '0412 345 678' ),
        'NZ' => array( __( 'New Zealand', 'yatoon-menu-online-ordering' ), '64', '021 123 4567' ),
        'FR' => array( __( 'France', 'yatoon-menu-online-ordering' ), '33', '06 12 34 56 78' ),
        'DE' => array( __( 'Germany', 'yatoon-menu-online-ordering' ), '49', '0151 23456789' ),
        'IE' => array( __( 'Ireland', 'yatoon-menu-online-ordering' ), '353', '085 123 4567' ),
        'IT' => array( __( 'Italy', 'yatoon-menu-online-ordering' ), '39', '06 1234 5678' ),
        'ES' => array( __( 'Spain', 'yatoon-menu-online-ordering' ), '34', '612 345 678' ),
        'NL' => array( __( 'Netherlands', 'yatoon-menu-online-ordering' ), '31', '06 1234 5678' ),
        'CH' => array( __( 'Switzerland', 'yatoon-menu-online-ordering' ), '41', '079 123 45 67' ),
        'SE' => array( __( 'Sweden', 'yatoon-menu-online-ordering' ), '46', '070 123 45 67' ),
        'NO' => array( __( 'Norway', 'yatoon-menu-online-ordering' ), '47', '412 34 567' ),
        'DK' => array( __( 'Denmark', 'yatoon-menu-online-ordering' ), '45', '20 12 34 56' ),
        'CN' => array( __( 'China', 'yatoon-menu-online-ordering' ), '86', '138 0013 8000' ),
        'HK' => array( __( 'Hong Kong', 'yatoon-menu-online-ordering' ), '852', '5123 4567' ),
        'TW' => array( __( 'Taiwan', 'yatoon-menu-online-ordering' ), '886', '0912 345 678' ),
        'SG' => array( __( 'Singapore', 'yatoon-menu-online-ordering' ), '65', '8123 4567' ),
        'JP' => array( __( 'Japan', 'yatoon-menu-online-ordering' ), '81', '090 1234 5678' ),
        'KR' => array( __( 'South Korea', 'yatoon-menu-online-ordering' ), '82', '010 1234 5678' ),
        'IN' => array( __( 'India', 'yatoon-menu-online-ordering' ), '91', '98765 43210' ),
        'MY' => array( __( 'Malaysia', 'yatoon-menu-online-ordering' ), '60', '012 345 6789' ),
        'TH' => array( __( 'Thailand', 'yatoon-menu-online-ordering' ), '66', '081 234 5678' ),
        'AE' => array( __( 'United Arab Emirates', 'yatoon-menu-online-ordering' ), '971', '050 123 4567' ),
        'SA' => array( __( 'Saudi Arabia', 'yatoon-menu-online-ordering' ), '966', '050 123 4567' ),
        'ZA' => array( __( 'South Africa', 'yatoon-menu-online-ordering' ), '27', '082 123 4567' ),
        'BR' => array( __( 'Brazil', 'yatoon-menu-online-ordering' ), '55', '11 91234 5678' ),
        'MX' => array( __( 'Mexico', 'yatoon-menu-online-ordering' ), '52', '55 1234 5678' ),
    );
}

/** Resolve an explicitly configured location country, then the restaurant default. */
function yatoon_default_phone_country( $location_key = '' ) {
    $countries = yatoon_phone_countries();
    $locations = yatoon_parse_locations();
    $location_key = sanitize_key( $location_key ?: yatoon_current_location_key() );
    $overrides = array_replace( (array) yatoon_setting( 'location_phone_countries', array() ), (array) yatoon_setting( 'location_countries', array() ) );
    $country = isset( $locations[ $location_key ], $overrides[ $location_key ] ) && is_string( $overrides[ $location_key ] ) ? strtoupper( $overrides[ $location_key ] ) : '';
    if ( '' !== $country && isset( $countries[ $country ] ) ) {
        return $country;
    }
    $default = strtoupper( (string) yatoon_setting( 'restaurant_country', '' ) );
    if ( '' === $default ) { $default = strtoupper( (string) yatoon_setting( 'phone_country', '' ) ); }
    if ( '' === $default && function_exists( 'yatoon_currency_code' ) ) {
        // Without a saved country, a single-country currency is a safer guess than an empty selector that lists the UK first.
        $by_currency = array( 'USD' => 'US', 'CAD' => 'CA', 'GBP' => 'GB', 'AUD' => 'AU', 'NZD' => 'NZ', 'JPY' => 'JP', 'KRW' => 'KR', 'SGD' => 'SG', 'HKD' => 'HK', 'TWD' => 'TW', 'CNY' => 'CN', 'MXN' => 'MX', 'CHF' => 'CH', 'SEK' => 'SE', 'NOK' => 'NO', 'DKK' => 'DK', 'INR' => 'IN', 'BRL' => 'BR', 'ZAR' => 'ZA', 'AED' => 'AE' );
        $default     = $by_currency[ strtoupper( (string) yatoon_currency_code() ) ] ?? '';
    }
    return isset( $countries[ $default ] ) ? $default : '';
}

/** The restaurant country is also the default national phone format; it never changes currency. */
function yatoon_render_restaurant_country( $id = 'yatoon-restaurant-country', $required = false ) {
    $selected = strtoupper( (string) yatoon_setting( 'restaurant_country', yatoon_setting( 'phone_country', '' ) ) );
    ?>
    <select name="restaurant_country" id="<?php echo esc_attr( $id ); ?>"<?php echo $required ? ' required' : ''; ?>>
      <option value=""><?php esc_html_e( 'Choose restaurant country', 'yatoon-menu-online-ordering' ); ?></option>
      <?php foreach ( yatoon_phone_countries() as $code => $country ) : if ( '' === $code ) { continue; } ?>
      <option value="<?php echo esc_attr( $code ); ?>" <?php selected( $selected, $code ); ?>><?php echo esc_html( $country[0] . ' +' . $country[1] ); ?></option>
      <?php endforeach; ?>
    </select>
    <p class="description"><?php esc_html_e( 'Sets the default phone code for customers. Location overrides are in Checkout & language. Currency and payment account country are separate settings.', 'yatoon-menu-online-ordering' ); ?></p>
    <?php
}

/** Only catalog countries may become a restaurant default. */
function yatoon_sanitize_phone_country( $value ) {
    $country = is_scalar( $value ) ? strtoupper( sanitize_key( (string) $value ) ) : '';
    return isset( yatoon_phone_countries()[ $country ] ) ? $country : '';
}

/** Render a native, keyboard-accessible country picker beside the number. */
function yatoon_checkout_phone_control() {
    $selected = yatoon_default_phone_country();
    $countries = yatoon_phone_countries();
    $dial = $countries[ $selected ][1];
    ?>
    <div class="yatoon-phone-input-group">
      <div class="yatoon-phone-country-select">
        <span class="yatoon-phone-prefix" aria-hidden="true"><?php echo esc_html( $dial ? '+' . $dial : '+' ); ?></span>
        <select id="yatoon-phone-country" autocomplete="off" aria-label="<?php esc_attr_e( 'Phone country code', 'yatoon-menu-online-ordering' ); ?>">
          <?php foreach ( $countries as $code => $country ) : ?>
          <option value="<?php echo esc_attr( $code ); ?>" <?php selected( $selected, $code ); ?>><?php echo esc_html( $country[0] . ( $country[1] ? ' +' . $country[1] : '' ) ); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <input id="yatoon-cust-phone" type="tel" inputmode="tel" placeholder="<?php esc_attr_e( 'Phone number', 'yatoon-menu-online-ordering' ); ?>" autocomplete="tel-national" required>
    </div>
    <?php
}

/** Location overrides are restricted to configured locations and known dialling countries. */
function yatoon_save_location_phone_countries( $values ) {
    $saved = array();
    $countries = yatoon_phone_countries();
    foreach ( yatoon_parse_locations() as $key => $location ) {
        $country = isset( $values[ $key ] ) && is_string( $values[ $key ] ) ? strtoupper( sanitize_key( $values[ $key ] ) ) : '';
        if ( '' !== $country && isset( $countries[ $country ] ) ) {
            $saved[ $key ] = $country;
        }
    }
    update_option( 'yatoon_menu_location_countries', $saved );
}

/** Show explicit branch overrides without inferring a country from address or currency. */
function yatoon_location_phone_country_fields() {
    $locations = yatoon_parse_locations();
    $saved = array_replace( (array) yatoon_setting( 'location_phone_countries', array() ), (array) yatoon_setting( 'location_countries', array() ) );
    if ( count( $locations ) < 2 && ! array_intersect_key( $saved, $locations ) ) {
        return;
    }
    ?>
    <fieldset class="yatoon-location-phone-countries"><legend><?php esc_html_e( 'Location country / region', 'yatoon-menu-online-ordering' ); ?></legend>
      <p><?php esc_html_e( 'Set each location country. Checkout uses its phone code automatically; customers can change it for an international number.', 'yatoon-menu-online-ordering' ); ?></p>
      <div class="yatoon-form-grid">
      <?php foreach ( $locations as $key => $location ) : ?>
        <label><?php echo esc_html( $location['name'] ); ?>
          <select name="location_countries[<?php echo esc_attr( $key ); ?>]">
            <option value=""><?php esc_html_e( 'Use restaurant default', 'yatoon-menu-online-ordering' ); ?></option>
            <?php foreach ( yatoon_phone_countries() as $code => $country ) : if ( '' === $code ) { continue; } ?>
            <option value="<?php echo esc_attr( $code ); ?>" <?php selected( $saved[ $key ] ?? '', $code ); ?>><?php echo esc_html( $country[0] . ' +' . $country[1] ); ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      <?php endforeach; ?>
      </div>
    </fieldset>
    <?php
}

/** Normalize selected national dialling formats; an explicit + always takes precedence. */
function yatoon_contact_phone( $value, $country = '' ) {
    $value = trim( (string) $value );
    if ( '' === $value ) { return ''; }
    if ( ! preg_match( '/^\+?[0-9\s().-]+$/D', $value ) ) { return new WP_Error( 'phone', __( 'Enter a valid phone number, including its country code when needed.', 'yatoon-menu-online-ordering' ) ); }
    $digits = preg_replace( '/\D/', '', $value );
    if ( strpos( $value, '00' ) === 0 ) { $digits = substr( $digits, 2 ); $value = '+' . $digits; }
    $countries = yatoon_phone_countries();
    if ( strpos( $value, '+' ) !== 0 && isset( $countries[ $country ] ) && $countries[ $country ][1] ) {
        $prefix = $countries[ $country ][1];
        if ( '1' === $prefix && strlen( $digits ) === 11 && '1' === $digits[0] ) { $digits = substr( $digits, 1 ); }
        if ( ! in_array( $country, array( 'IT', 'US', 'CA' ), true ) ) { $digits = ltrim( $digits, '0' ); }
        $digits = $prefix . $digits;
        $value = '+' . $digits;
    }
    if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) { return new WP_Error( 'phone', __( 'Enter a phone number with 7 to 15 digits.', 'yatoon-menu-online-ordering' ) ); }
    return strpos( $value, '+' ) === 0 ? '+' . $digits : $digits;
}

/** Cache attachment resolution within this render, then use WordPress responsive image sizes. */
function yatoon_responsive_dish_image( $item, $featured = false, $priority = false ) {
    static $attachments = array();
    $url = $item->image_url;
    if ( ! $url ) { return ''; }
    if ( ! isset( $attachments[ $url ] ) ) {
        $uploads = wp_upload_dir();
        $attachments[ $url ] = strpos( $url, $uploads['baseurl'] . '/' ) === 0 ? attachment_url_to_postid( $url ) : 0;
    }
    $focus = get_option( 'yatoon_menu_image_focus_' . (int) $item->id, array( 50, 50 ) );
    $attrs = array( 'alt' => $item->name, 'class' => $featured ? 'yatoon-feat-img' : 'yatoon-item-img', 'loading' => $priority ? 'eager' : 'lazy', 'decoding' => 'async', 'style' => 'object-position:' . max( 0, min( 100, (int) $focus[0] ) ) . '% ' . max( 0, min( 100, (int) $focus[1] ) ) . '%;', 'sizes' => $featured ? '(max-width:640px) 240px, 360px' : '(max-width:640px) 112px, 160px' );
    if ( $priority ) { $attrs['fetchpriority'] = 'high'; }
    if ( $attachments[ $url ] ) { return wp_get_attachment_image( $attachments[ $url ], $featured ? 'medium_large' : 'medium', false, $attrs ); }
    $html = '<img src="' . esc_url( $url ) . '" width="' . ( $featured ? 360 : 160 ) . '" height="' . ( $featured ? 240 : 120 ) . '"';
    foreach ( $attrs as $key => $value ) { $html .= ' ' . $key . '="' . esc_attr( $value ) . '"'; }
    return $html . '>';
}

function yatoon_workflow_allowed() { return yatoon_menu_can_manage_orders() || yatoon_menu_can_manage_kitchen(); }

/** Staff-only rehearsal is kept outside orders, sales, inventory, and notification tables. */
function yatoon_workflow_practice( $operation, $generation = '' ) {
    if(!yatoon_workflow_allowed()){return new WP_Error('forbidden',__('Staff access is required.','yatoon-menu-online-ordering'));}
    if($operation==='read'){return get_transient('yatoon_menu_practice')?:null;}
    if($operation==='start'&&!current_user_can('manage_options')){return new WP_Error('forbidden',__('Only an administrator can start a rehearsal.','yatoon-menu-online-ordering'));}
    $lock=yatoon_acquire_lock('practice_order');if(is_wp_error($lock)){return$lock;}
    try{
        $practice=get_transient('yatoon_menu_practice');
        if($operation==='start'){
            if($practice&&$practice['status']!=='done'){return$practice;}
            $items=yatoon_get_menu_items();
            if(!$items){return new WP_Error('menu',__('Add a menu dish before starting a kitchen rehearsal.','yatoon-menu-online-ordering'));}
            $dish=$items[0];
            $practice=array('generation'=>wp_generate_uuid4(),'number'=>'PRACTICE-'.strtoupper(wp_generate_password(6,false,false)),'name'=>$dish->name,'note'=>__('Practice note: check options and dietary instructions.','yatoon-menu-online-ordering'),'status'=>'new','at'=>time(),'created_by'=>get_current_user_id());
        }elseif($operation==='advance'){
            if(!$practice||!hash_equals($practice['generation'],$generation)){return new WP_Error('expired',__('This rehearsal expired or was replaced.','yatoon-menu-online-ordering'));}
            $next=array('new'=>'preparing','preparing'=>'ready','ready'=>'done');
            if(!isset($next[$practice['status']])){return$practice;}
            $practice['status']=$next[$practice['status']];
            if($practice['status']==='done'){update_option('yatoon_menu_rehearsal_verification',array('at'=>time(),'staff'=>get_current_user_id(),'fingerprint'=>yatoon_readiness_fingerprint()),false);}
        }else{return new WP_Error('operation',__('Choose a valid rehearsal action.','yatoon-menu-online-ordering'));}
        set_transient('yatoon_menu_practice',$practice,HOUR_IN_SECONDS);return$practice;
    }finally{yatoon_release_lock($lock);}
}
add_action('wp_ajax_yatoon_workflow_practice',function(){
    check_ajax_referer('yatoon_admin_nonce','nonce');
    $result=yatoon_workflow_practice(sanitize_key(wp_unslash($_POST['operation']??'read')),sanitize_text_field(wp_unslash($_POST['generation']??'')));
    if(is_wp_error($result)){wp_send_json_error($result->get_error_message());}wp_send_json_success($result);
});

function yatoon_workflow_ops_bar($show_receiver = true) {
    if(!yatoon_workflow_allowed()){return;}
    $until=(int)yatoon_setting('pause_until',0);
    $busy_window=(array)get_option('yatoon_menu_busy_window',array());
    if ($show_receiver && function_exists('yatoon_ordering_receiver_notice')) { yatoon_ordering_receiver_notice(); }
    ?><div class="yatoon-operations-bar"><strong><?php echo esc_html(yatoon_service_paused()?__('Ordering paused','yatoon-menu-online-ordering'):__('Kitchen controls','yatoon-menu-online-ordering')); ?></strong><span><?php echo esc_html(sprintf(/* translators: %d: number of minutes added to preparation time. */ __('Busy delay: %d minutes','yatoon-menu-online-ordering'),yatoon_kitchen_busy_minutes())); ?><?php if($until>time()){echo ' · '.esc_html(sprintf(__('Resumes at %s','yatoon-menu-online-ordering'),wp_date(get_option('time_format','g:i a'),$until,wp_timezone())));} ?><?php if((int)($busy_window['until']??0)>time()){echo ' · '.esc_html(sprintf(/* translators: %s: local time when temporary busy delay expires. */ __('Temporary busy delay ends at %s','yatoon-menu-online-ordering'),wp_date(get_option('time_format','g:i a'),$busy_window['until'],wp_timezone())));} ?></span><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('yatoon_quick_operations'); ?><input type="hidden" name="action" value="yatoon_quick_operations"><label><?php esc_html_e('Busy mode duration (minutes)','yatoon-menu-online-ordering'); ?> <input type="number" name="busy_minutes" value="60" min="5" max="240" style="width:80px"></label>
        <button class="button" name="operation" value="busy"><?php esc_html_e('Busy +15 min','yatoon-menu-online-ordering'); ?></button>
        <button class="button" name="operation" value="normal"><?php esc_html_e('Normal wait','yatoon-menu-online-ordering'); ?></button>
        <?php if(yatoon_service_paused()): ?>
        <button class="button" name="operation" value="resume"><?php esc_html_e('Resume now','yatoon-menu-online-ordering'); ?></button>
        <?php else: ?>
        <label><?php esc_html_e('Pause minutes','yatoon-menu-online-ordering'); ?> <input type="number" name="pause_minutes" value="30" min="5" max="1440" style="width:80px"></label>
        <button class="button" name="operation" value="pause"><?php esc_html_e('Pause & auto-resume','yatoon-menu-online-ordering'); ?></button>
        <?php endif; ?>
        </form>
    <?php if(yatoon_menu_manager_allowed()): ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('yatoon_temporary_soldout'); ?><input type="hidden" name="action" value="yatoon_temporary_soldout"><label><span class="screen-reader-text"><?php esc_html_e('Dish availability','yatoon-menu-online-ordering'); ?></span><select name="dish_id" required><option value=""><?php esc_html_e('Choose dish…','yatoon-menu-online-ordering'); ?></option><?php foreach(yatoon_get_all_items()as$dish): ?><option value="<?php echo (int)$dish->id; ?>"><?php echo esc_html($dish->name); ?></option><?php endforeach; ?></select></label><button class="button" name="soldout_action" value="today"><?php esc_html_e('Sold out today','yatoon-menu-online-ordering'); ?></button><button class="button" name="soldout_action" value="restore"><?php esc_html_e('Clear temporary sold out','yatoon-menu-online-ordering'); ?></button></form><small><?php esc_html_e('Temporary sold out resets at restaurant-local midnight and keeps tracked stock.','yatoon-menu-online-ordering'); ?></small><?php endif; ?></div><?php yatoon_kitchen_review_panel();
}
function yatoon_workflow_temporary_soldout($id,$action){
    if(!yatoon_menu_manager_allowed()||!in_array($action,array('today','restore'),true)){return new WP_Error('forbidden',__('You cannot change dish availability.','yatoon-menu-online-ordering'));}
    $lock=yatoon_acquire_lock('checkout_inventory');if(is_wp_error($lock)){return$lock;}
    try{
        if(!yatoon_get_menu_item($id)){return new WP_Error('dish',__('Dish not found.','yatoon-menu-online-ordering'));}
        $values=get_option('yatoon_menu_temporary_soldout',array());
        foreach($values as$key=>$until){if($until<=time()){unset($values[$key]);}}
        if($action==='today'){$values[$id]=yatoon_service_now()->modify('tomorrow')->setTime(0,0)->getTimestamp();}else{unset($values[$id]);}
        update_option('yatoon_menu_temporary_soldout',$values,false);do_action('yatoon_menu_items_changed',array((int)$id),'soldout_today');return true;
    }finally{yatoon_release_lock($lock);}
}
add_action('admin_post_yatoon_temporary_soldout',function(){
    check_admin_referer('yatoon_temporary_soldout');
    $result=yatoon_workflow_temporary_soldout(absint($_POST['dish_id']??0),sanitize_key(wp_unslash($_POST['soldout_action']??'')));
    if(is_wp_error($result)){wp_die(esc_html($result->get_error_message()),'',array('response'=>400));}
    wp_safe_redirect(wp_get_referer()?:admin_url('admin.php?page=yatoon-menu-orders'));exit;
});

/** Append bounded staff history without changing the customer's reserved pickup window. */
function yatoon_workflow_meta( $order, $event ) {
    $meta = $order->order_meta;
    $events = isset( $meta['workflow_history'] ) && is_array( $meta['workflow_history'] ) ? $meta['workflow_history'] : array();
    $events[] = array( 'event' => $event, 'at' => time(), 'staff' => get_current_user_id() );
    $meta['workflow_history'] = array_slice( $events, -30 );
    return $meta;
}

/** Queue an explicit status/ETA email with a durable event key; no print/SMS duplicate is implied. */
function yatoon_queue_workflow_email( $order, $channel, $event_key ) {
    if ( ! yatoon_setting( 'email_enabled', 1 ) || ! $order->customer_email ) { return true; }
    global $wpdb;
    $ok = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}yatoon_notification_jobs (job_key,order_id,channel,state,next_attempt) VALUES (%s,%d,%s,'pending',%s)", hash( 'sha256', $channel . '|' . $order->id . '|' . $event_key ), $order->id, $channel, gmdate( 'Y-m-d H:i:s' ) ) );
    if ( false === $ok ) { return false; }
    if ( ! wp_next_scheduled( 'yatoon_run_notification_jobs' ) ) { wp_schedule_single_event( time() + 5, 'yatoon_run_notification_jobs' ); }
    return true;
}

function yatoon_deliver_workflow_email( $order, $channel ) {
    if ( ! $order->customer_email || ! yatoon_setting( 'email_enabled', 1 ) ) { return true; }
    if ( strpos( $channel, 'status_' ) === 0 ) { return yatoon_send_status_email( $order, substr( $channel, 7 ) ); }
    $when = yatoon_format_datetime( $order->order_meta['estimated_ready_at'] ?? '', array( 'locale' => yatoon_order_display_locale( $order ) ) );
    /* translators: 1: order number, 2: estimated ready time, 3: time zone name. */
    $text = sprintf( __( 'Your restaurant updated the estimated ready time for order #%1$s to %2$s (%3$s).', 'yatoon-menu-online-ordering' ), $order->order_number, $when, wp_timezone_string() );
    return yatoon_send_branded_email( $order->customer_email, sprintf( /* translators: %s: order number. */ __( 'Updated time for order #%s', 'yatoon-menu-online-ordering' ), $order->order_number ), array(
        'order'        => $order,
        'heading'      => __( 'Updated time for your order', 'yatoon-menu-online-ordering' ),
        'text'         => $text,
        'tracking_url' => yatoon_order_tracking_url( $order->order_number, $order->tracking_token ),
    ) );
}

/**
 * Move an order along the kitchen flow, serialize writes and queue forward notifications once.
 *
 * $expected is the status the staff screen last showed. When another terminal has already moved the
 * order, the stale click is refused with a conflict instead of silently overwriting that work.
 * Moving backwards is only possible as an explicit undo by someone who can manage orders.
 */
function yatoon_workflow_transition( $id, $status, $expected = '', $undo = false ) {
    if ( ! yatoon_workflow_allowed() || ! in_array( $status, array( 'new', 'preparing', 'ready', 'done' ), true ) ) { return new WP_Error( 'forbidden', __( 'You cannot make this order update.', 'yatoon-menu-online-ordering' ) ); }
    $expected = sanitize_key( (string) $expected );
    if ( $undo && ! yatoon_menu_can_manage_orders() ) { return new WP_Error( 'forbidden', __( 'Only order managers can move an order back.', 'yatoon-menu-online-ordering' ) ); }
    $lock = yatoon_acquire_lock( 'checkout_inventory' );
    if ( is_wp_error( $lock ) ) { return $lock; }
    global $wpdb;
    $committed = false;
    try {
        $order = yatoon_get_order( $id );
        if ( ! $order || ! in_array( $order->status, array( 'new', 'preparing', 'ready', 'done' ), true ) ) { return new WP_Error( 'order', __( 'This order is unavailable or needs payment review.', 'yatoon-menu-online-ordering' ) ); }
        $rank = array( 'new' => 0, 'preparing' => 1, 'ready' => 2, 'done' => 3 );
        $names = array( 'new' => __( 'New', 'yatoon-menu-online-ordering' ), 'preparing' => __( 'Preparing', 'yatoon-menu-online-ordering' ), 'ready' => __( 'Ready', 'yatoon-menu-online-ordering' ), 'done' => __( 'Completed', 'yatoon-menu-online-ordering' ) );
        if ( '' !== $expected && $expected !== $order->status && ! ( $status === $order->status ) ) {
            /* translators: %s: current order status */
            return new WP_Error( 'conflict', sprintf( __( 'Another device already moved this order to “%s”. The screen has been refreshed.', 'yatoon-menu-online-ordering' ), $names[ $order->status ] ), array( 'status' => $order->status ) );
        }
        if ( $status === $order->status ) { return array( 'status' => $status, 'unchanged' => true ); }
        if ( $rank[ $status ] < $rank[ $order->status ] && ! $undo ) {
            /* translators: %s: current order status */
            return new WP_Error( 'conflict', sprintf( __( 'This order is already “%s”. Use Move back if it was a mistake.', 'yatoon-menu-online-ordering' ), $names[ $order->status ] ), array( 'status' => $order->status ) );
        }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'save', __( 'Could not start saving the order.', 'yatoon-menu-online-ordering' ) ); }
        $meta = yatoon_workflow_meta( $order, $status );
        if (in_array($status, array('new', 'preparing'), true)) { $meta['kitchen_active_at'] = yatoon_service_now()->getTimestamp(); }
        if ( 'preparing' === $status && empty( $meta['accepted_at'] ) ) { $meta['accepted_at'] = time(); }
        if ( 'ready' === $status && empty( $meta['ready_at'] ) ) { $meta['ready_at'] = time(); }
        if ( 'done' === $status && empty( $meta['done_at'] ) ) { $meta['done_at'] = time(); }
        if ( $rank[ $status ] < $rank[ $order->status ] ) { unset( $meta['ready_at'], $meta['done_at'] ); if ( 'new' === $status ) { unset( $meta['accepted_at'] ); } }
        $saved = $wpdb->update( $wpdb->prefix . 'yatoon_menu_orders', array( 'status' => $status, 'order_meta' => wp_json_encode( $meta ), 'notified_ready' => 'ready' === $status ? 1 : $order->notified_ready ), array( 'id' => $id ) );
        if ( false === $saved || ( $rank[ $status ] > $rank[ $order->status ] && ! yatoon_queue_workflow_email( $order, 'status_' . $status, $status ) ) || false === $wpdb->query( 'COMMIT' ) ) { return new WP_Error( 'save', __( 'Could not save the order. Please try again.', 'yatoon-menu-online-ordering' ) ); }
        $committed = true;
        do_action('yatoon_order_status_changed',$id,$status);
        return array( 'status' => $status );
    } finally { if ( ! $committed ) { $wpdb->query( 'ROLLBACK' ); } yatoon_release_lock( $lock ); }
}

function yatoon_workflow_eta( $id, $value, $notify = false ) {
    if ( ! yatoon_workflow_allowed() ) { return new WP_Error( 'forbidden', __( 'You cannot adjust this order.', 'yatoon-menu-online-ordering' ) ); }
    $date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', str_replace( 'T', ' ', $value ), wp_timezone() );
    if ( ! $date || $date->format( 'Y-m-d H:i' ) !== str_replace( 'T', ' ', $value ) || $date < yatoon_service_now()->modify( '-1 minute' ) || $date > yatoon_service_now()->modify( '+7 days' ) ) { return new WP_Error( 'time', __( 'Choose an estimated ready time within the next seven days, in the restaurant timezone.', 'yatoon-menu-online-ordering' ) ); }
    $lock = yatoon_acquire_lock( 'checkout_inventory' );
    if ( is_wp_error( $lock ) ) { return $lock; }
    global $wpdb;
    $committed = false;
    try {
        $order = yatoon_get_order( $id );
        if ( ! $order || ! in_array( $order->status, array( 'new', 'preparing', 'ready' ), true ) ) { return new WP_Error( 'order', __( 'Only active received orders can have their time adjusted.', 'yatoon-menu-online-ordering' ) ); }
        $key = $date->format( 'Y-m-d H:i' );
        if ( ( $order->order_meta['estimated_ready_at'] ?? '' ) === $key ) { return array( 'estimated_ready_at' => $key ); }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'save', __( 'Could not start saving the order.', 'yatoon-menu-online-ordering' ) ); }
        $meta = yatoon_workflow_meta( $order, 'eta' );
        $meta['estimated_ready_at'] = $key;
        if (in_array($order->status, array('new', 'preparing'), true)) { $meta['kitchen_active_at'] = yatoon_service_now()->getTimestamp(); }
        $meta['eta_revision'] = (int) ( $meta['eta_revision'] ?? 0 ) + 1;
        if ( false === $wpdb->update( $wpdb->prefix . 'yatoon_menu_orders', array( 'order_meta' => wp_json_encode( $meta ) ), array( 'id' => $id ) ) || ( $notify && ! yatoon_queue_workflow_email( $order, 'eta_update', $meta['eta_revision'] ) ) || false === $wpdb->query( 'COMMIT' ) ) { return new WP_Error( 'save', __( 'The updated time could not be saved.', 'yatoon-menu-online-ordering' ) ); }
        $committed = true;
        return array( 'estimated_ready_at' => $key, 'email_queued' => $notify && (bool) $order->customer_email && (bool) yatoon_setting( 'email_enabled', 1 ) );
    } finally { if ( ! $committed ) { $wpdb->query( 'ROLLBACK' ); } yatoon_release_lock( $lock ); }
}

add_action( 'wp_ajax_yatoon_workflow_eta', function () {
    check_ajax_referer( 'yatoon_admin_nonce', 'nonce' );
    $result = yatoon_workflow_eta( absint( $_POST['order_id'] ?? 0 ), sanitize_text_field( wp_unslash( $_POST['ready_at'] ?? '' ) ), ! empty( $_POST['notify'] ) );
    if ( is_wp_error( $result ) ) { wp_send_json_error( $result->get_error_message() ); }
    wp_send_json_success( $result );
} );

/** Notification state is service acceptance, never a claim of inbox delivery or paper output. */
function yatoon_workflow_notification_rows( $order_id ) {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT job_key,channel,state,attempts,next_attempt FROM {$wpdb->prefix}yatoon_notification_jobs WHERE order_id=%d AND LEFT(channel,12)<>'reservation_' ORDER BY next_attempt DESC LIMIT 30", $order_id ), ARRAY_A );
    foreach ( $rows as &$row ) {
        $print = 'cloud_print' === $row['channel'];
        $row['label'] = $print ? __( 'Cloud print', 'yatoon-menu-online-ordering' ) : ( 'sms' === $row['channel'] ? __( 'SMS', 'yatoon-menu-online-ordering' ) : str_replace( '_', ' ', $row['channel'] ) );
        $labels = array( 'pending' => __( 'Queued', 'yatoon-menu-online-ordering' ), 'processing' => __( 'Sending', 'yatoon-menu-online-ordering' ), 'failed' => __( 'Failed after retries', 'yatoon-menu-online-ordering' ), 'skipped' => __( 'Disabled / not applicable', 'yatoon-menu-online-ordering' ), 'sent' => $print ? __( 'Accepted by print service; paper output unconfirmed', 'yatoon-menu-online-ordering' ) : __( 'Accepted by sending service; delivery unconfirmed', 'yatoon-menu-online-ordering' ) );
        $row['state_label'] = $labels[ $row['state'] ] ?? $row['state'];
        if($print&&function_exists('yatoon_print_receipt')){$receipt=yatoon_print_receipt($row['job_key']);if(($receipt['state']??'')==='printed'){$row['state_label']=__('Printer confirmed output','yatoon-menu-online-ordering');}elseif(($receipt['state']??'')==='failed'){$row['state_label']=__('Printer reported a failure','yatoon-menu-online-ordering');}}
    } unset( $row );
    return $rows;
}

function yatoon_workflow_retry( $key ) {
    if ( ! yatoon_menu_can_manage_orders() || ! preg_match( '/^[a-f0-9]{64}$/D', $key ) ) { return new WP_Error( 'forbidden', __( 'You cannot retry this notification.', 'yatoon-menu-online-ordering' ) ); }
    $lock = yatoon_acquire_lock( 'notification|' . $key, 600 );
    if ( is_wp_error( $lock ) ) { return $lock; }
    global $wpdb;
    try {
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_notification_jobs WHERE job_key=%s", $key ) );
        if ( ! $row || 0 === strpos( $row->channel, 'reservation_' ) || 'failed' !== $row->state || get_transient( 'yatoon_retry_' . $key ) ) { return new WP_Error( 'retry', __( 'Only failed notifications can be retried. Please wait a minute between attempts.', 'yatoon-menu-online-ordering' ) ); }
        if ( false === $wpdb->update( $wpdb->prefix . 'yatoon_notification_jobs', array( 'state' => 'pending', 'attempts' => 0, 'next_attempt' => gmdate( 'Y-m-d H:i:s' ), 'last_error' => '' ), array( 'job_key' => $key, 'state' => 'failed' ) ) ) { return new WP_Error( 'retry', __( 'Could not queue the retry.', 'yatoon-menu-online-ordering' ) ); }
        set_transient( 'yatoon_retry_' . $key, 1, MINUTE_IN_SECONDS );
        if ( ! wp_next_scheduled( 'yatoon_run_notification_jobs' ) ) { wp_schedule_single_event( time() + 1, 'yatoon_run_notification_jobs' ); }
        return true;
    } finally { yatoon_release_lock( $lock ); }
}

add_action( 'wp_ajax_yatoon_workflow_order', function () {
    check_ajax_referer( 'yatoon_admin_nonce', 'nonce' );
    if ( ! yatoon_workflow_allowed() ) { wp_send_json_error( __( 'Unauthorized.', 'yatoon-menu-online-ordering' ) ); }
    $order = yatoon_get_order( absint( $_POST['order_id'] ?? 0 ) );
    if ( ! $order ) { wp_send_json_error( __( 'Order not found.', 'yatoon-menu-online-ordering' ) ); }
    wp_send_json_success( array( 'notifications' => yatoon_workflow_notification_rows( $order->id ), 'eta' => $order->order_meta['estimated_ready_at'] ?? '', 'pickup' => $order->pickup_slot, 'history' => $order->order_meta['workflow_history'] ?? array(), 'print_dialogs' => (int) ( $order->order_meta['print_dialogs'] ?? 0 ), 'timezone' => wp_timezone_string(), 'can_retry' => yatoon_menu_can_manage_orders(), 'can_reprint' => yatoon_menu_can_manage_orders() && ( ( function_exists('yatoon_send_cloud_print_order') && (bool)yatoon_setting('cloud_print_webhook','') ) || ( function_exists('yatoon_cloudprnt_enabled') && yatoon_cloudprnt_enabled() ) ) ) );
} );
add_action( 'wp_ajax_yatoon_workflow_retry', function () {
    check_ajax_referer( 'yatoon_admin_nonce', 'nonce' );
    $result = yatoon_workflow_retry( sanitize_key( wp_unslash( $_POST['job_key'] ?? '' ) ) );
    if ( is_wp_error( $result ) ) { wp_send_json_error( $result->get_error_message() ); }
    wp_send_json_success();
} );

function yatoon_workflow_reprint( $order_id, $request ) {
    $direct=function_exists('yatoon_cloudprnt_enabled')&&yatoon_cloudprnt_enabled();
    if(!yatoon_menu_can_manage_orders() || (!$direct && (!function_exists('yatoon_send_cloud_print_order') || !yatoon_setting('cloud_print_webhook',''))) || !preg_match('/^[A-Za-z0-9-]{20,64}$/D',$request)){
        return new WP_Error('forbidden',__('Cloud print is unavailable or this request is invalid.','yatoon-menu-online-ordering'));
    }
    $order=yatoon_get_order($order_id);
    if(!$order||!in_array($order->status,array('new','preparing','ready','done'),true)){return new WP_Error('order',__('Only received orders can be reprinted.','yatoon-menu-online-ordering'));}
    $key=hash('sha256','reprint|'.$order_id.'|'.$request);
    $lock=yatoon_acquire_lock('reprint|'.$order_id);if(is_wp_error($lock)){return $lock;}
    global $wpdb;
    try{
        if($direct){
            // Save the intent durably; the worker retries printer-lock and storage failures.
            $identity='reprint|'.$order_id.'|'.$request;
            $task_key=hash('sha256','cloudprnt_reprint|'.$identity);
            $exists=$wpdb->get_var($wpdb->prepare("SELECT job_key FROM {$wpdb->prefix}yatoon_tasks WHERE job_key=%s",$task_key));
            if(!$exists && get_transient('yatoon_reprint_'.$order_id)){return new WP_Error('wait',__('Wait a minute and check the printer before requesting another copy.','yatoon-menu-online-ordering'));}
            $queued=yatoon_task_enqueue('cloudprnt_reprint',array('order_id'=>$order_id,'identity'=>$identity,'sections'=>yatoon_cloudprnt_sections()),$identity);
            if(is_wp_error($queued)){return $queued;}
            set_transient('yatoon_reprint_'.$order_id,1,MINUTE_IN_SECONDS);
            return true;
        }
        if($wpdb->get_var($wpdb->prepare("SELECT job_key FROM {$wpdb->prefix}yatoon_notification_jobs WHERE job_key=%s",$key))){return true;}
        if(get_transient('yatoon_reprint_'.$order_id)){return new WP_Error('wait',__('Wait a minute and check the printer before requesting another copy.','yatoon-menu-online-ordering'));}
        if(false===$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->prefix}yatoon_notification_jobs (job_key,order_id,channel,state,next_attempt) VALUES (%s,%d,'cloud_print','pending',%s)",$key,$order_id,gmdate('Y-m-d H:i:s')))){return new WP_Error('save',__('Could not queue the reprint.','yatoon-menu-online-ordering'));}
        set_transient('yatoon_reprint_'.$order_id,1,MINUTE_IN_SECONDS);
        if(!wp_next_scheduled('yatoon_run_notification_jobs')){wp_schedule_single_event(time()+1,'yatoon_run_notification_jobs');}
        return true;
    }finally{yatoon_release_lock($lock);}
}
add_action('wp_ajax_yatoon_workflow_reprint',function(){
    check_ajax_referer('yatoon_admin_nonce','nonce');
    $result=yatoon_workflow_reprint(absint($_POST['order_id']??0),sanitize_text_field(wp_unslash($_POST['request_id']??'')));
    if(is_wp_error($result)){wp_send_json_error($result->get_error_message());}wp_send_json_success();
});

/** A disabled destination is a skipped job, not a successful delivery. */
function yatoon_notification_applicable( $order, $channel ) {
    if (!$order) { return false; }
    if ($channel === 'cancelled_email') { return $order->status === 'cancelled' && (bool)yatoon_setting('email_enabled',1) && (bool)$order->customer_email; }
    if ($channel === 'cancelled_restaurant') { return $order->status === 'cancelled' && (bool)yatoon_setting('restaurant_email',''); }
    if ($order->status === 'cancelled') { return false; }
    if($channel==='customer_email'||strpos($channel,'status_')===0||$channel==='eta_update'){return (bool)yatoon_setting('email_enabled',1)&&(bool)$order->customer_email;}
    if($channel==='restaurant_email'){return (bool)yatoon_setting('restaurant_email','');}
    if($channel==='cloud_print'){return yatoon_menu_is_pro()&&(bool)yatoon_setting('cloud_print_webhook','')&&$order->status!=='payment_attention';}
    if($channel==='cloudprnt'){return function_exists('yatoon_cloudprnt_enabled')&&yatoon_cloudprnt_enabled()&&$order->status!=='payment_attention';}
    if($channel==='sms'){return yatoon_menu_is_pro()&&(bool)yatoon_setting('sms_enabled',0)&&(bool)$order->customer_phone;}
    return true;
}

add_action('wp_ajax_yatoon_sort_categories',function(){
    check_ajax_referer('yatoon_admin_nonce','nonce');
    if(!yatoon_menu_manager_allowed()){wp_send_json_error(__('You cannot edit categories.','yatoon-menu-online-ordering'));}
    $posted=isset($_POST['names'])?map_deep(wp_unslash($_POST['names']),'sanitize_text_field'):array();
    if(!is_array($posted)||count($posted)>500){wp_send_json_error(__('Invalid category order.','yatoon-menu-online-ordering'));}
    $names=array_map('sanitize_text_field',$posted);
    $lock=yatoon_acquire_lock('menu_categories');if(is_wp_error($lock)){wp_send_json_error($lock->get_error_message());}
    $ok=false;
    try{$actual=array_column(yatoon_menu_categories(),'name');$a=$actual;$b=$names;sort($a);sort($b);if($a===$b&&count($names)===count(array_unique($names))){update_option('yatoon_menu_category_order',$names,false);$ok=true;}}
    finally{yatoon_release_lock($lock);}
    if(!$ok){wp_send_json_error(__('Categories changed. Refresh before sorting again.','yatoon-menu-online-ordering'));}wp_send_json_success();
});

add_action('admin_notices',function(){
    $page=sanitize_key(wp_unslash($_GET['page']??'')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection.
    if(strpos($page,'yatoon-menu')!==0||!current_user_can('manage_options')){return;}
    $nav=array('yatoon-menu-overview'=>__('Overview','yatoon-menu-online-ordering'),'yatoon-menu'=>__('Settings','yatoon-menu-online-ordering'),'yatoon-menu-hours'=>__('Hours & availability','yatoon-menu-online-ordering'),'yatoon-menu-experience'=>__('Checkout & language','yatoon-menu-online-ordering'),'yatoon-menu-operations'=>__('Operations & health','yatoon-menu-online-ordering'),'yatoon-menu-checks'=>__('Launch checks','yatoon-menu-online-ordering'),'yatoon-menu-setup'=>__('Setup guide','yatoon-menu-online-ordering'),'yatoon-menu-ai'=>__('AI assistant','yatoon-menu-online-ordering'),'yatoon-menu-qr-tables'=>__('QR tables','yatoon-menu-online-ordering'));
    if(!array_key_exists($page,$nav)||function_exists('yatoon_admin_group_nav')){return;}
    echo '<nav class="yatoon-workflow-nav" aria-label="'.esc_attr__('Restaurant administration','yatoon-menu-online-ordering').'">';
    foreach($nav as$slug=>$label){echo '<a '.($page===$slug?'aria-current="page"':'').' href="'.esc_url(admin_url('admin.php?page='.$slug)).'">'.esc_html($label).'</a>';}
    echo '</nav>';
});

/** Mark only the opening of the print view; a browser cannot prove paper was printed. */
function yatoon_workflow_print_opened( $id ) {
    $lock = yatoon_acquire_lock( 'checkout_inventory' );
    if ( is_wp_error( $lock ) ) { return 0; }
    global $wpdb;
    try {
        $order = yatoon_get_order( $id );
        if ( ! $order ) { return 0; }
        $meta = yatoon_workflow_meta( $order, 'print_view_opened' );
        $meta['print_dialogs'] = (int) ( $meta['print_dialogs'] ?? 0 ) + 1;
        if ( false === $wpdb->update( $wpdb->prefix . 'yatoon_menu_orders', array( 'order_meta' => wp_json_encode( $meta ) ), array( 'id' => $id ) ) ) { return 0; }
        return $meta['print_dialogs'];
    } finally { yatoon_release_lock( $lock ); }
}

/** Shared menu tabs keep legacy page URLs reachable. */
function yatoon_workflow_menu_tabs() {
    $tabs = array( 'yatoon-menu-items' => __( 'Dishes', 'yatoon-menu-online-ordering' ), 'yatoon-menu-categories' => __( 'Categories', 'yatoon-menu-online-ordering' ), 'yatoon-cooking-prefs' => __( 'Cooking preferences', 'yatoon-menu-online-ordering' ), 'yatoon-menu-tools' => __( 'Templates & import', 'yatoon-menu-online-ordering' ), 'yatoon-menu-migration' => __( 'Import & migration', 'yatoon-menu-online-ordering' ) );
    if ( ! current_user_can( 'manage_options' ) ) { unset( $tabs['yatoon-menu-migration'] ); }
    $current = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
    echo '<nav class="yatoon-manager-tabs" aria-label="' . esc_attr__( 'Menu management', 'yatoon-menu-online-ordering' ) . '">';
    foreach ( $tabs as $slug => $label ) { echo '<a class="' . ( $current === $slug ? 'is-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">' . esc_html( $label ) . '</a>'; }
    echo '</nav>';
}

add_action( 'admin_menu', function () {
    add_submenu_page( 'yatoon-menu', __( 'Checkout & language', 'yatoon-menu-online-ordering' ), __( 'Checkout & language', 'yatoon-menu-online-ordering' ), 'manage_options', 'yatoon-menu-experience', 'yatoon_workflow_settings_page' );
    add_submenu_page( 'yatoon-menu', __( 'Overview', 'yatoon-menu-online-ordering' ), __( 'Overview', 'yatoon-menu-online-ordering' ), 'manage_options', 'yatoon-menu-overview', 'yatoon_workflow_overview_page' );
}, 35 );

function yatoon_workflow_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    if ( isset( $_POST['yatoon_workflow_settings'] ) ) {
        check_admin_referer( 'yatoon_workflow_settings' );
        foreach ( array( 'phone_policy', 'email_policy' ) as $key ) { update_option( 'yatoon_menu_' . $key, 'optional' === sanitize_key( wp_unslash( $_POST[ $key ] ?? '' ) ) ? 'optional' : 'required' ); }
        $country = sanitize_key( wp_unslash( $_POST['restaurant_country'] ?? $_POST['phone_country'] ?? '' ) );
        update_option( 'yatoon_menu_restaurant_country', isset( yatoon_phone_countries()[ strtoupper( $country ) ] ) ? strtoupper( $country ) : '' );
        if ( isset( $_POST['location_countries'] ) && is_array( $_POST['location_countries'] ) ) {
            yatoon_save_location_phone_countries( array_map( 'sanitize_text_field', wp_unslash( $_POST['location_countries'] ) ) );
        }
        update_option( 'yatoon_menu_postal_required', isset( $_POST['postal_required'] ) ? 1 : 0 );
        update_option( 'yatoon_menu_compact_menu', isset( $_POST['compact_menu'] ) ? 1 : 0 );
        update_option( 'yatoon_menu_customer_language_switcher', isset( $_POST['customer_language_switcher'] ) ? 1 : 0 );
        yatoon_datetime_style_save();
        update_option( 'yatoon_menu_home_screen', isset( $_POST['home_screen'] ) ? 1 : 0 );
        yatoon_save_language_preferences( $_POST, 'customer' );
        $language_choices = yatoon_customer_language_catalog();
        $bilingual_primary = sanitize_text_field( wp_unslash( $_POST['bilingual_primary'] ?? 'en_US' ) );
        $bilingual_secondary = sanitize_text_field( wp_unslash( $_POST['bilingual_secondary'] ?? 'zh_CN' ) );
        if ( ! isset( $language_choices[ $bilingual_primary ] ) ) { $bilingual_primary = 'en_US'; }
        if ( ! isset( $language_choices[ $bilingual_secondary ] ) || $bilingual_secondary === $bilingual_primary ) {
            $bilingual_secondary = $bilingual_primary === 'zh_CN' ? 'en_US' : 'zh_CN';
            if ( ! isset( $language_choices[ $bilingual_secondary ] ) ) { $bilingual_secondary = $bilingual_primary; }
        }
        update_option( 'yatoon_menu_bilingual_display', isset( $_POST['bilingual_display'] ) ? 1 : 0 );
        update_option( 'yatoon_menu_bilingual_primary', $bilingual_primary );
        update_option( 'yatoon_menu_bilingual_secondary', $bilingual_secondary );
        update_option( 'yatoon_menu_kitchen_unaccepted_minutes', max( 1, min( 60, absint( wp_unslash( $_POST['kitchen_unaccepted_minutes'] ?? 3 ) ) ) ) );
        update_option( 'yatoon_menu_kitchen_late_minutes', max( 1, min( 240, absint( wp_unslash( $_POST['kitchen_late_minutes'] ?? 15 ) ) ) ) );
        echo '<div class="notice notice-success"><p>' . esc_html__( 'Checkout and display preferences saved.', 'yatoon-menu-online-ordering' ) . '</p></div>';
    }
    ?><div class="wrap yatoon-wrap yatoon-experience-admin"><h1><?php esc_html_e( 'Checkout & language', 'yatoon-menu-online-ordering' ); ?></h1><form method="post">
        <?php wp_nonce_field( 'yatoon_workflow_settings' ); ?><input type="hidden" name="yatoon_workflow_settings" value="1"><div class="yatoon-card">
        <h2><?php esc_html_e( 'Customer contact', 'yatoon-menu-online-ordering' ); ?></h2>
        <p><?php esc_html_e( 'Ask for the details your team needs. At least one contact method is always required. Delivery and SMS verification require a phone; online payment requires an email.', 'yatoon-menu-online-ordering' ); ?></p>
        <div class="yatoon-form-grid">
        <?php foreach ( array( 'phone_policy' => __( 'Phone', 'yatoon-menu-online-ordering' ), 'email_policy' => __( 'Email', 'yatoon-menu-online-ordering' ) ) as $key => $label ) : ?>
        <label><?php echo esc_html( $label ); ?><select name="<?php echo esc_attr( $key ); ?>"><option value="required" <?php selected( yatoon_setting( $key, 'email_policy' === $key ? 'optional' : 'required' ), 'required' ); ?>><?php esc_html_e( 'Required', 'yatoon-menu-online-ordering' ); ?></option><option value="optional" <?php selected( yatoon_setting( $key, 'email_policy' === $key ? 'optional' : 'required' ), 'optional' ); ?>><?php esc_html_e( 'Optional when possible', 'yatoon-menu-online-ordering' ); ?></option></select></label>
        <?php endforeach; ?>
        <label for="yatoon-contact-country"><?php esc_html_e( 'Restaurant country / region', 'yatoon-menu-online-ordering' ); ?><?php yatoon_render_restaurant_country('yatoon-contact-country'); ?></label>
        </div>
        <?php yatoon_location_phone_country_fields(); ?>
        <p><label><input type="checkbox" name="postal_required" value="1" <?php checked( yatoon_setting( 'postal_required', 1 ) ); ?>> <?php esc_html_e( 'Require a delivery postal code', 'yatoon-menu-online-ordering' ); ?></label></p>
        </div>
        <?php yatoon_account_signup_settings_card(); ?>
        <div class="yatoon-card">
        <h2><?php esc_html_e( 'Kitchen timing alerts', 'yatoon-menu-online-ordering' ); ?></h2>
        <p><?php esc_html_e( 'Tickets are highlighted, and the alert sound repeats on open kitchen screens, so no order waits unnoticed.', 'yatoon-menu-online-ordering' ); ?></p>
        <div class="yatoon-form-grid">
        <label><?php esc_html_e( 'Remind me when a new order is not accepted after (minutes)', 'yatoon-menu-online-ordering' ); ?><input type="number" name="kitchen_unaccepted_minutes" min="1" max="60" value="<?php echo esc_attr( (int) yatoon_setting( 'kitchen_unaccepted_minutes', 3 ) ); ?>"></label>
        <label><?php esc_html_e( 'Mark an order late after (minutes since it was placed)', 'yatoon-menu-online-ordering' ); ?><input type="number" name="kitchen_late_minutes" min="1" max="240" value="<?php echo esc_attr( (int) yatoon_setting( 'kitchen_late_minutes', 15 ) ); ?>"></label>
        </div>
        </div>
        <div class="yatoon-card">
        <h2><?php esc_html_e( 'Display & language', 'yatoon-menu-online-ordering' ); ?></h2>
        <p><label><input type="checkbox" name="compact_menu" value="1" <?php checked( yatoon_setting( 'compact_menu', 1 ) ); ?>> <?php esc_html_e( 'Compact menu header with ordering hours', 'yatoon-menu-online-ordering' ); ?></label></p>
        <p><label><input type="checkbox" name="home_screen" value="1" <?php checked( yatoon_setting( 'home_screen', 1 ) ); ?>> <?php esc_html_e( 'Let customers add the ordering page to their phone home screen', 'yatoon-menu-online-ordering' ); ?></label><br><span class="description"><?php esc_html_e( 'Uses your Site Icon (Settings > General) or restaurant logo as the app icon.', 'yatoon-menu-online-ordering' ); ?></span></p>
        <p><label><input type="checkbox" name="customer_language_switcher" value="1" <?php checked( yatoon_setting( 'customer_language_switcher', 1 ) ); ?>> <?php esc_html_e( 'Let customers switch menu language', 'yatoon-menu-online-ordering' ); ?></label></p>
        <p class="description"><?php esc_html_e( 'Choose and arrange the languages shown on the ordering page below.', 'yatoon-menu-online-ordering' ); ?></p>
        <div id="yatoon-language-settings">
        <?php yatoon_render_language_preferences(); ?>
        </div>
        <?php $bilingual_settings = yatoon_menu_bilingual_settings(); ?>
        <p id="yatoon-bilingual-setting"><label><input type="checkbox" name="bilingual_display" value="1" <?php checked( $bilingual_settings['enabled'] ); ?>> <?php esc_html_e( 'Show two menu languages together', 'yatoon-menu-online-ordering' ); ?></label></p>
        <div class="yatoon-form-grid">
        <label><?php esc_html_e( 'Primary menu language', 'yatoon-menu-online-ordering' ); ?><select name="bilingual_primary"><?php foreach ( $bilingual_settings['languages'] as $language_code => $language_label ) : ?><option value="<?php echo esc_attr( $language_code ); ?>" <?php selected( $bilingual_settings['primary'], $language_code ); ?>><?php echo esc_html( $language_label ); ?></option><?php endforeach; ?></select></label>
        <label><?php esc_html_e( 'Secondary menu language', 'yatoon-menu-online-ordering' ); ?><select name="bilingual_secondary"><?php foreach ( $bilingual_settings['languages'] as $language_code => $language_label ) : ?><option value="<?php echo esc_attr( $language_code ); ?>" <?php selected( $bilingual_settings['secondary'], $language_code ); ?>><?php echo esc_html( $language_label ); ?></option><?php endforeach; ?></select></label>
        </div>
        <p class="description"><?php esc_html_e( 'When enabled, dishes and categories show in the selected primary language and then the secondary language when a translation exists.', 'yatoon-menu-online-ordering' ); ?></p>
        <?php yatoon_datetime_style_field(); ?>
        <p><?php esc_html_e( 'Currency is independent of country. USD amounts use U.S. number formatting; other currencies follow the selected menu language. Pickup times follow the restaurant timezone.', 'yatoon-menu-online-ordering' ); ?> <a href="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>"><?php esc_html_e( 'Language, timezone & time format', 'yatoon-menu-online-ordering' ); ?></a></p>
        <p><?php esc_html_e( 'Restaurant names, dish text and custom email templates remain content maintained by the restaurant.', 'yatoon-menu-online-ordering' ); ?></p>
        </div>
        <button class="button button-primary"><?php esc_html_e( 'Save preferences', 'yatoon-menu-online-ordering' ); ?></button>
        </form>
        </div><?php
}

function yatoon_workflow_overview_page() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    global $wpdb;
    $waiting = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_menu_orders WHERE status='new'" );
    $attention = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_menu_orders WHERE status='payment_attention'" );
    $failed = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_notification_jobs WHERE state='failed' AND LEFT(channel,12)<>'reservation_'" );
    $bookings = function_exists( 'yatoon_reservations_pending_count' ) ? yatoon_reservations_pending_count() : 0;
    ?><div class="wrap yatoon-wrap yatoon-experience-admin"><h1><?php esc_html_e( 'Restaurant overview', 'yatoon-menu-online-ordering' ); ?></h1><div class="yatoon-overview-grid">
        <?php foreach ( array( array( $waiting, __( 'Orders awaiting acceptance', 'yatoon-menu-online-ordering' ), 'orders' ), array( $attention, __( 'Payments needing review', 'yatoon-menu-online-ordering' ), 'orders' ), array( $bookings, __( 'Reservations awaiting confirmation', 'yatoon-menu-online-ordering' ), 'reservations' ), array( $failed, __( 'Notifications needing attention', 'yatoon-menu-online-ordering' ), 'orders' ) ) as $card ) : ?><a class="yatoon-card" href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu-' . $card[2] ) ); ?>"><strong><?php echo (int) $card[0]; ?></strong><span><?php echo esc_html( $card[1] ); ?></span></a><?php endforeach; ?></div>
        <div class="yatoon-card">
        <h2><?php echo esc_html( (yatoon_service_paused() || yatoon_ordering_receiver_blocked()) ? __( 'Ordering paused', 'yatoon-menu-online-ordering' ) : __( 'Kitchen timing', 'yatoon-menu-online-ordering' ) ); ?></h2>
        <p><?php echo esc_html( sprintf( /* translators: %d: number of minutes. */ __( 'Current preparation estimate: %d minutes.', 'yatoon-menu-online-ordering' ), yatoon_service_prep_minutes() ) ); ?></p>
        <p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu-orders' ) ); ?>"><?php esc_html_e( 'Open orders', 'yatoon-menu-online-ordering' ); ?></a> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu-items' ) ); ?>"><?php esc_html_e( 'Manage menu', 'yatoon-menu-online-ordering' ); ?></a> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu-hours' ) ); ?>"><?php esc_html_e( 'Hours & availability', 'yatoon-menu-online-ordering' ); ?></a></p>
        </div>
        <?php if ( ! get_option( 'yatoon_menu_setup_completed' ) || ! yatoon_verified_test_order() ) { yatoon_admin_launch_panel(); } else { echo '<details class="yatoon-card"><summary>' . esc_html__( 'Setup & launch checklist', 'yatoon-menu-online-ordering' ) . '</summary>'; yatoon_admin_launch_panel(); echo '</details>'; } ?>
        <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu' ) ); ?>"><?php esc_html_e( 'All restaurant settings', 'yatoon-menu-online-ordering' ); ?></a></p>
        </div><?php
}

/** Load operational tools only on staff or plugin pages. */
function yatoon_workflow_assets( $admin = false ) {
    wp_enqueue_style( 'yatoon-workflow', YATOON_MENU_URL . 'assets/css/workflow.css', array(), filemtime( YATOON_MENU_PATH . 'assets/css/workflow.css' ) );
    wp_enqueue_script( 'yatoon-workflow', YATOON_MENU_URL . 'assets/js/workflow.js', array( 'jquery', 'wp-i18n', 'yatoon-restaurant-time' ), filemtime( YATOON_MENU_PATH . 'assets/js/workflow.js' ), true );
    wp_set_script_translations( 'yatoon-workflow', 'yatoon-menu-online-ordering', YATOON_MENU_PATH . 'languages' );
    wp_localize_script( 'yatoon-workflow', 'yatoonWorkflow', array( 'ajaxurl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'yatoon_admin_nonce' ), 'timezone' => wp_timezone_string(), 'now' => wp_date( 'Y-m-d\TH:i' ), 'admin' => $admin ) );
}
add_action( 'admin_enqueue_scripts', function () {
    $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection.
    if ( strpos( $page, 'yatoon-' ) !== 0 ) { return; }
    yatoon_workflow_assets( true );
    if ( in_array( $page, array( 'yatoon-menu-setup', 'yatoon-menu-checks' ), true ) ) { wp_enqueue_script( 'yatoon-local-qr', YATOON_MENU_URL . 'assets/js/qr-code.js', array(), '1.0.0', true ); }
} );
