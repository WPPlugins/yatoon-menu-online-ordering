<?php
/**
 * Beaver Builder module: reservations.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Yatoon_FL_Reservations' ) ) {
	class Yatoon_FL_Reservations extends Yatoon_FL_Module {
		public $yatoon_component = 'reservations';
	}
}
