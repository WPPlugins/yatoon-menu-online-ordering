<?php
/**
 * Beaver Builder module: order-status.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Yatoon_FL_Order_Status' ) ) {
	class Yatoon_FL_Order_Status extends Yatoon_FL_Module {
		public $yatoon_component = 'order-status';
	}
}
