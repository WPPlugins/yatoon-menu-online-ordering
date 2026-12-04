<?php
/**
 * Brizy placeholder provider for the editor preview. Loaded only when Brizy's classes exist.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Brizy_Content_Providers_AbstractProvider' ) && ! class_exists( 'Yatoon_Brizy_Placeholder_Provider' ) ) {

	/** Provides {{yatoon_component}}: the server-rendered component for the Brizy editor preview. */
	class Yatoon_Brizy_Placeholder_Provider extends Brizy_Content_Providers_AbstractProvider {

		public function __construct() {
			$this->registerPlaceholderName(
				'yatoon_component',
				static function ( $name ) {
					return new Brizy_Content_Placeholders_Simple(
						'Yatoon restaurant component',
						$name,
						static function ( $context, $placeholder ) {
							unset( $context );
							$attrs = is_object( $placeholder ) && method_exists( $placeholder, 'getAttributes' ) ? (array) $placeholder->getAttributes() : array();
							$key   = sanitize_key( (string) ( $attrs['key'] ?? '' ) );
							return yatoon_brizy_preview_html( $key, yatoon_brizy_decode_atts( (string) ( $attrs['atts'] ?? '' ) ) );
						}
					);
				}
			);
		}
	}
}
