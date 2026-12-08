<?php
/**
 * Divi Builder modules. Loaded from the et_builder_ready hook only.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Yatoon_Menu_Divi_Module' ) ) {

	/** Renders one restaurant component. The Visual Builder shows a placeholder. */
	abstract class Yatoon_Menu_Divi_Module extends ET_Builder_Module {

		public $vb_support = 'partial';

		/** @var string Component slug from yatoon_components(). */
		protected $yatoon_component = '';

		protected $module_credits = array(
			'module_uri' => 'https://yatoon.com/menuorderingdemo/',
			'author'     => 'Yatoon',
			'author_uri' => 'https://yatoon.com',
		);

		public function init() {
			$component  = yatoon_component( $this->yatoon_component );
			$this->name = $component ? $component['title'] : 'Yatoon';
		}

		public function get_fields() {
			return array();
		}

		public function render( $attrs, $content = null, $render_slug = null ) {
			return yatoon_builder_render( $this->yatoon_component );
		}
	}

	class Yatoon_Divi_Menu extends Yatoon_Menu_Divi_Module {
		public $slug                = 'yatoon_ordering_menu';
		protected $yatoon_component = 'menu';
	}

	class Yatoon_Divi_Order_Status extends Yatoon_Menu_Divi_Module {
		public $slug                = 'yatoon_ordering_order_status';
		protected $yatoon_component = 'order-status';
	}

	class Yatoon_Divi_Reservations extends Yatoon_Menu_Divi_Module {
		public $slug                = 'yatoon_ordering_reservations';
		protected $yatoon_component = 'reservations';
	}

	class Yatoon_Divi_Kitchen extends Yatoon_Menu_Divi_Module {
		public $slug                = 'yatoon_ordering_kitchen';
		protected $yatoon_component = 'kitchen';
	}

	class Yatoon_Divi_Gift_Cards extends Yatoon_Menu_Divi_Module {
		public $slug                = 'yatoon_ordering_gift_cards';
		protected $yatoon_component = 'gift-cards';
	}

	foreach ( array_keys( yatoon_components() ) as $yatoon_divi_key ) {
		$yatoon_divi_class = 'Yatoon_Divi_' . str_replace( '-', '_', ucwords( $yatoon_divi_key, '-' ) );
		if ( class_exists( $yatoon_divi_class ) ) {
			new $yatoon_divi_class();
		}
	}
	unset( $yatoon_divi_key, $yatoon_divi_class );
}
