<?php
/** Public withdrawal service, retained on downgrade; no subscription or sending engine. */
defined('ABSPATH') || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables; results are not cacheable.

function yatoon_menu_marketing_unsubscribe_request() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public email link; authenticated by the HMAC token validated below.
    if (!isset($_GET['yatoon_menu_unsub'])) { return; }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Authenticated by the HMAC token validated below.
    $token=sanitize_text_field(wp_unslash($_GET['yatoon_menu_unsub']));
    $key=(string)get_option('yatoon_menu_marketing_key','');
    $parts=strlen($token)<=140 ? explode('.',$token) : array();
    $valid=count($parts)===3 && in_array($parts[0],array('email','sms'),true) && preg_match('/^[a-f0-9]{64}$/D',$parts[1]) && strlen($key)>=32 && hash_equals(hash_hmac('sha256',$parts[0].'.'.$parts[1],$key),$parts[2]);
    nocache_headers(); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex, nofollow');
    if (!$valid) { wp_die(esc_html__('This unsubscribe link is invalid.','yatoon-menu-online-ordering'),'',array('response'=>400)); }
    $request_method=isset($_SERVER['REQUEST_METHOD'])?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):'GET';
    if ($request_method==='POST') {
        global $wpdb;
        // Existing Pro storage only. This endpoint does not install tables or create keys.
        $saved=$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}yatoon_menu_marketing_prefs (channel,identifier_hash,status,source,policy_version,order_id,updated_at) VALUES (%s,%s,'optout','unsubscribe_link','3.4.1',0,%s)
            ON DUPLICATE KEY UPDATE status='optout',source='unsubscribe_link',order_id=0,updated_at=GREATEST(updated_at,VALUES(updated_at))",$parts[0],$parts[1],gmdate('Y-m-d H:i:s')));
        if ($saved===false) { wp_die(esc_html__('Could not save your preference. Please try again.','yatoon-menu-online-ordering'),'',array('response'=>503)); }
        wp_die(esc_html__('You have unsubscribed from restaurant offers on this channel. Order updates are unaffected.','yatoon-menu-online-ordering'),esc_html__('Unsubscribed','yatoon-menu-online-ordering'),array('response'=>200));
    }
    $action=add_query_arg('yatoon_menu_unsub',$token,home_url('/'));
    wp_die('<form method="post" action="'.esc_url($action).'"><p>'.esc_html__('Unsubscribe from restaurant offers? Order updates are unaffected.','yatoon-menu-online-ordering').'</p><button type="submit">'.esc_html__('Unsubscribe','yatoon-menu-online-ordering').'</button></form>',esc_html__('Marketing preferences','yatoon-menu-online-ordering'),array('response'=>200));
}
add_action('init','yatoon_menu_marketing_unsubscribe_request',1);
