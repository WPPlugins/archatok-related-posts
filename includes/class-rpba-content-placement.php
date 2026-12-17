<?php
/**
 * Content placement (auto-append before/after the post content).
 *
 * Duplicate-proof by design: the shortcode/block detection runs BEFORE
 * do_shortcode()/do_blocks() (the_content priority 9), and the auto-append
 * runs at priority 99 with an append-once guard per post per request.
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
 * Detect whether the raw post content contains the shortcode or the block.
 *
 * Runs at the_content priority 8 — BEFORE do_blocks() at 9 and do_shortcode() at 11 (once
 * tags are replaced by HTML, detection on the filtered content no longer
 * works; running at 8 also matches the shortcode detection order.)
 *
 * @param string $content Post content.
 * @return string Unmodified content.
 */
function rpba_detect_embedded_display( $content ) {
	if ( ! is_string( $content ) || '' === $content ) {
		return $content;
	}

	$has_shortcode = has_shortcode( $content, 'rpba_related_posts' );
	$has_block     = function_exists( 'has_block' ) && has_block( 'archatok/related-posts', $content );

	$post_id = get_the_ID();

	if ( $post_id ) {
		/*
		 * Record presence for the LATEST raw pass of this post (set AND
		 * cleared): the auto-append filter later in the same chain consults
		 * this flag. Keeping only the latest pass prevents a stale flag from
		 * suppressing auto-append when a page builder re-filters modified
		 * content without the shortcode/block.
		 */
		$state                                       = &rpba_render_state();
		$state['content_override'][ (int) $post_id ] = ( $has_shortcode || $has_block );
	}

	return $content;
}
add_filter( 'the_content', 'rpba_detect_embedded_display', 8 );

/**
 * Auto-append related posts before or after the main post content.
 *
 * Honors: the placement setting, the per-post disable flag, the embedded
 * shortcode/block detection, the append-once guard, and safe contexts only
 * (main query, in the loop, singular view of an enabled type, not a feed,
 * not an embed, not a REST response).
 *
 * @param string $content The original post content.
 * @return string Content with related posts placed (or unchanged).
 */
function rpba_auto_place_related_posts( $content ) {
	if ( ! is_string( $content ) ) {
		return $content;
	}

	$opts = Rpba_Settings::get();

	if ( 'none' === $opts['rpba_placement'] ) {
		return $content;
	}

	// Feeds, embeds and REST responses must never contain interactive markup.
	if ( is_feed() || is_embed() || ( function_exists( 'wp_is_rest_request' ) && wp_is_rest_request() ) ) {
		return $content;
	}

	$post_id = get_the_ID();

	if ( ! $post_id ) {
		return $content;
	}

	$state = &rpba_render_state();
	$key   = (int) $post_id;

	// The author placed the shortcode/block in this post — respect that.
	if ( ! empty( $state['content_override'][ $key ] ) ) {
		return $content;
	}

	// Already appended once for this post in this request — never again.
	if ( ! empty( $state['auto_appended'][ $key ] ) ) {
		return $content;
	}

	$types = rpba_validate_post_types( $opts['rpba_post_types'] );

	if ( empty( $types ) || ! is_singular( $types ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}

	if ( ! rpba_can_display_for_post( get_post( $post_id ) ) ) {
		return $content;
	}

	if ( Rpba_Renderer::is_disabled_for_post( $post_id ) ) {
		return $content;
	}

	$html = Rpba_Renderer::render( $post_id, array(), 'auto' );

	if ( '' === $html ) {
		return $content;
	}

	$state['auto_appended'][ $key ] = true;

	return ( 'before' === $opts['rpba_placement'] ) ? $html . $content : $content . $html;
}
add_filter( 'the_content', 'rpba_auto_place_related_posts', 99 );
