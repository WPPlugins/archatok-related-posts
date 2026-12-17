<?php
/**
 * ArchaTok Related Posts widget.
 *
 * Contains only the widget class; registration happens below via
 * widgets_init. Renders only on singular views of the enabled post types,
 * matching the auto-append behavior.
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
 * ArchaTok Related Posts Widget.
 */
class Rpba_Related_Posts_Widget extends WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'rpba_related_posts_widget',
			esc_html__( 'ArchaTok Related Posts', 'archatok-related-posts' ),
			array(
				'description' => esc_html__( 'Display related posts anywhere using the ArchaTok Related Posts plugin settings.', 'archatok-related-posts' ),
			)
		);
	}

	/**
	 * Front-end display of the widget.
	 *
	 * @param array $args     Widget arguments (before_widget/after_widget).
	 * @param array $instance Saved widget values (unused: no per-instance fields).
	 */
	public function widget( $args, $instance ) {
		unset( $instance );

		$opts       = Rpba_Settings::get();
		$post_types = rpba_validate_post_types( $opts['rpba_post_types'] );

		// Match the auto-append behavior: only singular views of the enabled types.
		if ( empty( $post_types ) || ! is_singular( $post_types ) ) {
			return;
		}

		$post_id = get_the_ID();

		if ( ! rpba_can_display_for_post( get_post( $post_id ) ) || Rpba_Renderer::is_disabled_for_post( $post_id ) ) {
			return;
		}

		echo wp_kses_post( $args['before_widget'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kses_post used.
		echo wp_kses_post( Rpba_Renderer::render( $post_id, array(), 'widget' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kses_post used.
		echo wp_kses_post( $args['after_widget'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kses_post used.
	}

	/**
	 * Back-end widget form.
	 *
	 * @param array $instance Previously saved values.
	 */
	public function form( $instance ) {
		unset( $instance );
		echo '<p>' . esc_html__( 'This widget uses the global settings from Settings → ArchaTok Related Posts.', 'archatok-related-posts' ) . '</p>';
	}

	/**
	 * Sanitize widget form values on save.
	 *
	 * The widget has no user-configurable fields, so nothing is stored.
	 *
	 * @param array $new_instance New settings.
	 * @param array $old_instance Old settings.
	 * @return array Always an empty array (no stored fields).
	 */
	public function update( $new_instance, $old_instance ) {
		unset( $new_instance, $old_instance );

		return array();
	}
}
