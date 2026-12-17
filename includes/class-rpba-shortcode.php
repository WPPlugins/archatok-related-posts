<?php
/**
 * Shortcode [rpba_related_posts] for ArchaTok Related Posts.
 *
 * Maintains backward compatibility with the 1.1.x attributes (count,
 * layout, title) and adds layout values for the two new layouts.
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
 * Register the shortcode.
 *
 * @return void
 */
function rpba_register_shortcode() {
	add_shortcode( 'rpba_related_posts', 'rpba_shortcode_handler' );
}
add_action( 'init', 'rpba_register_shortcode' );

/**
 * Shortcode handler: [rpba_related_posts count="5" layout="grid" title="Related Posts"]
 *
 * Attribute overrides are stored in the container markup and echoed back
 * by the frontend during AJAX pagination, so every page uses the same
 * count/layout/title as the initial render.
 *
 * @param array $atts Shortcode attributes.
 * @return string Related posts HTML.
 */
function rpba_shortcode_handler( $atts ) {
	$atts = shortcode_atts(
		array(
			'count'  => '',
			'layout' => '',
			'title'  => '',
		),
		$atts,
		'rpba_related_posts'
	);

	$raw = array();

	if ( '' !== $atts['count'] ) {
		$raw['count'] = $atts['count'];
	}

	if ( '' !== $atts['layout'] ) {
		$raw['layout'] = sanitize_key( $atts['layout'] );
	}

	if ( '' !== $atts['title'] ) {
		$raw['title'] = sanitize_text_field( $atts['title'] );
	}

	// Only non-empty, validated overrides reach the renderer.
	$override = Rpba_Renderer::validate_override( $raw );

	if ( empty( $override ) ) {
		$override = array();
	}

	return Rpba_Renderer::render( get_the_ID(), $override, 'shortcode' );
}
