<?php
/** Reservation configuration available to administrators in either edition.
 * @package Yatoon_Menu
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Table inventory changes validate live reservations under the reservation lock.
defined( 'ABSPATH' ) || exit;

function yatoon_reservation_settings_panel() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $rules = yatoon_reservation_rules();
    $fields = array(
        'reservation_duration_minutes' => array( __( 'Dining time (minutes)', 'yatoon-menu-online-ordering' ), $rules['duration'], 15, 480 ),
        'reservation_buffer_minutes' => array( __( 'Cleanup buffer (minutes)', 'yatoon-menu-online-ordering' ), $rules['buffer'], 0, 120 ),
        'reservation_hold_minutes' => array( __( 'Pending request expiry (minutes, 0 = disabled)', 'yatoon-menu-online-ordering' ), $rules['hold'], 0, 1440 ),
        'reservation_reminder_minutes' => array( __( 'Reminder before arrival (minutes, 0 = disabled)', 'yatoon-menu-online-ordering' ), $rules['reminder'], 0, 10080 ),
        'reservation_guest_cutoff_minutes' => array( __( 'Guest change/cancel cutoff before arrival (minutes)', 'yatoon-menu-online-ordering' ), $rules['cutoff'], 0, 1440 ),
        'reservation_capacity_per_slot' => array( __( 'Maximum concurrent reservation guests (0 = unlimited)', 'yatoon-menu-online-ordering' ), max( 0, (int) yatoon_setting( 'reservation_capacity_per_slot', 0 ) ), 0, 10000 ),
    );
    ?>
    <details class="yatoon-card"><summary><strong><?php esc_html_e( 'Tables, dining time & guest services', 'yatoon-menu-online-ordering' ); ?></strong></summary>
    <?php if ( isset( $_GET['reservation_settings_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice. ?>
      <p role="status"><?php esc_html_e( 'Reservation settings saved.', 'yatoon-menu-online-ordering' ); ?></p>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
      <input type="hidden" name="action" value="yatoon_reservation_settings">
      <?php wp_nonce_field( 'yatoon_reservation_settings' ); ?>
      <table class="form-table"><tbody>
      <?php foreach ( $fields as $key => $field ) : ?>
        <tr><th><label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label></th><td><input id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" type="number" required min="<?php echo (int) $field[2]; ?>" max="<?php echo (int) $field[3]; ?>" value="<?php echo (int) $field[1]; ?>"></td></tr>
      <?php endforeach; ?>
      <tr><th><label for="yatoon-reservation-tables"><?php esc_html_e( 'Bookable tables', 'yatoon-menu-online-ordering' ); ?></label></th><td>
      <textarea id="yatoon-reservation-tables" name="reservation_tables" rows="7" class="large-text code" placeholder="main|Table 1|4&#10;main|Table 2|2"><?php echo esc_textarea( yatoon_setting( 'reservation_tables', '' ) ); ?></textarea>
      <p><?php esc_html_e( 'One line per physical table: location key | table name | seats. A party must fit at one table. Do not list overlapping combinations of the same tables.', 'yatoon-menu-online-ordering' ); ?></p>
      <p><?php esc_html_e( 'Location keys:', 'yatoon-menu-online-ordering' ); ?> <?php foreach ( yatoon_parse_locations() as $loc ) { echo '<code>' . esc_html( $loc['key'] ) . '</code> ' . esc_html( $loc['name'] ) . ' '; } ?></p>
      <p><?php esc_html_e( 'When tables are configured for a location, new requests automatically hold an available table for dining plus cleanup. Without tables, only the concurrent guest limit and explicitly assigned table conflicts are enforced. Zero guest limit with no tables means unlimited reservations.', 'yatoon-menu-online-ordering' ); ?></p>
      </td></tr></tbody></table>
      <p><?php esc_html_e( 'Existing reservations keep their saved dining time and cleanup buffer. New expiry settings apply to new or rescheduled requests. Confirmed bookings do not expire automatically. Reminders require email delivery and WordPress scheduled tasks; expired pending requests stop consuming capacity even if scheduled tasks are delayed.', 'yatoon-menu-online-ordering' ); ?></p>
      <?php submit_button( __( 'Save reservation settings', 'yatoon-menu-online-ordering' ) ); ?>
    </form></details>
    <?php
}

add_action( 'admin_post_yatoon_reservation_settings', static function () {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) ); }
    check_admin_referer( 'yatoon_reservation_settings' );
    $ranges = array( 'reservation_duration_minutes' => array( 15, 480 ), 'reservation_buffer_minutes' => array( 0, 120 ), 'reservation_hold_minutes' => array( 0, 1440 ), 'reservation_reminder_minutes' => array( 0, 10080 ), 'reservation_guest_cutoff_minutes' => array( 0, 1440 ), 'reservation_capacity_per_slot' => array( 0, 10000 ) );
    $values = array();
    foreach ( $ranges as $key => $range ) {
        $raw = isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
        if ( ! preg_match( '/^\d+$/D', $raw ) || (int) $raw < $range[0] || (int) $raw > $range[1] ) { wp_die( esc_html__( 'Check the reservation settings and try again.', 'yatoon-menu-online-ordering' ) ); }
        $values[ $key ] = (int) $raw;
    }
    $raw = isset( $_POST['reservation_tables'] ) && is_string( $_POST['reservation_tables'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reservation_tables'] ) ) : '';
    if ( strlen( $raw ) > 20000 ) { wp_die( esc_html__( 'The table list is too long.', 'yatoon-menu-online-ordering' ) ); }
    $locations = yatoon_parse_locations(); $seen = array(); $lines = array();
    foreach ( preg_split( '/\r\n|\r|\n/', trim( $raw ) ) as $line ) {
        if ( '' === trim( $line ) ) { continue; }
        $p = array_map( 'trim', explode( '|', $line ) );
        if ( 3 !== count( $p ) || ! isset( $locations[ $p[0] ] ) || '' === $p[1] || strlen( $p[1] ) > 120 || sanitize_text_field( $p[1] ) !== $p[1] || ! preg_match( '/^\d{1,3}$/D', $p[2] ) || (int) $p[2] < 1 || (int) $p[2] > 100 ) { wp_die( esc_html__( 'Use location key | table name | seats for each table.', 'yatoon-menu-online-ordering' ) ); }
        $key = $p[0] . '|' . yatoon_reservation_table_key( $p[1] );
        if ( isset( $seen[ $key ] ) || count( $lines ) >= 200 ) { wp_die( esc_html__( 'Use unique table names per location and at most 200 tables.', 'yatoon-menu-online-ordering' ) ); }
        $seen[ $key ] = true; $lines[] = $p[0] . '|' . $p[1] . '|' . (int) $p[2];
    }
    $values['reservation_tables'] = implode( "\n", $lines );
    $lock = yatoon_acquire_lock( 'reservation_capacity' );
    if ( is_wp_error( $lock ) ) { wp_die( esc_html( $lock->get_error_message() ) ); }
    $failed = false; $table_error = false;
    try {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_reservations WHERE status='seated' OR (status IN ('pending','confirmed') AND reservation_date>=%s)", wp_date( 'Y-m-d', time() - DAY_IN_SECONDS, wp_timezone() ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( $wpdb->last_error ) { $failed = true; }
        foreach ( (array) $rows as $row ) {
            if ( yatoon_reservation_hold_expired( $row ) || '' === (string) $row->table_label ) { continue; }
            $new_tables = yatoon_reservation_table_inventory( $row->location_key, $values['reservation_tables'] );
            $old_tables = yatoon_reservation_table_inventory( $row->location_key );
            $table_key = yatoon_reservation_table_key( $row->table_label );
            if ( ( $new_tables && ( ! isset( $new_tables[ $table_key ] ) || $new_tables[ $table_key ]['seats'] < (int) $row->party_size ) ) || ( $old_tables && ! $new_tables ) ) { $table_error = true; break; }
        }
        if ( ! $failed && ! $table_error ) {
            foreach ( $values as $key => $value ) {
                update_option( 'yatoon_menu_' . $key, $value, false );
                if ( (string) get_option( 'yatoon_menu_' . $key ) !== (string) $value ) { $failed = true; break; }
            }
        }
    } finally { yatoon_release_lock( $lock ); }
    if ( $table_error ) { wp_die( esc_html__( 'A current or future booking uses one of these tables. Reassign or finish that booking before removing the table or reducing its seats.', 'yatoon-menu-online-ordering' ) ); }
    if ( $failed ) { wp_die( esc_html__( 'Could not save settings. Please try again.', 'yatoon-menu-online-ordering' ) ); }
    wp_safe_redirect( add_query_arg( array( 'page' => 'yatoon-menu-reservations', 'reservation_settings_saved' => 1 ), admin_url( 'admin.php' ) ) ); exit;
} );
