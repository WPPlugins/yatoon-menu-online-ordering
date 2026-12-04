<?php
/** Durable, retryable work for translations and integrations. */
defined('ABSPATH') || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables; results are not cacheable.

function yatoon_platform_install() {
    if (get_option('yatoon_platform_schema') === '350-1') { return; }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}yatoon_tasks (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        job_key VARCHAR(64) NOT NULL,
        job_type VARCHAR(40) NOT NULL,
        payload LONGTEXT NOT NULL,
        state VARCHAR(20) NOT NULL DEFAULT 'pending',
        attempts INT NOT NULL DEFAULT 0,
        available_at DATETIME NOT NULL,
        lease_until DATETIME NULL,
        last_error TEXT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY job_key (job_key),
        KEY runnable (state,available_at),
        KEY job_type (job_type)
    ) ENGINE=InnoDB {$charset};");
    yatoon_confirm_schema('yatoon_platform_schema',array('tasks'));
}
add_action('init', 'yatoon_platform_install', 6);
add_filter('cron_schedules', function($schedules) {
    $schedules['yatoon_minute'] = array('interval'=>60,'display'=>'Every minute (Yatoon)');
    return $schedules;
});
add_action('init', function() {
    if (!wp_next_scheduled('yatoon_task_tick')) { wp_schedule_event(time()+20, 'yatoon_minute', 'yatoon_task_tick'); }
}, 9);

function yatoon_task_enqueue($type, $payload, $identity, $delay = 0) {
    global $wpdb;
    $now = gmdate('Y-m-d H:i:s');
    $key = hash('sha256', $type . '|' . $identity);
    $ok = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->prefix}yatoon_tasks (job_key,job_type,payload,state,available_at,created_at,updated_at) VALUES (%s,%s,%s,'pending',%s,%s,%s)", $key, sanitize_key($type), wp_json_encode($payload), gmdate('Y-m-d H:i:s',time()+max(0,(int)$delay)), $now, $now));
    if ($ok === false) { return new WP_Error('queue_save', __('Could not save the background task.', 'yatoon-menu-online-ordering')); }
    // These jobs reconcile current state. A later edit can return to an earlier state.
    // Alert/followup identities remain one-shot so repeated scans never resend them.
    if($ok===0 && in_array($type,array('translate_item','loyalty_sync','pos_export','webhook_out'),true)){
        $retryable_state = 'webhook_out' === $type ? 'failed' : 'done';
        $requeued = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}yatoon_tasks SET state='pending',payload=%s,attempts=0,last_error='',available_at=%s,updated_at=%s WHERE job_key=%s AND state IN ('done',%s)",
            wp_json_encode($payload), gmdate('Y-m-d H:i:s',time()+max(0,(int)$delay)), $now, $key, $retryable_state
        ));
        if($requeued===false){return new WP_Error('queue_save',__('Could not save the background task.','yatoon-menu-online-ordering'));}
    }
    if (!wp_next_scheduled('yatoon_task_wakeup')) { wp_schedule_single_event(time()+2, 'yatoon_task_wakeup'); }
    return $key;
}

/** Coordinate Webhook work on a single order or reservation with privacy erasure. */
function yatoon_webhook_record_lock( $kind, $id, $operation ) {
    return yatoon_acquire_lock( 'webhook_record|' . $kind . '|' . (int) $id . '|' . $operation );
}

function yatoon_task_retry($id) {
    global $wpdb;
    $ok = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}yatoon_tasks SET state='pending',attempts=0,last_error='',available_at=%s,updated_at=%s WHERE id=%d AND state='failed'", gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'), $id));
    if ($ok && !wp_next_scheduled('yatoon_task_wakeup')) { wp_schedule_single_event(time()+1,'yatoon_task_wakeup'); }
    return (bool)$ok;
}

function yatoon_task_run($budget = 22) {
    global $wpdb;
    $lock = yatoon_acquire_lock('background_worker', 180);
    if (is_wp_error($lock)) { return; }
    $start = microtime(true);
    update_option('yatoon_worker_last_seen',time(),false);
    try {
        while (microtime(true)-$start < $budget) {
            $now = gmdate('Y-m-d H:i:s');
            $job = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}yatoon_tasks WHERE (state='pending' AND available_at<=%s) OR (state='processing' AND lease_until<%s) ORDER BY id LIMIT 1",$now,$now));
            if (!$job) { break; }
            $claimed = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}yatoon_tasks SET state='processing',lease_until=%s,attempts=attempts+1,updated_at=%s WHERE id=%d AND ((state='pending' AND available_at<=%s) OR (state='processing' AND lease_until<%s))",gmdate('Y-m-d H:i:s',time()+180),$now,$job->id,$now,$now));
            if ($claimed !== 1) { continue; }
            try {
                $data = json_decode($job->payload,true);
                $result = apply_filters('yatoon_task_handler', new WP_Error('unknown_task',__( 'No task handler registered.', 'yatoon-menu-online-ordering' )), $job->job_type, is_array($data)?$data:array(), $job);
            } catch (Throwable $e) {
                $result = new WP_Error('worker_error', __( 'Task interrupted; it can be retried.', 'yatoon-menu-online-ordering' ));
            }
            $attempt = (int)$job->attempts+1;
            $failed = is_wp_error($result);
            $state = !$failed ? 'done' : ($attempt>=5 ? 'failed' : 'pending');
            $delay = min(3600, 30 * pow(2,$attempt));
            if ($failed && $result->get_error_code()==='quota') { $delay=max(60,$delay); }
            $wpdb->update($wpdb->prefix.'yatoon_tasks',array('state'=>$state,'lease_until'=>null,'last_error'=>$failed?yatoon_utf8_substr($result->get_error_message(),0,1000):'','available_at'=>gmdate('Y-m-d H:i:s',time()+$delay),'updated_at'=>gmdate('Y-m-d H:i:s')),array('id'=>$job->id));
        }
    } finally { yatoon_release_lock($lock); }
}
function yatoon_utf8_substr($text,$start,$length) { return function_exists('mb_substr')?mb_substr($text,$start,$length,'UTF-8'):substr($text,$start,$length); }
/**
 * Remove finished tasks so the table does not grow forever. Webhook deliveries carry customer details,
 * so they go after a day; other finished tasks after 90 days; failed ones after 30 (webhooks) or 90 days.
 */
function yatoon_task_purge() {
    global $wpdb;
    $ago = static function ($days) { return gmdate('Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS); };
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}yatoon_tasks WHERE state='done' AND job_type='webhook_out' AND updated_at<%s LIMIT 2000", $ago(1)));
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}yatoon_tasks WHERE state='failed' AND job_type='webhook_out' AND updated_at<%s LIMIT 2000", $ago(30)));
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}yatoon_tasks WHERE state IN ('done','failed') AND updated_at<%s LIMIT 2000", $ago(90)));
    update_option('yatoon_worker_last_purge', time(), false);
}
add_action('yatoon_task_wakeup','yatoon_task_run');
add_action('yatoon_task_tick',function(){
    yatoon_task_run();
    if ((int) get_option('yatoon_worker_last_purge', 0) < time() - DAY_IN_SECONDS) { yatoon_task_purge(); }
    do_action('yatoon_operations_tick');
});

add_action('wp_ajax_yatoon_task_status',function(){
    check_ajax_referer('yatoon_admin_nonce','nonce');
    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_menu')) { wp_send_json_error(array('message'=>__('Unauthorized.','yatoon-menu-online-ordering')),403); }
    global $wpdb;
    $rows=$wpdb->get_results("SELECT id,job_type,state,attempts,last_error,updated_at FROM {$wpdb->prefix}yatoon_tasks ORDER BY id DESC LIMIT 100",ARRAY_A);
    $counts=$wpdb->get_results("SELECT state,COUNT(*) AS total FROM {$wpdb->prefix}yatoon_tasks GROUP BY state",ARRAY_A);
    wp_send_json_success(array('tasks'=>$rows,'counts'=>$counts,'last_worker'=>(int)get_option('yatoon_worker_last_seen',0)));
});

add_action('admin_post_yatoon_retry_task',function(){
    if (!current_user_can('manage_options')) { wp_die(esc_html__('Unauthorized.','yatoon-menu-online-ordering')); }
    check_admin_referer('yatoon_retry_task');
    yatoon_task_retry(absint($_POST['task_id']??0));
    wp_safe_redirect(admin_url('admin.php?page=yatoon-menu-operations')); exit;
});

function yatoon_confirm_schema($option,$tables){
    global $wpdb;foreach($tables as $suffix){$table=$wpdb->prefix.'yatoon_'.$suffix;if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table){return false;}}
    update_option($option,'350-1',false);return true;
}
