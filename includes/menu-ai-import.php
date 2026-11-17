<?php
/**
 * Setup wizard: read a menu photo or PDF with the WordPress AI Client and pre-fill the dish rows.
 * Nothing is saved until the owner reviews the rows and finishes setup.
 */
defined( 'ABSPATH' ) || exit;

const YATOON_AI_IMPORT_MAX_BYTES  = 10485760; // 10 MB.
const YATOON_AI_IMPORT_MAX_DISHES = 200;

function yatoon_ai_import_mimes() {
	return array(
		'jpg|jpeg' => 'image/jpeg',
		'png'      => 'image/png',
		'webp'     => 'image/webp',
		'pdf'      => 'application/pdf',
	);
}

function yatoon_ai_import_available() {
	return function_exists( 'yatoon_menu_ai_text_available' ) && yatoon_menu_ai_text_available();
}

/** Wizard card shown above the dish rows. */
function yatoon_ai_import_render_card() {
	$migration = admin_url( 'admin.php?page=yatoon-menu-migration' );
	echo '<div class="yatoon-ai-import" data-yatoon-ai-import>';
	echo '<h3>' . esc_html__( 'Add your whole menu in one step', 'yatoon-menu-online-ordering' ) . '</h3>';
	if ( yatoon_ai_import_available() ) {
		echo '<p>' . esc_html__( 'Upload a photo or PDF of your menu. AI reads the dishes, prices and categories and fills in the rows below for you to check.', 'yatoon-menu-online-ordering' ) . '</p>';
		echo '<p class="yatoon-ai-import-row"><label class="button" for="yatoon-ai-import-file">' . esc_html__( 'Choose menu photo or PDF', 'yatoon-menu-online-ordering' ) . '</label> ';
		echo '<input type="file" id="yatoon-ai-import-file" accept="image/jpeg,image/png,image/webp,application/pdf" class="screen-reader-text"> ';
		echo '<span class="yatoon-ai-import-status" role="status" aria-live="polite"></span></p>';
		echo '<p class="description">' . esc_html__( 'JPG, PNG, WebP or PDF, up to 10 MB. The file is sent to the AI provider connected in WordPress and is not stored on your site. AI can make mistakes, so check every price before saving.', 'yatoon-menu-online-ordering' ) . '</p>';
	} else {
		echo '<p>' . esc_html( function_exists( 'yatoon_menu_ai_status_message' ) ? yatoon_menu_ai_status_message() : __( 'AI is not available.', 'yatoon-menu-online-ordering' ) ) . ' ' . esc_html__( 'Once AI is connected, you can upload a menu photo here and the dishes are filled in for you.', 'yatoon-menu-online-ordering' ) . '</p>';
	}
	echo '<p class="yatoon-ai-import-migrate">' . esc_html__( 'Moving from GloriaFood, Orderable, WPCafe or RestroPress?', 'yatoon-menu-online-ordering' ) . ' <a href="' . esc_url( $migration ) . '">' . esc_html__( 'Import your existing menu', 'yatoon-menu-online-ordering' ) . '</a> ' . esc_html__( '(you can come back to finish setup afterwards).', 'yatoon-menu-online-ordering' ) . '</p>';
	echo '</div>';
}

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( false === strpos( (string) $hook, 'yatoon-menu-setup' ) ) {
			return;
		}
		wp_enqueue_script( 'yatoon-setup-ai-import', YATOON_MENU_URL . 'assets/js/setup-ai-import.js', array( 'jquery', 'yatoon-admin-onboarding' ), YATOON_MENU_VERSION . '.' . filemtime( YATOON_MENU_PATH . 'assets/js/setup-ai-import.js' ), true );
		wp_localize_script(
			'yatoon-setup-ai-import',
			'yatoonAiImport',
			array(
				'ajaxurl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'yatoon_setup_ai_menu' ),
				'maxBytes' => YATOON_AI_IMPORT_MAX_BYTES,
				'text'     => array(
					'reading'  => __( 'Reading your menu... this can take up to a minute.', 'yatoon-menu-online-ordering' ),
					'tooBig'   => __( 'That file is larger than 10 MB. Try a smaller photo or PDF.', 'yatoon-menu-online-ordering' ),
					'badType'  => __( 'Choose a JPG, PNG, WebP or PDF file.', 'yatoon-menu-online-ordering' ),
					/* translators: %d: number of dishes found. */
					'found'    => __( '%d dishes added below. Check names, prices and categories, then continue.', 'yatoon-menu-online-ordering' ),
					'none'     => __( 'No dishes were found in that file. Try a clearer photo, or add dishes by hand.', 'yatoon-menu-online-ordering' ),
					'failed'   => __( 'The menu could not be read. Try again, or add dishes by hand.', 'yatoon-menu-online-ordering' ),
				),
			)
		);
	}
);

add_action( 'wp_ajax_yatoon_setup_ai_menu', 'yatoon_ai_import_ajax' );
function yatoon_ai_import_ajax() {
	check_ajax_referer( 'yatoon_setup_ai_menu', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'You cannot import a menu.', 'yatoon-menu-online-ordering' ), 403 );
	}
	if ( ! yatoon_ai_import_available() ) {
		wp_send_json_error( __( 'Connect an AI provider in WordPress Settings > Connectors first.', 'yatoon-menu-online-ordering' ) );
	}
	$count_key = 'yatoon_ai_import_' . get_current_user_id();
	$count     = (int) get_transient( $count_key );
	if ( $count >= 15 ) {
		wp_send_json_error( __( 'Too many menu uploads in the last hour. Please wait and try again.', 'yatoon-menu-online-ordering' ) );
	}
	set_transient( $count_key, $count + 1, HOUR_IN_SECONDS );

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Uploaded file array; each part is validated below.
	$file = isset( $_FILES['menu_file'] ) && is_array( $_FILES['menu_file'] ) ? $_FILES['menu_file'] : null;
	if ( ! $file || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		wp_send_json_error( __( 'The file did not upload. Please try again.', 'yatoon-menu-online-ordering' ) );
	}
	if ( (int) $file['size'] <= 0 || (int) $file['size'] > YATOON_AI_IMPORT_MAX_BYTES ) {
		wp_send_json_error( __( 'That file is larger than 10 MB. Try a smaller photo or PDF.', 'yatoon-menu-online-ordering' ) );
	}
	$check = wp_check_filetype_and_ext( $file['tmp_name'], sanitize_file_name( (string) $file['name'] ), yatoon_ai_import_mimes() );
	if ( empty( $check['type'] ) || ! in_array( $check['type'], yatoon_ai_import_mimes(), true ) ) {
		wp_send_json_error( __( 'Choose a JPG, PNG, WebP or PDF file.', 'yatoon-menu-online-ordering' ) );
	}

	$dishes = yatoon_ai_import_read_menu( $file['tmp_name'], $check['type'] );
	if ( is_wp_error( $dishes ) ) {
		wp_send_json_error( $dishes->get_error_message() );
	}
	wp_send_json_success( array( 'dishes' => $dishes ) );
}

function yatoon_ai_import_schema() {
	return array(
		'type'       => 'object',
		'properties' => array(
			'dishes' => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'name'        => array( 'type' => 'string' ),
						'price'       => array( 'type' => 'number' ),
						'category'    => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
					),
					'required'   => array( 'name', 'price', 'category' ),
				),
			),
		),
		'required'   => array( 'dishes' ),
	);
}

/** @return array<int,array{name:string,price:float,category:string,description:string}>|WP_Error */
function yatoon_ai_import_read_menu( $path, $mime ) {
	$currency = function_exists( 'yatoon_currency_code' ) ? yatoon_currency_code() : 'USD';
	$prompt   = 'Read this restaurant menu and list every dish or drink that a customer can order. '
		. 'For each one give: name (as printed, without the price or numbering), price as a plain number in ' . $currency . ' (use the lowest price if there are sizes; use 0 if no price is shown), '
		. 'category (the menu section heading it appears under, for example Appetizers, Soups, Drinks), and a short description only if one is printed. '
		. 'Keep the original language of names and categories. Do not invent dishes. Return JSON only.';
	$models = function_exists( 'yatoon_menu_ai_model_preferences' ) ? yatoon_menu_ai_model_preferences() : array();
	$last   = null;
	foreach ( ( $models ? array_map( static function ( $m ) { return array( $m ); }, $models ) : array( null ) ) as $model ) {
		try {
			$builder = yatoon_menu_ai_prompt_builder( $prompt, 'You convert restaurant menus into structured data for an ordering website. You are precise about prices.', $model );
			if ( is_wp_error( $builder ) ) {
				$last = $builder;
				continue;
			}
			if ( ! is_callable( array( $builder, 'with_file' ) ) ) {
				return new WP_Error( 'yatoon_ai_import_unsupported', __( 'The connected AI provider cannot read files. Update the WordPress AI Client or choose another provider.', 'yatoon-menu-online-ordering' ) );
			}
			$builder = $builder->using_max_tokens( 12000 );
			$builder = $builder->with_file( $path, $mime );
			if ( is_callable( array( $builder, 'as_json_response' ) ) ) {
				$builder = $builder->as_json_response( yatoon_ai_import_schema() );
			}
			$text = $builder->generate_text();
		} catch ( Throwable $e ) {
			continue;
		}
		if ( is_wp_error( $text ) || ! is_string( $text ) || '' === trim( $text ) ) {
			$last = $text;
			continue;
		}
		$dishes = yatoon_ai_import_parse( $text );
		if ( ! is_wp_error( $dishes ) ) {
			return $dishes;
		}
		$last = $dishes;
	}
	return new WP_Error( 'yatoon_ai_import_failed', __( 'The AI provider could not read this file. Try a clearer photo, a different file, or add dishes by hand.', 'yatoon-menu-online-ordering' ) );
}

/** Turns the model reply into clean dish rows. Accepts plain JSON or JSON inside a code fence. */
function yatoon_ai_import_parse( $text ) {
	$data = json_decode( $text, true );
	if ( ! is_array( $data ) && preg_match( '/\{.*\}/s', $text, $match ) ) {
		$data = json_decode( $match[0], true );
	}
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'yatoon_ai_import_parse', __( 'The menu could not be read. Try again, or add dishes by hand.', 'yatoon-menu-online-ordering' ) );
	}
	$rows     = isset( $data['dishes'] ) && is_array( $data['dishes'] ) ? $data['dishes'] : ( yatoon_ai_import_is_list( $data ) ? $data : array() );
	$decimals = function_exists( 'yatoon_currency_decimals' ) ? (int) yatoon_currency_decimals() : 2;
	$dishes   = array();
	$seen     = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$name = mb_substr( sanitize_text_field( (string) ( $row['name'] ?? '' ) ), 0, 255 );
		if ( '' === $name ) {
			continue;
		}
		$price    = is_numeric( $row['price'] ?? null ) ? round( max( 0, min( 999999, (float) $row['price'] ) ), $decimals ) : 0;
		$category = mb_substr( sanitize_text_field( (string) ( $row['category'] ?? '' ) ), 0, 100 );
		$key      = strtolower( $name . '|' . $category . '|' . $price );
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;
		$dishes[]     = array(
			'name'        => $name,
			'price'       => $price,
			'category'    => '' !== $category ? $category : __( 'Menu', 'yatoon-menu-online-ordering' ),
			'description' => mb_substr( sanitize_textarea_field( (string) ( $row['description'] ?? '' ) ), 0, 1000 ),
		);
		if ( count( $dishes ) >= YATOON_AI_IMPORT_MAX_DISHES ) {
			break;
		}
	}
	return $dishes;
}

/** array_is_list() is PHP 8.1+; the plugin supports PHP 7.4. */
function yatoon_ai_import_is_list( array $value ) {
	return array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 );
}
