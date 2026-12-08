<?php
/**
 * Bricks element: order-status.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Yatoon_Bricks_Order_Status' ) ) {
	class Yatoon_Bricks_Order_Status extends Yatoon_Menu_Bricks_Element {
		public $name = 'yatoon-ordering-order-status';
		public $icon = 'ti-search';
		public $yatoon_component = 'order-status';
	}
}
