<?php
/**
 * Page builder widgets for the restaurant components: Elementor, Beaver Builder,
 * Bricks, Brizy, Divi and WPBakery. Each integration loads only when its builder is active.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

/* ── Elementor (3.5+) ─────────────────────────────────────────────────────── */

add_action(
	'elementor/elements/categories_registered',
	static function ( $elements_manager ) {
		if ( is_object( $elements_manager ) && method_exists( $elements_manager, 'add_category' ) ) {
			$elements_manager->add_category(
				'yatoon',
				array(
					'title' => __( 'Yatoon Restaurant', 'yatoon-menu-online-ordering' ),
					'icon'  => 'eicon-cart',
				)
			);
		}
	}
);

add_action(
	'elementor/widgets/register',
	static function ( $widgets_manager ) {
		if ( ! is_object( $widgets_manager ) || ! method_exists( $widgets_manager, 'register' ) || ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once YATOON_MENU_PATH . 'includes/integrations/elementor-widgets.php';
		foreach ( yatoon_elementor_widget_classes() as $class ) {
			$widgets_manager->register( new $class() );
		}
	}
);

/* ── Beaver Builder ───────────────────────────────────────────────────────── */

add_action(
	'init',
	static function () {
		if ( ! class_exists( 'FLBuilder' ) || ! class_exists( 'FLBuilderModule' ) || ! method_exists( 'FLBuilder', 'register_module' ) ) {
			return;
		}
		require_once YATOON_MENU_PATH . 'includes/integrations/beaver/class-yatoon-fl-module.php';
		foreach ( array_keys( yatoon_components() ) as $key ) {
			$file = YATOON_MENU_PATH . 'includes/integrations/beaver/yatoon-ordering-' . $key . '.php';
			if ( ! file_exists( $file ) ) {
				continue;
			}
			require_once $file;
			$class = 'Yatoon_FL_' . str_replace( '-', '_', ucwords( $key, '-' ) );
			if ( class_exists( $class ) ) {
				FLBuilder::register_module(
					$class,
					array(
						'general' => array(
							'title'    => __( 'General', 'yatoon-menu-online-ordering' ),
							'sections' => array(
								'about' => array(
									'title'  => __( 'Restaurant settings are managed under Yatoon Menu in the WordPress dashboard.', 'yatoon-menu-online-ordering' ),
									'fields' => array(),
								),
							),
						),
					)
				);
			}
		}
	}
);

/* ── Bricks ───────────────────────────────────────────────────────────────── */

add_action(
	'init',
	static function () {
		if ( ! class_exists( '\Bricks\Elements' ) || ! class_exists( '\Bricks\Element' ) || ! method_exists( '\Bricks\Elements', 'register_element' ) ) {
			return;
		}
		require_once YATOON_MENU_PATH . 'includes/integrations/bricks/class-yatoon-bricks-element.php';
		foreach ( array_keys( yatoon_components() ) as $key ) {
			$file = YATOON_MENU_PATH . 'includes/integrations/bricks/element-' . $key . '.php';
			if ( file_exists( $file ) ) {
				\Bricks\Elements::register_element( $file, 'yatoon-ordering-' . $key, 'Yatoon_Bricks_' . str_replace( '-', '_', ucwords( $key, '-' ) ) );
			}
		}
	},
	11
);

add_filter(
	'bricks/builder/i18n',
	static function ( $i18n ) {
		$i18n['yatoon'] = __( 'Yatoon Restaurant', 'yatoon-menu-online-ordering' );
		return $i18n;
	}
);

/* ── Divi 4 modules (also loaded by Divi 5's compatibility layer) ─────────── */

add_action(
	'et_builder_ready',
	static function () {
		if ( class_exists( 'ET_Builder_Module' ) ) {
			require_once YATOON_MENU_PATH . 'includes/integrations/divi-modules.php';
		}
	}
);

/* ── Brizy (third-party element API, Brizy 2.6+) ────────────────────────── */

require_once YATOON_MENU_PATH . 'includes/integrations/brizy.php';

/* ── WPBakery Page Builder: map the existing shortcodes ──────────────────── */

add_action(
	'vc_before_init',
	static function () {
		if ( ! function_exists( 'vc_map' ) ) {
			return;
		}
		foreach ( yatoon_components() as $key => $component ) {
			$params = yatoon_wpbakery_params( $key );
			vc_map(
				array(
					'name'                    => $component['title'],
					'base'                    => $component['shortcode'],
					'description'             => $component['description'],
					'category'                => __( 'Yatoon Restaurant', 'yatoon-menu-online-ordering' ),
					'icon'                    => 'dashicons dashicons-' . $component['dashicon'],
					'show_settings_on_create' => false,
					'params'                  => $params,
				)
			);
		}
	}
);

/**
 * WPBakery parameters for a component's widget options (they become shortcode attributes).
 *
 * @param string $key Component slug.
 * @return array
 */
function yatoon_wpbakery_params( $key ) {
	$params = array();
	foreach ( yatoon_component_attributes( $key ) as $name => $field ) {
		$param = array(
			'param_name'  => $name,
			'heading'     => $field['label'] ?? $name,
			'description' => $field['help'] ?? '',
			'group'       => 'colors' === ( $field['group'] ?? '' ) ? __( 'Colors', 'yatoon-menu-online-ordering' ) : '',
		);
		switch ( $field['type'] ?? 'text' ) {
			case 'toggle':
				$param += array(
					'type'  => 'checkbox',
					'value' => array( __( 'Yes', 'yatoon-menu-online-ordering' ) => '1' ),
				);
				break;
			case 'select':
				$param += array(
					'type'  => 'dropdown',
					'value' => array_flip( (array) ( $field['choices'] ?? array() ) ),
					'std'   => (string) ( $field['default'] ?? '' ),
				);
				break;
			case 'color':
				$param['type'] = 'colorpicker';
				break;
			default:
				$param['type'] = 'textfield';
		}
		if ( '' === $param['group'] ) {
			unset( $param['group'] );
		}
		$params[] = $param;
	}
	return $params;
}
