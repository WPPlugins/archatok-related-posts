<?php
/**
 * ArchaTok Related Posts — bootstrap.
 *
 * Loaded (once) by the main plugin file only when no other copy of this
 * plugin is already active. Contains the module requires, hook
 * registrations and the activation/deactivation routines.
 *
 * This file exists because PHP declares unconditional top-level functions
 * at file COMPILE time: an early `return` in the main plugin file cannot
 * prevent redeclaration when the legacy 1.2.1 copy is loaded in the same
 * request. Gating this require behind the loader guard does.
 *
 * @package RPBA
 * @author  Archatok
 * @license GPL-2.0-or-later
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

// This file must be loaded through the main plugin file (loader guard).
if ( ! defined( 'RPBA_PLUGIN_FILE' ) ) {
	die;
}

/*
 * i18n NOTE: there is deliberately NO load_plugin_textdomain() call here.
 * Since WordPress 4.6, translations for WordPress.org-hosted plugins load
 * automatically (just-in-time), and Plugin Check reports the manual call as
 * a discouraged function. All strings use the 'archatok-related-posts'
 * text domain.
 */

// Shared helpers (loaded first: other modules depend on them).
require_once RPBA_PLUGIN_DIR . 'includes/rpba-helpers.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-word-count.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-settings.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-relevance-engine.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-renderer.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-content-placement.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-shortcode.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-block.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-ajax.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-meta-box.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-admin-page.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-assets.php';
require_once RPBA_PLUGIN_DIR . 'includes/class-rpba-related-posts-widget.php';

// =========================================================================
// SETTINGS CACHE CONSISTENCY
// =========================================================================

/**
 * Keep the per-blog settings cache consistent when the option is updated
 * within the same request (e.g. programmatic saves).
 *
 * @return void
 */
function rpba_settings_updated_clear_cache() {
	Rpba_Settings::reset();
}
add_action( 'update_option_rpba_settings', 'rpba_settings_updated_clear_cache' );
add_action( 'add_option_rpba_settings', 'rpba_settings_updated_clear_cache' );

// =========================================================================
// WIDGET REGISTRATION
// =========================================================================

/**
 * Register the ArchaTok Related Posts widget.
 *
 * @return void
 */
function rpba_register_widget() {
	register_widget( 'Rpba_Related_Posts_Widget' );
}
add_action( 'widgets_init', 'rpba_register_widget' );

// =========================================================================
// ACTIVATION / DEACTIVATION
// =========================================================================

/**
 * Seed default options (and run the settings migration) on activation.
 *
 * On multisite network activation the defaults are seeded for every site
 * (up to 100 sites — larger networks rely on the lazy fallback in
 * Rpba_Settings::get(), which serves defaults until each site saves once,
 * so behavior is identical either way).
 *
 * @param bool $network_wide True when the plugin was network-activated.
 * @return void
 */
function rpba_activate( $network_wide ) {
	Rpba_Settings::seed_defaults();
	rpba_schedule_cache_prune();

	if ( $network_wide && is_multisite() ) {
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 101,
			)
		);

		// Guard very large networks: Rpba_Settings::get() covers missing options lazily.
		if ( count( $site_ids ) <= 100 ) {
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				Rpba_Settings::seed_defaults();
				rpba_schedule_cache_prune();
				restore_current_blog();
			}
		}
	}
}
register_activation_hook( RPBA_PLUGIN_FILE, 'rpba_activate' );

/**
 * Invalidate cached results on plugin deactivation.
 *
 * @param bool $network_wide True when the plugin was network-deactivated.
 * @return void
 */
function rpba_deactivate( $network_wide ) {
	unset( $network_wide );
	rpba_unschedule_cache_prune();
	rpba_bump_cache_salt();
}
register_deactivation_hook( RPBA_PLUGIN_FILE, 'rpba_deactivate' );
