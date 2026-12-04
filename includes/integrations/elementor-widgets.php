<?php
/**
 * Elementor widgets. Loaded from the elementor/widgets/register hook only.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Yatoon_Elementor_Widget' ) ) {

	/** Shared widget: renders one restaurant component. */
	abstract class Yatoon_Elementor_Widget extends \Elementor\Widget_Base {

		/** @var string Component slug from yatoon_components(). */
		protected $yatoon_component = '';

		public function get_name() {
			return 'yatoon-ordering-' . $this->yatoon_component;
		}

		public function get_title() {
			$component = yatoon_component( $this->yatoon_component );
			return $component ? $component['title'] : 'Yatoon';
		}

		public function get_icon() {
			$component = yatoon_component( $this->yatoon_component );
			return $component ? $component['eicon'] : 'eicon-cart';
		}

		public function get_categories() {
			return array( 'yatoon' );
		}

		public function get_keywords() {
			return array( 'yatoon', 'restaurant', 'menu', 'order', str_replace( '-', ' ', $this->yatoon_component ) );
		}

		protected function register_controls() {
			$component = yatoon_component( $this->yatoon_component );
			$this->start_controls_section(
				'yatoon_about',
				array(
					'label' => esc_html__( 'Restaurant', 'yatoon-menu-online-ordering' ),
					'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
				)
			);
			$this->add_control(
				'yatoon_note',
				array(
					'type'            => \Elementor\Controls_Manager::RAW_HTML,
					'raw'             => esc_html( ( $component ? $component['description'] . ' ' : '' ) . __( 'Dishes, hours and payments are managed under Yatoon Menu in the WordPress dashboard. Use one per page.', 'yatoon-menu-online-ordering' ) ),
					'content_classes' => 'elementor-descriptor',
				)
			);
			foreach ( yatoon_component_attributes( $this->yatoon_component ) as $name => $field ) {
				$this->add_control( 'yatoon_' . $name, $this->yatoon_control_args( $field ) );
			}
			$this->end_controls_section();
		}

		/**
		 * Elementor control for one widget option.
		 *
		 * @param array $field Option definition from yatoon_component_attributes().
		 * @return array
		 */
		protected function yatoon_control_args( $field ) {
			$args = array(
				'label'       => $field['label'] ?? '',
				'description' => $field['help'] ?? '',
			);
			switch ( $field['type'] ?? 'text' ) {
				case 'toggle':
					return $args + array(
						'type'         => \Elementor\Controls_Manager::SWITCHER,
						'return_value' => 'yes',
						'default'      => '',
					);
				case 'select':
					return $args + array(
						'type'    => \Elementor\Controls_Manager::SELECT,
						'options' => (array) ( $field['choices'] ?? array() ),
						'default' => (string) ( $field['default'] ?? '' ),
					);
				case 'number':
					return $args + array(
						'type'    => \Elementor\Controls_Manager::NUMBER,
						'min'     => (int) ( $field['min'] ?? 0 ),
						'max'     => (int) ( $field['max'] ?? 2400 ),
						'step'    => 10,
						'default' => (int) ( $field['default'] ?? 0 ),
					);
				case 'color':
					return $args + array(
						'type'    => \Elementor\Controls_Manager::COLOR,
						'alpha'   => false,
						'global'  => array( 'active' => false ),
						'default' => '',
					);
				default:
					return $args + array(
						'type'        => \Elementor\Controls_Manager::TEXT,
						'label_block' => true,
						'default'     => '',
					);
			}
		}

		protected function render() {
			$settings = $this->get_settings_for_display();
			$atts     = array();
			foreach ( array_keys( yatoon_component_attributes( $this->yatoon_component ) ) as $name ) {
				if ( isset( $settings[ 'yatoon_' . $name ] ) ) {
					$atts[ $name ] = $settings[ 'yatoon_' . $name ];
				}
			}
			echo yatoon_builder_render( $this->yatoon_component, $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Component markup is escaped where it is built.
		}
	}

	class Yatoon_Elementor_Menu extends Yatoon_Elementor_Widget {
		protected $yatoon_component = 'menu';
	}

	class Yatoon_Elementor_Order_Status extends Yatoon_Elementor_Widget {
		protected $yatoon_component = 'order-status';
	}

	class Yatoon_Elementor_Reservations extends Yatoon_Elementor_Widget {
		protected $yatoon_component = 'reservations';
	}

	class Yatoon_Elementor_Kitchen extends Yatoon_Elementor_Widget {
		protected $yatoon_component = 'kitchen';
	}

	class Yatoon_Elementor_Gift_Cards extends Yatoon_Elementor_Widget {
		protected $yatoon_component = 'gift-cards';
	}
}

/**
 * Widget classes for the components available in this edition.
 *
 * @return string[]
 */
function yatoon_elementor_widget_classes() {
	$classes = array();
	foreach ( array_keys( yatoon_components() ) as $key ) {
		$class = 'Yatoon_Elementor_' . str_replace( '-', '_', ucwords( $key, '-' ) );
		if ( class_exists( $class ) ) {
			$classes[] = $class;
		}
	}
	return $classes;
}
