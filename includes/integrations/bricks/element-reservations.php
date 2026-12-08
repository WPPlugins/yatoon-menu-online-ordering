<?php
/**
 * Bricks element: reservations.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Yatoon_Bricks_Reservations' ) ) {
	class Yatoon_Bricks_Reservations extends Yatoon_Menu_Bricks_Element {
		public $name = 'yatoon-ordering-reservations';
		public $icon = 'ti-calendar';
		public $yatoon_component = 'reservations';
	}
}
