<?php
/**
 * Yatoon Menu – Cooking Preferences System v2
 *
 * Admin page: Yatoon Restaurant Menu → Cooking Prefs
 * Fully editable in the WP backend — no code changes needed.
 * Groups + options stored in wp_options as JSON.
 */
defined( 'ABSPATH' ) || exit;

function yatoon_get_cooking_prefs() {
    $raw = get_option( 'yatoon_cooking_prefs', '' );
    if ( ! $raw ) return yatoon_cooking_prefs_defaults();
    $d = json_decode( $raw, true );
    return is_array( $d ) ? yatoon_normalize_cooking_prefs( $d ) : yatoon_cooking_prefs_defaults();
}

function yatoon_save_cooking_prefs( $prefs ) {
    update_option( 'yatoon_cooking_prefs', wp_json_encode( $prefs ), false );
}

function yatoon_cooking_prefs_defaults() {
    return [
        [ 'id'=>'spice',     'name'=>'Spicy Level',    'emoji'=>'🌶️', 'required'=>false, 'max'=>1, 'options'=>[['name'=>'No Spice','price'=>0],['name'=>'Mild','price'=>0],['name'=>'Medium','price'=>0],['name'=>'Spicy','price'=>0],['name'=>'Extra Spicy','price'=>0]] ],
        [ 'id'=>'salt',      'name'=>'Salt Level',     'emoji'=>'🧂', 'required'=>false, 'max'=>1, 'options'=>[['name'=>'Less Salt','price'=>0],['name'=>'Regular Salt','price'=>0],['name'=>'Extra Salt','price'=>0]] ],
        [ 'id'=>'oil',       'name'=>'Oil Level',      'emoji'=>'🫙', 'required'=>false, 'max'=>1, 'options'=>[['name'=>'Less Oil','price'=>0],['name'=>'Regular Oil','price'=>0]] ],
        [ 'id'=>'sweetness', 'name'=>'Sweetness',      'emoji'=>'🍯', 'required'=>false, 'max'=>1, 'options'=>[['name'=>'Less Sweet','price'=>0],['name'=>'Regular Sweet','price'=>0],['name'=>'Extra Sweet','price'=>0]] ],
        [ 'id'=>'sugar',     'name'=>'Sugar Level',    'emoji'=>'🍬', 'required'=>false, 'max'=>1, 'options'=>[['name'=>'No Sugar','price'=>0],['name'=>'Less Sugar','price'=>0],['name'=>'Regular Sugar','price'=>0],['name'=>'Extra Sugar','price'=>0]] ],
        [ 'id'=>'garlic',    'name'=>'Garlic',         'emoji'=>'🧄', 'required'=>false, 'max'=>1, 'options'=>[['name'=>'No Garlic','price'=>0],['name'=>'Less Garlic','price'=>0],['name'=>'Regular','price'=>0],['name'=>'Extra Garlic','price'=>0]] ],
        [ 'id'=>'allergens', 'name'=>'Allergen Notes', 'emoji'=>'⚠️', 'required'=>false, 'max'=>5, 'options'=>[['name'=>'No Nuts','price'=>0],['name'=>'No Dairy','price'=>0],['name'=>'No Gluten','price'=>0],['name'=>'No Eggs','price'=>0],['name'=>'No Seafood','price'=>0]] ],
    ];
}

function yatoon_normalize_cooking_prefs( $prefs ) {
    foreach ( $prefs as &$group ) {
        if ( isset( $group['name'] ) && strcasecmp( (string) $group['name'], 'Spice Level' ) === 0 ) {
            $group['name'] = 'Spicy Level';
        }
    }
    unset( $group );
    return $prefs;
}

// ── Admin menu ────────────────────────────────────────────────────────────────

add_action( 'admin_menu', 'yatoon_cooking_prefs_admin_menu', 20 );
function yatoon_cooking_prefs_admin_menu() {
    add_submenu_page( 'yatoon-menu', 'Cooking Preferences', 'Cooking Prefs', 'manage_options', 'yatoon-cooking-prefs', 'yatoon_cooking_prefs_admin_page' );
}

function yatoon_cooking_prefs_admin_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $msg = '';

    if ( isset( $_POST['yatoon_prefs_save'] ) && check_admin_referer( 'yatoon_cooking_prefs' ) ) {
        $raw_groups = isset( $_POST['pref_groups'] ) ? (array) wp_unslash($_POST['pref_groups']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $prefs = [];
        foreach ( $raw_groups as $g ) {
            $gname = sanitize_text_field( $g['name'] ?? '' );
            if ( $gname === '' ) continue;
            $opts = [];
            foreach ( (array)( $g['options'] ?? [] ) as $o ) {
                $oname = sanitize_text_field( $o['name'] ?? '' );
                if ( $oname === '' ) continue;
                $opts[] = [ 'name' => $oname, 'price' => round( (float) sanitize_text_field( $o['price'] ?? '0' ), 2 ) ];
            }
            if ( empty( $opts ) ) continue;
            $prefs[] = [
                'id'       => sanitize_key( $g['id'] ?? '' ) ?: sanitize_key( $gname ),
                'name'     => $gname,
                'emoji'    => sanitize_text_field( $g['emoji'] ?? '' ),
                'required' => ! empty( $g['required'] ),
                'max'      => max( 1, (int) sanitize_text_field( $g['max'] ?? '1' ) ),
                'options'  => $opts,
            ];
        }
        yatoon_save_cooking_prefs( $prefs );
        $msg = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cooking preferences saved.', 'yatoon-menu-online-ordering' ) . '</p></div>';
    }

    if ( isset( $_POST['yatoon_prefs_reset'] ) && check_admin_referer( 'yatoon_cooking_prefs' ) ) {
        yatoon_save_cooking_prefs( yatoon_cooking_prefs_defaults() );
        $msg = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Reset to defaults.', 'yatoon-menu-online-ordering' ) . '</p></div>';
    }

    $prefs = yatoon_get_cooking_prefs();
    ?>
    <div class="wrap">
      <h1><?php esc_html_e( 'Cooking Preferences', 'yatoon-menu-online-ordering' ); ?></h1>
      <p class="description" style="max-width:640px;margin-bottom:1rem">
        <?php esc_html_e( 'Create and edit the preference groups customers see when ordering (Spicy Level, Salt Level, Sugar, etc.). After saving, open any menu item and click the Quick Insert buttons to attach preferences to that item.', 'yatoon-menu-online-ordering' ); ?>
      </p>
      <?php echo wp_kses_post( $msg ); ?>
      <form method="post" id="yatoon-prefs-form">
        <?php wp_nonce_field( 'yatoon_cooking_prefs' ); ?>
        <div id="yatoon-prefs-groups">
          <?php foreach ( $prefs as $gi => $group ) yatoon_render_pref_group_row( $gi, $group ); ?>
        </div>
        <p style="margin-top:1rem">
          <button type="button" id="yatoon-add-pref-group" class="button"><?php esc_html_e( '+ Add preference group', 'yatoon-menu-online-ordering' ); ?></button>
        </p>
        <div style="margin-top:1.5rem;display:flex;gap:10px">
          <button type="submit" name="yatoon_prefs_save" class="button button-primary button-large"><?php esc_html_e( 'Save Preferences', 'yatoon-menu-online-ordering' ); ?></button>
          <button type="submit" name="yatoon_prefs_reset" class="button" onclick="return confirm('Reset all preferences to defaults?')"><?php esc_html_e( 'Reset to Defaults', 'yatoon-menu-online-ordering' ); ?></button>
        </div>
      </form>
    </div>
    <style>
    .yatoon-pref-group-card{background:#fff;border:1px solid #ddd;border-radius:8px;padding:16px 20px;margin-bottom:16px;max-width:700px}
    .yatoon-pref-group-head{display:flex;gap:10px;align-items:center;margin-bottom:12px;flex-wrap:wrap}
    .yatoon-pref-group-head input[type=text]:not(.emoji-field){flex:1;min-width:160px;font-size:14px}
    .emoji-field{width:56px;font-size:18px;text-align:center}
    .max-field{width:56px}
    .yatoon-pref-opt-row{display:flex;gap:8px;align-items:center;margin-bottom:6px}
    .yatoon-pref-opt-row .opt-name{flex:1}
    .yatoon-pref-opt-row .opt-price{width:72px}
    .yatoon-pref-opt-del,.yatoon-pref-group-del{background:none;border:none;color:#999;cursor:pointer;font-size:20px;line-height:1;padding:0 4px}
    .yatoon-pref-group-del{margin-left:auto}
    .yatoon-pref-opt-del:hover,.yatoon-pref-group-del:hover{color:#d63638}
    </style>
    <script>
    (function($){
      var gi = <?php echo (int) count( $prefs ); ?>;

      $('#yatoon-add-pref-group').on('click', function(){
        var idx = gi++;
        var html = '<div class="yatoon-pref-group-card">'
          + '<div class="yatoon-pref-group-head">'
          + '<input type="hidden" name="pref_groups['+idx+'][id]" value="">'
          + '<input type="text" class="emoji-field" name="pref_groups['+idx+'][emoji]" value="" placeholder="🌶️" title="Emoji">'
          + '<input type="text" name="pref_groups['+idx+'][name]" value="" placeholder="Group name, e.g. Spicy Level" class="regular-text">'
          + '<label><input type="checkbox" name="pref_groups['+idx+'][required]" value="1"> Required</label>'
          + '<label>Max <input type="number" class="max-field" name="pref_groups['+idx+'][max]" value="1" min="1" max="20"></label>'
          + '<button type="button" class="yatoon-pref-group-del" title="Remove">&times;</button>'
          + '</div>'
          + '<div class="yatoon-pref-opts">'
          + optRow(idx, 0)
          + '</div>'
          + '<button type="button" class="button yatoon-add-opt" style="margin-top:4px;font-size:12px">+ Add option</button>'
          + '</div>';
        $('#yatoon-prefs-groups').append(html);
        bindCard($('#yatoon-prefs-groups .yatoon-pref-group-card').last(), idx);
      });

      function optRow(gi, oi){
        return '<div class="yatoon-pref-opt-row">'
          + '<input type="text" class="opt-name regular-text" name="pref_groups['+gi+'][options]['+oi+'][name]" value="" placeholder="Option name">'
          + '<span style="font-size:12px;color:#666">'+<?php echo wp_json_encode( (string) yatoon_setting( 'currency_symbol', '$' ) ); ?>+'</span>'
          + '<input type="number" class="opt-price" step="0.01" min="0" name="pref_groups['+gi+'][options]['+oi+'][price]" value="0" placeholder="0.00">'
          + '<button type="button" class="yatoon-pref-opt-del" title="Remove">&times;</button>'
          + '</div>';
      }

      function bindCard($card, cardGi){
        $card.find('.yatoon-pref-group-del').on('click', function(){
          if(confirm('Remove this preference group?')) $card.remove();
        });
        $card.find('.yatoon-add-opt').on('click', function(){
          var oi = $card.find('.yatoon-pref-opt-row').length;
          $card.find('.yatoon-pref-opts').append(optRow(cardGi, oi));
        });
        $card.on('click', '.yatoon-pref-opt-del', function(){
          $(this).closest('.yatoon-pref-opt-row').remove();
        });
      }

      $('#yatoon-prefs-groups .yatoon-pref-group-card').each(function(i){
        bindCard($(this), i);
      });
    }(jQuery));
    </script>
    <?php
}

function yatoon_render_pref_group_row( $gi, $group, $return = false ) {
    ob_start();
    $name = (string)( $group['name'] ?? '' );
    $emoji = (string)( $group['emoji'] ?? '' );
    $id = (string)( $group['id'] ?? '' );
    $req = ! empty( $group['required'] );
    $max = (int)( $group['max'] ?? 1 );
    $opts = (array)( $group['options'] ?? [] );
    ?>
    <div class="yatoon-pref-group-card">
      <div class="yatoon-pref-group-head">
        <input type="hidden" name="pref_groups[<?php echo esc_attr($gi); ?>][id]" value="<?php echo esc_attr($id); ?>">
        <input type="text" class="emoji-field" name="pref_groups[<?php echo esc_attr($gi); ?>][emoji]" value="<?php echo esc_attr($emoji); ?>" placeholder="🌶️" title="<?php esc_attr_e( 'Emoji', 'yatoon-menu-online-ordering' ); ?>">
        <input type="text" name="pref_groups[<?php echo esc_attr($gi); ?>][name]" value="<?php echo esc_attr($name); ?>" placeholder="<?php esc_attr_e( 'Group name, e.g. Spicy Level', 'yatoon-menu-online-ordering' ); ?>" class="regular-text">
        <label><input type="checkbox" name="pref_groups[<?php echo esc_attr($gi); ?>][required]" value="1" <?php checked($req); ?>> <?php esc_html_e( 'Required', 'yatoon-menu-online-ordering' ); ?></label>
        <label><?php esc_html_e( 'Max', 'yatoon-menu-online-ordering' ); ?> <input type="number" class="max-field" name="pref_groups[<?php echo esc_attr($gi); ?>][max]" value="<?php echo esc_attr($max); ?>" min="1" max="20"></label>
        <button type="button" class="yatoon-pref-group-del" title="<?php esc_attr_e( 'Remove group', 'yatoon-menu-online-ordering' ); ?>">&times;</button>
      </div>
      <div class="yatoon-pref-opts">
        <?php foreach ( $opts as $oi => $opt ) : ?>
        <div class="yatoon-pref-opt-row">
          <input type="text" class="opt-name regular-text" name="pref_groups[<?php echo esc_attr($gi); ?>][options][<?php echo (int)$oi; ?>][name]" value="<?php echo esc_attr( $opt['name'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Option name', 'yatoon-menu-online-ordering' ); ?>">
          <span style="font-size:12px;color:#666"><?php echo esc_html( yatoon_setting( 'currency_symbol', '$' ) ); ?></span>
          <input type="number" class="opt-price" step="0.01" min="0" name="pref_groups[<?php echo esc_attr($gi); ?>][options][<?php echo (int)$oi; ?>][price]" value="<?php echo esc_attr( number_format( (float)($opt['price'] ?? 0), 2 ) ); ?>">
          <button type="button" class="yatoon-pref-opt-del" title="<?php esc_attr_e( 'Remove', 'yatoon-menu-online-ordering' ); ?>">&times;</button>
        </div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="button yatoon-add-opt" style="margin-top:4px;font-size:12px"><?php esc_html_e( '+ Add option', 'yatoon-menu-online-ordering' ); ?></button>
    </div>
    <?php
    $html = ob_get_clean();
    if ( $return ) return $html;
    echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

// ── Quick-insert on item edit screen ─────────────────────────────────────────

add_action( 'yatoon_after_modifier_field', 'yatoon_render_cooking_pref_quickinsert' );
function yatoon_render_cooking_pref_quickinsert() {
    $prefs = yatoon_get_cooking_prefs();
    if ( empty( $prefs ) ) return;
    ?>
    <div id="yatoon-pref-quickinsert" style="margin-top:10px">
      <p style="margin:0 0 6px;font-weight:600;font-size:13px">
        <?php esc_html_e( 'Quick Insert Cooking Preferences', 'yatoon-menu-online-ordering' ); ?>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-cooking-prefs' ) ); ?>" style="font-weight:400;font-size:12px;margin-left:8px"><?php esc_html_e( '(Edit preferences →)', 'yatoon-menu-online-ordering' ); ?></a>
      </p>
      <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ( $prefs as $g ) : ?>
          <button type="button" class="button yatoon-pref-insert" data-preferences="<?php echo esc_attr( wp_json_encode( [ $g ] ) ); ?>" style="font-size:13px">
            <?php echo esc_html( ( $g['emoji'] ?? '' ) . ' ' . ( $g['name'] ?? '' ) ); ?>
          </button>
        <?php endforeach; ?>
        <button type="button" class="button yatoon-pref-insert-all" data-preferences="<?php echo esc_attr( wp_json_encode( array_values( $prefs ) ) ); ?>" style="font-size:13px;background:#0073aa;color:#fff;border-color:#0073aa"><?php esc_html_e( '+ All', 'yatoon-menu-online-ordering' ); ?></button>
      </div>
    </div>
    <?php
}

function yatoon_pref_group_to_modifier_lines( $group ) {
    $lines = [];
    foreach ( (array)( $group['options'] ?? [] ) as $opt ) {
        $lines[] = implode( '|', [ $group['name'], $opt['name'], number_format( (float)($opt['price']??0), 2, '.', '' ), empty($group['required'])?'0':'1', max(1,(int)($group['max']??1)) ] );
    }
    return implode( "\n", $lines );
}

// ── Front-end: localize pref group names to JS ────────────────────────────────

add_action( 'yatoon_menu_assets_enqueued', 'yatoon_cooking_prefs_localize' );
function yatoon_cooking_prefs_localize() {
    if ( ! wp_script_is( 'yatoon-menu', 'enqueued' ) ) return;
    $prefs = yatoon_get_cooking_prefs();
    wp_localize_script( 'yatoon-menu', 'yatoonCookingPrefs', [
        'prefNames' => array_column( $prefs, 'name' ),
        'prefType'  => 'pref',
        'prefs'     => $prefs,
    ] );
    wp_enqueue_script(
        'yatoon-cooking-prefs-patch',
        YATOON_MENU_URL . 'assets/js/cooking-prefs-patch.js',
        [ 'yatoon-menu' ],
        YATOON_MENU_VERSION,
        true
    );
}

// ── Chip CSS ──────────────────────────────────────────────────────────────────

add_action( 'yatoon_menu_assets_enqueued', 'yatoon_cooking_prefs_css' );
function yatoon_cooking_prefs_css() {
    $css = '
.yatoon-pref-strip{display:flex;flex-wrap:wrap;gap:8px;margin:4px 0 12px}
.yatoon-pref-chip{display:inline-flex;align-items:center;gap:5px;padding:7px 14px;border:1.5px solid #e0e0e0;border-radius:999px;font-size:13.5px;font-weight:500;color:#333;background:#fff;cursor:pointer;transition:border-color .15s,background .15s,color .15s;user-select:none;white-space:nowrap}
.yatoon-pref-chip:hover{border-color:#111;background:#f5f5f5}
.yatoon-pref-chip.selected{border-color:#111;background:#111;color:#fff}
.yatoon-pref-chip[data-level="0"].selected{background:#22c55e;border-color:#22c55e}
.yatoon-pref-chip[data-level="1"].selected{background:#eab308;border-color:#eab308}
.yatoon-pref-chip[data-level="2"].selected{background:#f97316;border-color:#f97316}
.yatoon-pref-chip[data-level="3"].selected{background:#ef4444;border-color:#ef4444}
.yatoon-pref-chip[data-level="4"].selected{background:#7f1d1d;border-color:#7f1d1d;color:#fff}
.yatoon-pref-group-label{font-size:13px;font-weight:700;color:#111;margin:10px 0 6px}
.yatoon-pref-optional-tag{font-size:11px;font-weight:400;color:#888;margin-left:4px}
.yatoon-special-label{font-size:13px;font-weight:600;color:#111;margin:12px 0 5px;display:block}
.yatoon-special-instructions{width:100%;padding:8px 10px;border:1.5px solid #e0e0e0;border-radius:10px;font-size:13px;resize:vertical;min-height:60px;font-family:inherit;box-sizing:border-box}
.yatoon-special-instructions:focus{border-color:#111;outline:none}
';
    wp_add_inline_style( 'yatoon-menu', $css );
}
