<?php
/**
 * Gutenberg block for ArchaTok Related Posts.
 *
 * A server-rendered (dynamic) block: the editor previews the real output
 * via ServerSideRender, and the front end renders through the same shared
 * renderer as the shortcode. No build step; ES5 only.
 *
 * @package RPBA
 * @author  Archatok
 * @license GPL-2.0-or-later
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Block manager.
 */
class Rpba_Block {

	/**
	 * Register the dynamic block.
	 *
	 * @return void
	 */
	public static function register() {
		register_block_type(
			'archatok/related-posts',
			array(
				'api_version'     => 2,
				'editor_script'   => 'rpba-block-editor',
				'editor_style'    => 'rpba-style',
				'attributes'      => array(
					'count'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'layout' => array(
						'type'    => 'string',
						'default' => '',
					),
					'title'  => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	/**
	 * Server-side render callback.
	 *
	 * Block attributes mirror the shortcode attributes and pass through the
	 * same validated override pipeline.
	 *
	 * @param array $attributes Block attributes.
	 * @return string Section HTML.
	 */
	public static function render( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();

		$raw = array(
			'count'  => isset( $attributes['count'] ) ? $attributes['count'] : '',
			'layout' => isset( $attributes['layout'] ) ? $attributes['layout'] : '',
			'title'  => isset( $attributes['title'] ) ? $attributes['title'] : '',
		);

		$override = Rpba_Renderer::validate_override( $raw );

		return Rpba_Renderer::render( get_the_ID(), $override, 'block' );
	}

	/**
	 * Enqueue the block editor registration script (editor only).
	 *
	 * @return void
	 */
	public static function enqueue_editor_assets() {
		// BUG-08: the editor preview must be styled — enqueue the shared
		// stylesheet for the ServerSideRender preview output.
		wp_enqueue_style(
			'rpba-style',
			RPBA_PLUGIN_URL . 'assets/css/rpba-style.css',
			array(),
			RPBA_VERSION
		);

		wp_enqueue_script(
			'rpba-block-editor',
			RPBA_PLUGIN_URL . 'assets/js/rpba-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-components' ),
			RPBA_VERSION,
			true
		);

		// Register the script translations with the plugin text domain.
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'rpba-block-editor', 'archatok-related-posts' );
		}
	}
}
add_action( 'init', array( 'Rpba_Block', 'register' ), 20 );
add_action( 'enqueue_block_editor_assets', array( 'Rpba_Block', 'enqueue_editor_assets' ) );
