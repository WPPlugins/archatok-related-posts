<?php
/**
 * Asset management for ArchaTok Related Posts.
 *
 * Frontend CSS/JS are registered early but enqueued only when a related
 * posts section actually rendered (conditional loading). The script uses
 * the defer strategy on WordPress 6.3+ with a classic footer fallback.
 * Frontend JavaScript is vanilla (no jQuery dependency).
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
 * Asset manager.
 */
class Rpba_Assets {

	/**
	 * Register (but do not enqueue) the frontend stylesheet and script.
	 *
	 * @return void
	 */
	public static function register() {
		if ( wp_doing_ajax() ) {
			return;
		}

		/*
		 * Handles are registered in admin context too (BUG-08): the block
		 * editor enqueues rpba-style for the ServerSideRender preview.
		 * Nothing is enqueued unconditionally — enqueueing stays conditional
		 * (see maybe_head_enqueue/maybe_enqueue).
		 */

		wp_register_style(
			'rpba-style',
			RPBA_PLUGIN_URL . 'assets/css/rpba-style.css',
			array(),
			RPBA_VERSION
		);

		// WordPress 6.3+ accepts an args array for the defer strategy.
		if ( version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ) {
			wp_register_script(
				'rpba-script',
				RPBA_PLUGIN_URL . 'assets/js/rpba-script.js',
				array(),
				RPBA_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		} else {
			wp_register_script(
				'rpba-script',
				RPBA_PLUGIN_URL . 'assets/js/rpba-script.js',
				array(),
				RPBA_VERSION,
				true
			);
		}
	}

	/**
	 * Predictively enqueue the stylesheet in the HEAD for the dominant
	 * render case (PERF-02).
	 *
	 * On singular views of enabled post types with automatic placement
	 * enabled, the section will render in the great majority of cases.
	 * Enqueueing here puts the <link> in <head>, preventing the flash of
	 * unstyled content a footer-only stylesheet causes. The footer
	 * conditional enqueue remains the fallback for unpredictable contexts
	 * (shortcode/block/widget on archives or with placement disabled).
	 *
	 * @return void
	 */
	public static function maybe_head_enqueue() {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}

		/*
		 * NOTE: wp_enqueue_scripts fires inside wp_head() — AFTER the main
		 * content has rendered — so rpba_section_was_rendered() is already
		 * true here for rendered sections. That check belongs to the FOOTER
		 * fallback (maybe_enqueue) only; this head prediction must run
		 * unconditionally for its predicted case, before the styles print
		 * at wp_head priority 8.
		 */
		$opts  = Rpba_Settings::get();
		$types = rpba_validate_post_types( $opts['rpba_post_types'] );

		if ( empty( $types ) || 'none' === $opts['rpba_placement'] ) {
			return;
		}

		// is_singular() works during wp_enqueue_scripts (main query is set).
		if ( ! is_singular( $types ) || ! is_main_query() ) {
			return;
		}

		wp_enqueue_style( 'rpba-style' );
	}

	/**
	 * Enqueue the registered assets when, and only when, the plugin
	 * rendered something on this page.
	 *
	 * Hooked to wp_footer at priority 5 (after content render, before the
	 * footer scripts print at priority 20).
	 *
	 * @return void
	 */
	public static function maybe_enqueue() {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}

		$force = apply_filters( 'rpba_always_enqueue_assets', false );

		if ( ! $force && ! rpba_section_was_rendered() ) {
			return;
		}

		wp_enqueue_style( 'rpba-style' );

		if ( $force || rpba_load_more_was_rendered() ) {
			wp_enqueue_script( 'rpba-script' );

			wp_localize_script(
				'rpba-script',
				'rpba_ajax',
				array(
					'ajax_url'     => admin_url( 'admin-ajax.php' ),
					'nonce'        => wp_create_nonce( 'rpba_load_more_nonce' ),
					'error_text'   => __( 'Something went wrong. Please try again.', 'archatok-related-posts' ),
					/* translators: %d: Number of newly loaded related posts. */
					'loaded_text'  => __( '%d more related posts loaded.', 'archatok-related-posts' ),
					'end_text'     => __( 'All related posts loaded.', 'archatok-related-posts' ),
					'refresh_text' => __( 'The related posts list was refreshed.', 'archatok-related-posts' ),
				)
			);
		}
	}

	/**
	 * Enqueue admin styles for the plugin settings page.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_admin( $hook ) {
		if ( 'settings_page_rpba_related_posts' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'rpba-admin-style',
			RPBA_PLUGIN_URL . 'assets/css/rpba-admin-style.css',
			array(),
			RPBA_VERSION
		);
	}
}
add_action( 'wp_enqueue_scripts', array( 'Rpba_Assets', 'register' ) );
add_action( 'wp_enqueue_scripts', array( 'Rpba_Assets', 'maybe_head_enqueue' ), 99 );
add_action( 'wp_footer', array( 'Rpba_Assets', 'maybe_enqueue' ), 5 );
add_action( 'admin_enqueue_scripts', array( 'Rpba_Assets', 'enqueue_admin' ) );
