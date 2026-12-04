<?php
/**
 * Beaver Builder module output.
 *
 * @package Yatoon_Menu
 * @var Yatoon_FL_Module $module
 */

defined( 'ABSPATH' ) || exit;

echo yatoon_builder_render( $module->yatoon_component ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Component markup is escaped where it is built.
