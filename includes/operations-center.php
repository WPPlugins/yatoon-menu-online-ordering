<?php
/** Kitchen health, escalation and authenticated printer receipts. */
defined('ABSPATH') || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables; results are not cacheable.

add_action('admin_menu',function(){
    add_submenu_page('yatoon-menu',__('Operations & health','yatoon-menu-online-ordering'),__('Operations & health','yatoon-menu-online-ordering'),'manage_options','yatoon-menu-operations','yatoon_operations_page');
});

function yatoon_operations_page() {
    if (!current_user_can('manage_options')) { return; }
    if (isset($_POST['yatoon_save_operations'])) {
        check_admin_referer('yatoon_save_operations');
        update_option('yatoon_ops_enabled',isset($_POST['ops_enabled'])?1:0,false);
        update_option('yatoon_ops_minutes',max(2,min(60,absint($_POST['ops_minutes']??5))),false);
        update_option('yatoon_ops_email',sanitize_email(wp_unslash($_POST['ops_email']??'')),false);
        update_option('yatoon_ops_phone',sanitize_text_field(wp_unslash($_POST['ops_phone']??'')),false);
        echo '<div class="notice notice-success"><p>'.esc_html__('Settings saved.','yatoon-menu-online-ordering').'</p></div>';
    }
    echo '<div class="wrap"><h1>'.esc_html__('Operations & health','yatoon-menu-online-ordering').'</h1><form method="post">';
    wp_nonce_field('yatoon_save_operations');
    echo '<p><label><input type="checkbox" name="ops_enabled" value="1" '.checked(get_option('yatoon_ops_enabled',0),1,false).'> '.esc_html__('Escalate orders that have not been accepted and notifications that keep failing.','yatoon-menu-online-ordering').'</label></p>';
    echo '<p><label>'.esc_html__('Minutes before alert','yatoon-menu-online-ordering').' <input type="number" min="2" max="60" name="ops_minutes" value="'.esc_attr(get_option('yatoon_ops_minutes',5)).'"></label></p>';
    echo '<p><label>'.esc_html__('Alert email','yatoon-menu-online-ordering').' <input type="email" name="ops_email" value="'.esc_attr(get_option('yatoon_ops_email',yatoon_setting('restaurant_email',''))).'"></label> <label>'.esc_html__('Backup phone (SMS must be configured)','yatoon-menu-online-ordering').' <input name="ops_phone" value="'.esc_attr(get_option('yatoon_ops_phone','')).'"></label></p>';
    echo '<button name="yatoon_save_operations" value="1" class="button button-primary">'.esc_html__('Save settings','yatoon-menu-online-ordering').'</button></form>';
    $last=(int)get_option('yatoon_worker_last_seen',0);
    if ($last) {
        /* translators: %s: date and time of the last background worker run. */
        $last_run_text=sprintf(__('Last run: %s','yatoon-menu-online-ordering'),wp_date('Y-m-d H:i:s',$last));
    } else {
        $last_run_text=__('Not run yet.','yatoon-menu-online-ordering');
    }
    echo '<h2>'.esc_html__('Background worker','yatoon-menu-online-ordering').'</h2><p>'.esc_html($last_run_text).'</p>';
    if (!$last || time()-$last>300) { echo '<p role="alert">'.esc_html__('Background work is delayed. On low-traffic sites, ask your host to call WordPress cron every minute. Tasks remain saved and can resume.','yatoon-menu-online-ordering').'</p>'; }
    echo '<h2>'.esc_html__('Kitchen devices','yatoon-menu-online-ordering').'</h2><ul>';
    foreach ((array)get_option('yatoon_ops_devices',array()) as $device) {
        $age=time()-(int)($device['seen']??0);
        echo '<li>'.esc_html(($device['name']??'Kitchen').' · '.($age<90?__('Online','yatoon-menu-online-ordering'):__('No recent heartbeat','yatoon-menu-online-ordering')).' · '.wp_date('H:i:s',(int)$device['seen'])).'</li>';
    }
    echo '</ul><p>'.esc_html__('A heartbeat confirms that a staff page is connected; it does not confirm a person has accepted an order.','yatoon-menu-online-ordering').'</p>';
    global $wpdb;
    $jobs=$wpdb->get_results("SELECT id,job_type,state,attempts,last_error,updated_at FROM {$wpdb->prefix}yatoon_tasks ORDER BY id DESC LIMIT 60");
    echo '<h2>'.esc_html__('Recent background tasks','yatoon-menu-online-ordering').'</h2><table class="widefat"><thead><tr><th>'.esc_html__('Task','yatoon-menu-online-ordering').'</th><th>'.esc_html__('Status','yatoon-menu-online-ordering').'</th><th>'.esc_html__('Attempts','yatoon-menu-online-ordering').'</th><th>'.esc_html__('Details','yatoon-menu-online-ordering').'</th></tr></thead><tbody>';
    foreach ((array)$jobs as $job) {
        echo '<tr><td>'.esc_html($job->job_type).'</td><td>'.esc_html($job->state).'</td><td>'.(int)$job->attempts.'</td><td>'.esc_html($job->last_error);
        if ($job->state==='failed') { echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('yatoon_retry_task');echo '<input type="hidden" name="action" value="yatoon_retry_task"><input type="hidden" name="task_id" value="'.(int)$job->id.'"><button class="button">'.esc_html__('Retry','yatoon-menu-online-ordering').'</button></form>'; }
        echo '</td></tr>';
    }
    echo '</tbody></table><h2>'.esc_html__('Printing','yatoon-menu-online-ordering').'</h2><p>'.esc_html__('Sending a ticket only confirms service acceptance. A printer integration can confirm paper output by posting the job key and receipt token supplied in the ticket to the callback URL.','yatoon-menu-online-ordering').'</p></div>';
}

add_action('wp_ajax_yatoon_device_heartbeat',function(){
    check_ajax_referer('yatoon_admin_nonce','nonce');
    if (!yatoon_menu_can_manage_kitchen() && !yatoon_menu_can_manage_orders()) { wp_send_json_error(null,403); }
    $id=sanitize_key(wp_unslash($_POST['device_id']??''));
    if (!preg_match('/^[a-z0-9-]{16,80}$/',$id)) { wp_send_json_error(null,400); }
    $lock=yatoon_acquire_lock('ops_devices',10);if(is_wp_error($lock)){wp_send_json_error(null,409);}
    try {
        $devices=(array)get_option('yatoon_ops_devices',array());
        foreach ($devices as $key=>$device) { if (time()-(int)$device['seen']>DAY_IN_SECONDS) { unset($devices[$key]); } }
        $devices[hash('sha256',get_current_user_id().'|'.$id)]=array('name'=>sanitize_text_field(wp_unslash($_POST['device_name']??'Kitchen')),'seen'=>time(),'user'=>get_current_user_id());
        update_option('yatoon_ops_devices',array_slice($devices,-50,null,true),false);
    } finally { yatoon_release_lock($lock); }
    wp_send_json_success(array('server_time'=>time()));
});

add_action('yatoon_operations_tick',function(){
    if (!get_option('yatoon_ops_enabled',0)) { return; }
    global $wpdb;
    $cutoff=gmdate('Y-m-d H:i:s',time()-60*max(2,(int)get_option('yatoon_ops_minutes',5)));
    $orders=$wpdb->get_results($wpdb->prepare("SELECT id,pickup_slot FROM {$wpdb->prefix}yatoon_orders WHERE status='new' AND created_at<%s ORDER BY id DESC LIMIT 100",$cutoff));
    foreach ((array)$orders as $row) {
        if (stripos($row->pickup_slot,'ASAP')!==0) { try { $due=new DateTimeImmutable($row->pickup_slot,wp_timezone());if($due->getTimestamp()>time()+60*yatoon_service_prep_minutes()){continue;} }catch(Exception $e){continue;} }
        yatoon_task_enqueue('ops_alert',array('order_id'=>(int)$row->id,'reason'=>'unaccepted'),$row->id.'|unaccepted|'.floor(time()/900));
    }
    $ids=$wpdb->get_col("SELECT DISTINCT order_id FROM {$wpdb->prefix}yatoon_notification_jobs WHERE state='failed' AND LEFT(channel,12)<>'reservation_' ORDER BY order_id DESC LIMIT 50");
    foreach ((array)$ids as $id) { yatoon_task_enqueue('ops_alert',array('order_id'=>(int)$id,'reason'=>'notification'),$id.'|notification|'.floor(time()/1800)); }
});

add_filter('yatoon_task_handler',function($result,$type,$data){
    if ($type!=='ops_alert') { return $result; }
    if (!get_option('yatoon_ops_enabled',0)) { return true; }
    $order=yatoon_get_order(absint($data['order_id']??0));
    if (!$order || (in_array($data['reason'],array('unaccepted','notification'),true) && in_array($order->status,array('cancelled','done','payment_expired'),true)) || ($data['reason']==='unaccepted' && $order->status!=='new')) { return true; }
    /* translators: %s: order number. */
    $message=sprintf(__('Order #%s needs staff attention. Open the restaurant orders screen.','yatoon-menu-online-ordering'),$order->order_number);
    $email=sanitize_email(get_option('yatoon_ops_email',yatoon_setting('restaurant_email','')));
    $phone=(string)get_option('yatoon_ops_phone','');
    $emailed=$email?wp_mail($email,__('Restaurant order needs attention','yatoon-menu-online-ordering'),$message."\n".admin_url('admin.php?page=yatoon-menu-orders')):false;
    $sms=$phone && yatoon_menu_is_pro() && yatoon_setting('sms_enabled',0) ? yatoon_send_sms($phone,$message) : false;
    return $emailed || $sms ? true : new WP_Error('alert_failed',__('No alert channel accepted the message. Check email or SMS settings.','yatoon-menu-online-ordering'));
},10,3);

function yatoon_print_receipt_token($job_key) { return hash_hmac('sha256','print-receipt|'.$job_key,wp_salt('auth')); }
function yatoon_print_receipt($key) { return (array)get_option('yatoon_print_receipt_'.$key,array()); }
add_action('rest_api_init',function(){
    register_rest_route('yatoon/v1','/print-receipt',array(
        'methods'=>'POST',
        'permission_callback'=>function($request){$key=(string)$request->get_param('job_key');$token=(string)$request->get_param('receipt_token');return preg_match('/^[a-f0-9]{64}$/D',$key)&&hash_equals(yatoon_print_receipt_token($key),$token);},
        'callback'=>function($request){
            global $wpdb;
            $key=(string)$request->get_param('job_key');$status=(string)$request->get_param('status');
            if (!in_array($status,array('printed','failed'),true)) { return new WP_Error('receipt_status','Use printed or failed.',array('status'=>400)); }
            $job=$wpdb->get_row($wpdb->prepare("SELECT order_id FROM {$wpdb->prefix}yatoon_notification_jobs WHERE job_key=%s AND channel='cloud_print'",$key));
            if (!$job) { return new WP_Error('receipt_job','Unknown print job.',array('status'=>404)); }
            $lock=yatoon_acquire_lock('print_receipt|'.$key,10);if(is_wp_error($lock)){return new WP_Error('receipt_busy','Please retry the receipt.',array('status'=>409));}
            try{
                $old=yatoon_print_receipt($key);
                if(($old['state']??'')!=='printed'){
                    update_option('yatoon_print_receipt_'.$key,array('state'=>$status,'at'=>time(),'order_id'=>(int)$job->order_id),false);
                    if($status==='failed'){yatoon_task_enqueue('ops_alert',array('order_id'=>(int)$job->order_id,'reason'=>'print'),$key.'|print_failed');}
                }
            }finally{yatoon_release_lock($lock);}
            return array('accepted'=>true);
        }
    ));
});

function yatoon_operations_assets() {
    if (!is_user_logged_in() || (!yatoon_menu_can_manage_kitchen() && !yatoon_menu_can_manage_orders())) { return; }
    wp_enqueue_script('yatoon-operations',YATOON_MENU_URL.'assets/js/operations-center.js',array('jquery'),YATOON_MENU_VERSION,true);
    wp_localize_script('yatoon-operations','yatoonOps',array('url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('yatoon_admin_nonce')));
}
add_action('admin_enqueue_scripts',function($hook){if(strpos($hook,'yatoon')!==false){yatoon_operations_assets();}});
add_action('yatoon_menu_assets_enqueued','yatoon_operations_assets');
