<?php
/**
 * Restaurant ordering experience and administration.
 *
 * @package Yatoon_Menu
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom plugin tables need fresh availability reads and transaction-protected writes.
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/kitchen-capacity.php';
require_once __DIR__ . '/kitchen-operations.php';

/**
 * Get the current restaurant-local time.
 *
 * @return mixed Validated result.
 */
function yatoon_service_now() {
	return new DateTimeImmutable( 'now', wp_timezone() );
}

/**
 * Check an indefinite or expiring operational pause.
 *
 * @return mixed Validated result.
 */
function yatoon_service_paused() {
	$until = (int) yatoon_setting( 'pause_until', 0 );
	return (bool) yatoon_setting( 'ordering_paused', 0 ) && ( ! $until || $until > time() );
}

/**
 * Validate a wall-clock time.
 *
 * @param mixed $value value value.
 * @return mixed Validated result.
 */
function yatoon_service_time_valid( $value ) {
	return is_string( $value ) && preg_match( '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $value );
}

/**
 * Build the service intervals starting on a calendar day.
 *
 * @param string $date date value.
 * @return mixed Validated result.
 */
function yatoon_service_day_windows( $date ) {
	$day = new DateTimeImmutable( $date . ' 00:00:00', wp_timezone() );
	if ( yatoon_closed_message_on_date( $date ) !== '' ) {
		return array(); }
	$weekly = get_option( 'yatoon_menu_weekly_hours', null );
	if ( is_array( $weekly ) && get_option( 'yatoon_menu_weekly_hours_enabled', true ) ) {
		$ranges = $weekly[ (int) $day->format( 'N' ) ] ?? array();
	} else {
		$start  = yatoon_setting( 'ordering_start_time', '' );
		$end    = yatoon_setting( 'ordering_end_time', '' );
		$ranges = ( $start && $end ) ? array( array( $start, $end ) ) : array( array( '00:00', '00:00' ) );
	}
	$windows = array();
	foreach ( array_slice( (array) $ranges, 0, 2 ) as $range ) {
		if ( ! is_array( $range ) || count( $range ) < 2 || ! yatoon_service_time_valid( $range[0] ) || ! yatoon_service_time_valid( $range[1] ) ) {
			continue; }
		$from = new DateTimeImmutable( $date . ' ' . $range[0], wp_timezone() );
		$to   = new DateTimeImmutable( $date . ' ' . $range[1], wp_timezone() );
		if ( $to <= $from ) {
			$to = $to->modify( '+1 day' ); }
		$windows[] = array( $from, $to );
	}
	return $windows;
}

/**
 * Check pickup hours including overnight intervals.
 *
 * @param DateTimeImmutable $at at value.
 * @return mixed Validated result.
 */
function yatoon_service_open_at( $at ) {
	if ( yatoon_closed_message_on_date( $at->format( 'Y-m-d' ) ) !== '' ) {
		return false; }
	$windows = array_merge( yatoon_service_day_windows( $at->modify( '-1 day' )->format( 'Y-m-d' ) ), yatoon_service_day_windows( $at->format( 'Y-m-d' ) ) );
	foreach ( $windows as $window ) {
		if ( $at >= $window[0] && $at < $window[1] ) {
			return true; }
	}
	return false;
}

/**
 * Estimate parallel or explicitly configured per-item preparation.
 *
 * @param array $items items value.
 * @return mixed Validated result.
 */
/** The optional daily online window is independent of weekly pickup hours. */
function yatoon_service_accepting_at( $at ) {
    if ( yatoon_service_paused() || !(int)yatoon_setting('ordering_enabled',0) ) { return false; }
    if ( (int)yatoon_setting('acceptance_hours_enabled',0) ) {
        $from=(string)yatoon_setting('acceptance_start',''); $to=(string)yatoon_setting('acceptance_end',''); $time=$at->format('H:i');
        if (!yatoon_service_time_valid($from)||!yatoon_service_time_valid($to)) { return false; }
        if ($from!==$to && !($from<$to ? $time>=$from&&$time<$to : $time>=$from||$time<$to)) { return false; }
    }
    return yatoon_service_open_at($at);
}

/** Display authoritative restaurant-local hours without replacing holiday closures with a free-text label. */
function yatoon_service_hours_label($at = null) {
    $at = $at ?? yatoon_service_now();
    $date = $at->format('Y-m-d');
    if (yatoon_closed_message_on_date($date) !== '') { return ''; }
    $midnight = $at->setTime(0, 0, 0);
    $windows = array_merge(yatoon_service_day_windows($at->modify('-1 day')->format('Y-m-d')), yatoon_service_day_windows($date));
    $time_format = (string) get_option('time_format', 'g:i a');
    // Compact 12-hour style for the header (11AM, 11:30AM); sites using a 24-hour time format keep their own format.
    $compact_time = static function ($moment) use ($time_format) {
        $timestamp = $moment->getTimestamp();
        if (preg_match('/[GH]/', $time_format)) { return wp_date($time_format, $timestamp, wp_timezone()); }
        return wp_date('00' === wp_date('i', $timestamp, wp_timezone()) ? 'gA' : 'g:iA', $timestamp, wp_timezone());
    };
    $format = static function ($from, $to) use ($compact_time) {
        if ($from->diff($to)->days >= 1) { return __('24 hours', 'yatoon-menu-online-ordering'); }
        $range = $compact_time($from) . '–' . $compact_time($to);
        if ($from->format('Y-m-d') !== $to->format('Y-m-d')) { $range .= ' ' . __('(next day)', 'yatoon-menu-online-ordering'); }
        return $range;
    };
    $ranges = array();
    foreach ($windows as $window) {
        if ($window[1] <= $midnight) { continue; }
        $from = $window[0] < $midnight ? $midnight : $window[0];
        $ranges[] = $format($from, $window[1]);
    }
    if (!$ranges) { return ''; }
    $label = sprintf(/* translators: %s: list of opening-hour ranges. */ __('Ordering hours: %s', 'yatoon-menu-online-ordering'), implode(', ', array_unique($ranges)));
    if ((int) yatoon_setting('acceptance_hours_enabled', 0)) {
        $from = (string) yatoon_setting('acceptance_start', '');
        $to = (string) yatoon_setting('acceptance_end', '');
        if (yatoon_service_time_valid($from) && yatoon_service_time_valid($to)) {
            $start = new DateTimeImmutable($date . ' ' . $from, wp_timezone());
            $end = new DateTimeImmutable($date . ' ' . $to, wp_timezone());
            if ($end <= $start) { $end = $end->modify('+1 day'); }
            $label = sprintf(/* translators: %s: list of order-taking hours. */ __('Ordering hours: %s', 'yatoon-menu-online-ordering'), $format($start, $end)); // Daily online-order window replaces the pickup hours when set.
        }
    }
    return $label;
}

function yatoon_service_prep_minutes( $items = array() ) {
	$base = max( 5, min( 480, (int) yatoon_setting( 'prep_time_minutes', 20 ) ) );
	// Preserve explicitly configured extras; new installations cook dishes in parallel by default.
	$per_item  = get_option( 'yatoon_menu_prep_model', 'parallel' ) === 'per_item';
	$different = $per_item ? max( 0, min( 120, (int) yatoon_setting( 'prep_extra_unique_minutes', 0 ) ) ) : 0;
	$same      = $per_item ? max( 0, min( 120, (int) yatoon_setting( 'prep_extra_same_minutes', 0 ) ) ) : 0;
	$unique    = 0;
	$quantity  = 0;
	foreach ( (array) $items as $item ) {
		$qty = max( 0, (int) ( $item['qty'] ?? 0 ) );
		if ( $qty ) {
			++$unique;
			$quantity += $qty; }
	}
	return min( 480, $base + max( 0, $unique - 1 ) * $different + max( 0, $quantity - $unique ) * $same + yatoon_kitchen_busy_minutes() );
}

/**
 * Round a preparation finish time onto the pickup grid.
 *
 * @param DateTimeImmutable $at at value.
 * @return mixed Validated result.
 */
function yatoon_service_grid( $at ) {
	$interval = max( 5, min( 120, (int) yatoon_setting( 'schedule_interval_minutes', 15 ) ) );
	$seconds  = (int) $at->format( 's' );
	$at       = $at->setTime( (int) $at->format( 'H' ), (int) $at->format( 'i' ), 0 );
	if ( $seconds ) {
		$at = $at->modify( '+1 minute' ); }
	for ( $i = 0; $i <= 180; $i++, $at = $at->modify( '+1 minute' ) ) {
		if ( 0 === ( (int) $at->format( 'H' ) * 60 + (int) $at->format( 'i' ) ) % $interval ) {
			return $at; }
	}
	return $at;
}

/**
 * Count active orders in canonical pickup windows.
 *
 * @param int $exclude_order_id exclude order id value.
 * @return mixed Validated result.
 */
function yatoon_service_capacity_counts( $exclude_order_id = 0 ) {
	global $wpdb;
	$from=yatoon_service_now()->modify('-1 day')->format('Y-m-d');$to=yatoon_service_now()->modify('+33 days')->format('Y-m-d');
    $rows=$wpdb->get_results($wpdb->prepare("SELECT id,pickup_slot,created_at FROM {$wpdb->prefix}yatoon_orders WHERE id<>%d AND status IN ('new','preparing','ready','awaiting_payment') AND ((pickup_slot>=%s AND pickup_slot<%s) OR (pickup_slot LIKE %s AND created_at>=%s))",$exclude_order_id,$from,$to,$wpdb->esc_like('ASAP').'%',gmdate('Y-m-d H:i:s',time()-2*DAY_IN_SECONDS)));
	$counts = array();
	foreach ( (array) $rows as $row ) {
		$key = (string) $row->pickup_slot;
		if ( stripos( $key, 'ASAP' ) === 0 ) {
			$minutes = preg_match( '/~([0-9]+)/', $key, $m ) ? (int) $m[1] : 20;
			try {
				$at  = ( new DateTimeImmutable( $row->created_at, new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->modify( '+' . $minutes . ' minutes' );
				$key = yatoon_service_grid( $at )->format( 'Y-m-d H:i' ); } catch ( Exception $e ) {
				continue; }
		} else {
			try {
				$key = ( new DateTimeImmutable( $key, wp_timezone() ) )->format( 'Y-m-d H:i' ); } catch ( Exception $e ) {
				continue; }
		}
		$counts[ $key ] = ( $counts[ $key ] ?? 0 ) + 1;
	}
	return $counts;
}

/**
 * Check remaining capacity, optionally crediting one owned hold.
 *
 * @param string     $slot slot value.
 * @param int        $exclude_order_id exclude order id value.
 * @param array|null $counts counts value.
 * @return mixed Validated result.
 */
function yatoon_service_has_capacity( $slot, $exclude_order_id = 0, $counts = null ) {
	$limit = max( 0, (int) yatoon_setting( 'max_orders_per_slot', 0 ) );
	if ( ! $limit ) {
		return true; }
	if ( stripos( $slot, 'ASAP' ) === 0 ) {
		$slot = yatoon_service_grid( yatoon_service_now()->modify( '+' . yatoon_service_prep_minutes() . ' minutes' ) )->format( 'Y-m-d H:i' ); }
	if ( null === $counts ) {
		$counts = yatoon_service_capacity_counts( $exclude_order_id ); }
	return ( $counts[ $slot ] ?? 0 ) < $limit;
}

/** Return the exclusive restaurant-local end of the selectable pickup dates. */
function yatoon_service_pickup_deadline( $now ) {
    $days = (int) yatoon_setting( 'allow_scheduled_orders', 0 ) ? max( 1, min( 31, (int) yatoon_setting( 'schedule_max_days', 7 ) ) ) : 0;
    return $now->setTime( 0, 0, 0 )->modify( '+' . ( $days + 1 ) . ' days' );
}

/** Label today in the restaurant timezone and other days in month/day/year format. */
function yatoon_service_pickup_date_label( $date, $now ) {
    if ( $date === $now->format( 'Y-m-d' ) ) {
        return __( 'Today', 'yatoon-menu-online-ordering' );
    }
    $day = new DateTimeImmutable( $date . ' 12:00:00', wp_timezone() );
    return wp_date( get_option( 'date_format', 'M j, Y' ), $day->getTimestamp(), wp_timezone() );
}

/**
 * Validate an ASAP or scheduled order and return its canonical local slot.
 *
 * @param string $slot slot value.
 * @param array  $items items value.
 * @param int    $exclude_order_id Existing owned order ID.
 * @param string $held_slot Existing owned pickup slot.
 * @return mixed Validated result.
 */
function yatoon_service_normalize_slot( $slot, $items = array(), $exclude_order_id = 0, $held_slot = '' ) {
	$now = yatoon_service_now();
    $receiver_error=function_exists('yatoon_ordering_receiver_error')?yatoon_ordering_receiver_error($exclude_order_id):null;
    if (is_wp_error($receiver_error)) { return $receiver_error; }
	if ( ! (int) yatoon_setting( 'ordering_enabled', 0 ) || yatoon_service_paused() ) {
		return new WP_Error( 'ordering_paused', yatoon_ordering_closed_message() ); }
	if (yatoon_kitchen_enabled()) { return yatoon_kitchen_normalize_slot($slot, $items, $exclude_order_id, $held_slot); }
	$asap = '' === $slot || strtoupper( trim( $slot ) ) === 'ASAP';
	if ( $asap && '' !== $held_slot && $exclude_order_id ) {
		// A visitor's existing pending payment keeps its original slot across retry boundaries.
		if ( stripos( $held_slot, 'ASAP' ) === 0 ) {
			return $held_slot; }
		$slot = $held_slot;
		$asap = false;
	}
	if ( $asap ) {
		if ( ! yatoon_service_accepting_at( $now ) ) {
			return new WP_Error( 'outside_hours', __( 'The restaurant is closed now. Choose an available scheduled time.', 'yatoon-menu-online-ordering' ) ); }
		$requested = yatoon_service_grid( $now->modify( '+' . yatoon_service_prep_minutes( $items ) . ' minutes' ) );
	} else {
        if (!$exclude_order_id && !yatoon_service_accepting_at($now) && !(int)yatoon_setting('schedule_when_closed',1)) { return new WP_Error('outside_ordering_hours', __('Advance ordering outside the online order window is disabled. Please come back during ordering hours.','yatoon-menu-online-ordering')); }
		$value     = str_replace( 'T', ' ', trim( $slot ) );
		$requested = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value, wp_timezone() );
		if ( ! $requested || $requested->format( 'Y-m-d H:i' ) !== $value ) {
			return new WP_Error( 'invalid_time', __( 'Choose a valid restaurant pickup time.', 'yatoon-menu-online-ordering' ) ); }
		if ( ! ( $exclude_order_id && $held_slot === $requested->format( 'Y-m-d H:i' ) ) && $requested < $now->modify( '+' . yatoon_service_prep_minutes( $items ) . ' minutes' ) ) {
			return new WP_Error( 'too_soon', __( 'That time is too soon. Choose a later available time.', 'yatoon-menu-online-ordering' ) ); }
		$interval = max( 5, min( 120, (int) yatoon_setting( 'schedule_interval_minutes', 15 ) ) );
		if ( 0 !== ( (int) $requested->format( 'H' ) * 60 + (int) $requested->format( 'i' ) ) % $interval ) {
			return new WP_Error( 'invalid_interval', __( 'Choose one of the available pickup times.', 'yatoon-menu-online-ordering' ) ); }
	}
    // Only the exact pickup window of an owned pending payment may survive a settings change.
    $reserved = $exclude_order_id && $held_slot && $requested->format( 'Y-m-d H:i' ) === $held_slot;
    if ( ! $reserved && $requested >= yatoon_service_pickup_deadline( $now ) ) {
        return new WP_Error( 'too_far', (int) yatoon_setting( 'allow_scheduled_orders', 0 )
            ? __( 'That date is outside the scheduling window.', 'yatoon-menu-online-ordering' )
            : __( 'Only pickup today is available. Choose a time today.', 'yatoon-menu-online-ordering' ) );
    }
	if ( ! yatoon_service_open_at( $requested ) ) {
		return new WP_Error( 'outside_hours', __( 'That time is outside restaurant pickup hours.', 'yatoon-menu-online-ordering' ) ); }
	$key = $requested->format( 'Y-m-d H:i' );
	if ( ! yatoon_service_has_capacity( $key, $exclude_order_id ) ) {
		return new WP_Error( 'slot_full', __( 'That pickup window is full. Choose another time.', 'yatoon-menu-online-ordering' ) ); }
	return $key;
}

/**
 * Return currently selectable public pickup times.
 *
 * @param array  $items items value.
 * @param int    $exclude_order_id Existing owned order ID.
 * @param string $held_slot Existing owned pickup slot.
 * @return mixed Validated result.
 */
/** Format the next pickup in the selected customer locale while keeping the restaurant timezone. */
function yatoon_customer_format_pickup_datetime( $timestamp ) {
    $locale = function_exists( 'yatoon_customer_effective_language' ) ? yatoon_customer_effective_language() : '';
    $date_formats = array(
        'en_GB' => 'd/m/Y',
        'zh_CN' => 'Y年n月j日',
        'zh_TW' => 'Y年n月j日',
        'es_MX' => 'd/m/Y',
        'es_ES' => 'd/m/Y',
        'fr_FR' => 'd/m/Y',
        'de_DE' => 'd.m.Y',
    );
    $date_format = isset( $date_formats[ $locale ] ) ? $date_formats[ $locale ] : get_option( 'date_format', 'M j, Y' );
    if ( wp_date('Y-m-d',(int)$timestamp,wp_timezone()) === yatoon_service_now()->format('Y-m-d') ) { return __('Today','yatoon-menu-online-ordering') . ', ' . wp_date(get_option('time_format','g:i a'),(int)$timestamp,wp_timezone()); }
    return wp_date( $date_format . ', ' . get_option( 'time_format', 'g:i a' ), (int) $timestamp, wp_timezone() );
}

function yatoon_service_availability( $items = array(), $exclude_order_id = 0, $held_slot = '' ) {
    $now=yatoon_service_now();
    $receiver_blocked=function_exists('yatoon_ordering_receiver_error') && is_wp_error(yatoon_ordering_receiver_error($exclude_order_id));
    $enabled=(int)yatoon_setting('ordering_enabled',0)&&!yatoon_service_paused()&&!$receiver_blocked;
    $asap=$enabled?yatoon_service_normalize_slot('ASAP',$items,$exclude_order_id,$held_slot):new WP_Error('closed',__('Ordering is paused.','yatoon-menu-online-ordering'));
    $today=$now->format('Y-m-d');
    $dates=array($today=>array('value'=>$today,'label'=>yatoon_service_pickup_date_label($today,$now),'times'=>array()));$first=null;
    if(yatoon_kitchen_enabled()) {
        $available = $enabled && (yatoon_service_accepting_at($now) || (int)yatoon_setting('schedule_when_closed',1) || $held_slot) ? yatoon_kitchen_available_slots($items,$exclude_order_id,$held_slot) : array();
        if (is_wp_error($available)) { $available = array(); }
        foreach ($available as $key) {
            $at = new DateTimeImmutable($key,wp_timezone()); $date = $at->format('Y-m-d');
            if (!isset($dates[$date])) { $dates[$date]=array('value'=>$date,'label'=>yatoon_service_pickup_date_label($date,$now),'times'=>array()); }
            $dates[$date]['times'][$key]=array('value'=>str_replace(' ','T',$key),'label'=>wp_date(get_option('time_format','g:i a'),$at->getTimestamp(),wp_timezone()));
            if (null===$first || $at<$first) { $first=$at; }
        }
    } elseif($enabled&&(yatoon_service_accepting_at($now)||(int)yatoon_setting('schedule_when_closed',1)||$held_slot)){
        $counts=(int)yatoon_setting('max_orders_per_slot',0)?yatoon_service_capacity_counts($exclude_order_id):array();
        $minimum=yatoon_service_grid($now->modify('+'.yatoon_service_prep_minutes($items).' minutes'));
        $maximum=yatoon_service_pickup_deadline($now)->modify('-1 second');
        $interval=max(5,min(120,(int)yatoon_setting('schedule_interval_minutes',15)));
        $closed=yatoon_parse_closed_dates();
        $day=$now->setTime(0,0)->modify('-1 day');
        // Build each service interval once; never re-parse weekly hours for every minute.
        for($d=0;$d<34&&$day<=$maximum;$d++,$day=$day->modify('+1 day')){
            foreach(yatoon_service_day_windows($day->format('Y-m-d')) as $window){
                $begin=max($window[0]->getTimestamp(),$minimum->getTimestamp());$finish=min($window[1]->getTimestamp()-1,$maximum->getTimestamp());
                for($stamp=$begin;$stamp<=$finish;$stamp+=60){
                    $at=$now->setTimestamp($stamp);$date=$at->format('Y-m-d');
                    if(array_key_exists($date,$closed)||((int)$at->format('H')*60+(int)$at->format('i'))%$interval){continue;}
                    $key=$at->format('Y-m-d H:i');
                    if(!yatoon_service_has_capacity($key,0,$counts)||isset($dates[$date]['times'][$key])){continue;}
                    if(!isset($dates[$date])){if(count($dates)>=32){break 3;}$dates[$date]=array('value'=>$date,'label'=>yatoon_service_pickup_date_label($date,$now),'times'=>array());}
                    $dates[$date]['times'][$key]=array('value'=>str_replace(' ','T',$key),'label'=>wp_date(get_option('time_format','g:i a'),$stamp,wp_timezone()));
                    if(null===$first||$at<$first){$first=$at;}
                }
            }
        }
    }
	if ( $held_slot && $exclude_order_id && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/D', $held_slot ) ) {
		$held_at = new DateTimeImmutable( $held_slot, wp_timezone() );
		if ( $held_at > $now && yatoon_service_open_at( $held_at ) ) {
			$day = $held_at->format( 'Y-m-d' );
			if ( ! isset( $dates[ $day ] ) ) {
				$dates[ $day ] = array(
					'value' => $day,
					'label' => yatoon_service_pickup_date_label( $day, $now ),
					'times' => array(),
				);}
			$dates[ $day ]['times'][ $held_slot ] = array(
				'value' => str_replace( ' ', 'T', $held_slot ),
				'label' => wp_date( get_option( 'time_format', 'g:i a' ), $held_at->getTimestamp(), wp_timezone() ) . ' (reserved for you)',
			);
			ksort( $dates[ $day ]['times'] );
			ksort( $dates );
		}
	}

    ksort($dates);
    foreach($dates as &$date){ksort($date['times']);$date['times']=array_values($date['times']);}unset($date);
    $pause_until=(int)yatoon_setting('pause_until',0);
    $message=!$enabled?($pause_until>time()?sprintf(/* translators: %s: time when ordering resumes. */ __('Ordering paused until %s','yatoon-menu-online-ordering'),wp_date(get_option('time_format','g:i a'),$pause_until,wp_timezone())):__('Online ordering is temporarily paused.','yatoon-menu-online-ordering')):(!is_wp_error($asap)?__('Accepting orders','yatoon-menu-online-ordering'):($first?sprintf(/* translators: %s: next available pickup time. */ __('Next pickup: %s','yatoon-menu-online-ordering'),yatoon_customer_format_pickup_datetime($first->getTimestamp())):__('No pickup times available','yatoon-menu-online-ordering')));
    // Omit the redundant Today prefix only in the narrow header; retain dates for future pickups.
    $message_compact = $message;
    if (is_wp_error($asap) && $first && $first->format('Y-m-d') === $today) {
        $message_compact = sprintf(/* translators: %s: next available pickup time. */ __('Next pickup: %s','yatoon-menu-online-ordering'),wp_date(get_option('time_format','g:i a'),$first->getTimestamp(),wp_timezone()));
    }
    return array('paused'=>yatoon_service_paused()||$receiver_blocked,'asap'=>!is_wp_error($asap),'asap_time'=>is_wp_error($asap)?'':$asap,'message'=>$message,'message_compact'=>$message_compact,'no_pickup_times'=>$enabled && is_wp_error($asap) && null === $first,'today'=>$today,'allow_future'=>(bool)yatoon_setting('allow_scheduled_orders',0),'timezone'=>wp_timezone_string(),'hours_label'=>yatoon_service_hours_label(),'restaurant_logo'=>array('url'=>yatoon_menu_restaurant_logo_url(),'name'=>(string)yatoon_setting('restaurant_name',__( 'Your Restaurant', 'yatoon-menu-online-ordering' ))),'closed_today'=>yatoon_closed_message_for_today() !== '','prep_minutes'=>is_wp_error($asap) ? yatoon_service_prep_minutes($items) : max(1,(int)ceil(((new DateTimeImmutable($asap,wp_timezone()))->getTimestamp()-$now->getTimestamp())/60)),'dates'=>array_values($dates));
}

add_action( 'wp_ajax_yatoon_available_times', 'yatoon_ajax_available_times' );
add_action( 'wp_ajax_nopriv_yatoon_available_times', 'yatoon_ajax_available_times' );
/**
 * Serve public availability after nonce and rate-limit checks.
 *
 * @return void Validated result.
 */
function yatoon_ajax_available_times() {
	yatoon_checkout_session();
	check_ajax_referer( 'yatoon_order_nonce', 'nonce' );
	if ( ! yatoon_security_rate_limit( 'available_times', 30, MINUTE_IN_SECONDS ) ) {
		wp_send_json_error( __( 'Please wait a moment before refreshing times.', 'yatoon-menu-online-ordering' ) ); }
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bounded JSON is decoded and quantities are individually clamped below.
	$raw = wp_unslash( $_POST['items'] ?? '[]' );
	if ( ! is_string( $raw ) || strlen( $raw ) > 65535 ) {
		wp_send_json_error( __( 'Invalid cart.', 'yatoon-menu-online-ordering' ) ); }
	$items = yatoon_decode_request_json( $raw );
	if ( count( (array) $items ) > 100 ) {
		wp_send_json_error( __( 'Please reduce the number of items.', 'yatoon-menu-online-ordering' ) ); }
	$quantities = array();
	foreach ( (array) $items as $item ) {
		if ( is_array( $item ) ) {
			$id = absint($item['id'] ?? 0); $dish = $id ? yatoon_get_menu_item($id) : null;
            $quantities[] = array('id' => $id, 'qty' => max(0, min(100, (int) ($item['qty'] ?? 0))), 'kitchen_units' => $dish ? yatoon_kitchen_unit_cost($id, $dish->category) : 1); }
	}
	// This endpoint discloses only public availability; actual cart/stock/prices are validated at checkout.
	$context  = array();
	$provider = sanitize_key( wp_unslash( $_POST['provider'] ?? '' ) );
	$request  = sanitize_text_field( wp_unslash( $_POST['checkout_request_id'] ?? '' ) );
	if ( function_exists( 'yatoon_payment_request_context' ) && in_array( $provider, array( 'stripe', 'square', 'paypal' ), true ) ) {
		$context = yatoon_payment_request_context( $provider, $request );}
	wp_send_json_success( yatoon_service_availability( $quantities, (int) ( $context['order_id'] ?? 0 ), $context['held_slot'] ?? '' ) );
}

/** Rebuild a previous basket using today's authoritative menu, retaining per-dish notes. */
add_action( 'wp_ajax_yatoon_reorder_preview', 'yatoon_ajax_reorder_preview' );
/**
 * Revalidate a signed-in customer order against the current menu.
 *
 * @return void Validated result.
 */
function yatoon_ajax_reorder_preview() {
	check_ajax_referer( 'yatoon_order_nonce', 'nonce' );
	if ( ! is_user_logged_in() || ! yatoon_security_rate_limit( 'reorder_preview', 20, MINUTE_IN_SECONDS ) ) {
		wp_send_json_error( __( 'Please sign in or try again shortly.', 'yatoon-menu-online-ordering' ) ); }
	$user   = wp_get_current_user();
	$order  = null;
	$number = sanitize_text_field( wp_unslash( $_POST['order_number'] ?? '' ) );
	foreach ( yatoon_get_orders_for_customer( $user->ID, $user->user_email ) as $candidate ) {
		if ( (string) $candidate->order_number === $number ) {
			$order = $candidate;
			break; }
	}
	if ( ! $order ) {
		wp_send_json_error( __( 'That order is not available.', 'yatoon-menu-online-ordering' ) ); }
	$location = sanitize_key( wp_unslash( $_POST['location_key'] ?? yatoon_current_location_key() ) );
	if ( ! isset( yatoon_parse_locations()[ $location ] ) ) {
		wp_send_json_error( __( 'Choose a valid restaurant location.', 'yatoon-menu-online-ordering' ) ); }
	$items   = array();
	$changes = array();
	foreach ( (array) $order->items as $old ) {
		$current       = yatoon_get_menu_item( (int) ( $old['id'] ?? 0 ) );
		$known         = $current ? array_column( $current->modifiers, 'name' ) : array();
		$missing_group = false;
		foreach ( (array) ( $old['modifiers'] ?? array() ) as $group ) {
			if ( ! in_array( $group['group'] ?? '', $known, true ) ) {
				$missing_group = true; }
		}
		if ( $missing_group ) {
			$changes[] = ( $old['name'] ?? __( 'Item', 'yatoon-menu-online-ordering' ) ) . ': options changed; please choose this dish again from the menu.';
			continue; }
		$normalized = yatoon_normalize_cart_items(
			array(
				array(
					'id'                   => $old['id'] ?? 0,
					'qty'                  => $old['qty'] ?? 1,
					'modifiers'            => $old['modifiers'] ?? array(),
					'special_instructions' => $old['special_instructions'] ?? '',
				),
			),
			$location
		);
		if ( is_wp_error( $normalized ) ) {
			$changes[] = ( $old['name'] ?? __( 'Item', 'yatoon-menu-online-ordering' ) ) . ': ' . $normalized->get_error_message();
			continue; }
		$item = $normalized[0];
		if ( abs( (float) $item['unit_price'] - (float) ( $old['unit_price'] ?? 0 ) ) > 0.00001 ) {
			$changes[] = $item['name'] . ': current price ' . yatoon_frontend_money( $item['unit_price'] ); }
		$items[] = $item;
	}
	if ( yatoon_order_currency( $order ) !== yatoon_currency_code() ) {
		$changes[] = __( 'The restaurant currency changed. Current prices are shown; no currency conversion is applied.', 'yatoon-menu-online-ordering' ); }
	wp_send_json_success(
		array(
			'items'    => $items,
			'changes'  => $changes,
			'currency' => yatoon_currency_code(),
		)
	);
}

/**
 * Fingerprint relevant settings without disclosing credentials.
 *
 * @return mixed Validated result.
 */
function yatoon_readiness_fingerprint() {
	$keys = array( 'currency_code', 'restaurant_email', 'ordering_enabled', 'ordering_start_time', 'ordering_end_time', 'weekly_hours', 'weekly_hours_enabled', 'prep_model', 'prep_time_minutes', 'prep_extra_unique_minutes', 'prep_extra_same_minutes', 'schedule_interval_minutes', 'schedule_max_days', 'allow_scheduled_orders', 'max_orders_per_slot', 'stripe_secret_key', 'square_access_token', 'paypal_client_id', 'acceptance_hours_enabled', 'acceptance_start', 'acceptance_end', 'schedule_when_closed', 'phone_policy', 'email_policy', 'postal_required' );
	$data = array();
	foreach ( $keys as $key ) {
		$data[ $key ] = get_option( 'yatoon_menu_' . $key, '' ); }
	return hash_hmac( 'sha256', wp_json_encode( $data ), wp_salt( 'auth' ) );
}

/**
 * Check whether staff verified an order for the current setup.
 *
 * @return mixed Validated result.
 */
function yatoon_verified_test_order() {
	$verification = get_option( 'yatoon_menu_order_verification', array() );
	if ( ! is_array( $verification ) || empty( $verification['order_id'] ) || ( $verification['fingerprint'] ?? '' ) !== yatoon_readiness_fingerprint() ) {
		return false; }
	$order = yatoon_get_order( (int) $verification['order_id'] );
	return $order && in_array( $order->status, array( 'new', 'preparing', 'ready', 'done' ), true );
}

/**
 * Select one configured card processor for customer checkout.
 *
 * @return mixed Validated result.
 */
function yatoon_primary_card_provider() {
	$stripe    = function_exists( 'yatoon_get_stripe_publishable_key' ) && yatoon_get_stripe_publishable_key();
	$square    = function_exists( 'yatoon_square_enabled' ) && yatoon_square_enabled();
	$preferred = get_option( 'yatoon_menu_primary_card_gateway', 'stripe' );
	if ( 'square' === $preferred && $square ) {
		return 'square'; }
	return $stripe ? 'stripe' : ( $square ? 'square' : '' );
}
