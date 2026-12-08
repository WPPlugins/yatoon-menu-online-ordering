<?php
/**
 * Bricks element: kitchen.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Yatoon_Bricks_Kitchen' ) ) {
	class Yatoon_Bricks_Kitchen extends Yatoon_Menu_Bricks_Element {
		public $name = 'yatoon-ordering-kitchen';
		public $icon = 'ti-layout-grid2';
		public $yatoon_component = 'kitchen';
	}
}
