<?php
/**
 * Bricks base element for the restaurant components.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Yatoon_Menu_Bricks_Element' ) ) {
	/** Renders one restaurant component inside the element root. */
	abstract class Yatoon_Menu_Bricks_Element extends \Bricks\Element {

		public $category = 'yatoon';

		/** @var string Component slug from yatoon_components(). */
		public $yatoon_component = '';

		public function get_label() {
			$component = yatoon_component( $this->yatoon_component );
			return $component ? $component['title'] : 'Yatoon';
		}

		public function get_keywords() {
			return array( 'yatoon', 'restaurant', 'menu', 'order' );
		}

		public function set_controls() {
			$component                      = yatoon_component( $this->yatoon_component );
			$this->controls['yatoonAbout'] = array(
				'tab'     => 'content',
				'type'    => 'info',
				'content' => esc_html( ( $component ? $component['description'] . ' ' : '' ) . __( 'Dishes, hours and payments are managed under Yatoon Menu in the WordPress dashboard. Use one per page.', 'yatoon-menu-online-ordering' ) ),
			);
		}

		public function render() {
			echo '<div ' . $this->render_attributes( '_root' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bricks escapes root attributes.
			echo yatoon_builder_render( $this->yatoon_component ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Component markup is escaped where it is built.
			echo '</div>';
		}
	}
}
