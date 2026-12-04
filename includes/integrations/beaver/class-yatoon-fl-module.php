<?php
/**
 * Beaver Builder base module. Each component has its own file because Beaver Builder
 * derives a module's slug from the file that defines its class (yatoon-ordering-*.php).
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Yatoon_FL_Module' ) ) {
	/** Renders one restaurant component; markup comes from includes/frontend.php. */
	abstract class Yatoon_FL_Module extends FLBuilderModule {

		/** @var string Component slug from yatoon_components(). */
		public $yatoon_component = '';

		public function __construct() {
			$component = yatoon_component( $this->yatoon_component );
			parent::__construct(
				array(
					'name'            => $component ? $component['title'] : 'Yatoon',
					'description'     => $component ? $component['description'] : '',
					'category'        => __( 'Yatoon Restaurant', 'yatoon-menu-online-ordering' ),
					'dir'             => YATOON_MENU_PATH . 'includes/integrations/beaver/',
					'url'             => YATOON_MENU_URL . 'includes/integrations/beaver/',
					'partial_refresh' => true,
				)
			);
		}
	}
}
