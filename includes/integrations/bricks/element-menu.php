<?php
/**
 * Bricks element: menu.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Yatoon_Bricks_Menu' ) ) {
	class Yatoon_Bricks_Menu extends Yatoon_Menu_Bricks_Element {
		public $name = 'yatoon-ordering-menu';
		public $icon = 'ti-menu-alt';
		public $yatoon_component = 'menu';
	}
}
