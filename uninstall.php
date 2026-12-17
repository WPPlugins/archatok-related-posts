<?php
/**
 * ArchaTok Related Posts uninstall routine.
 *
 * WordPress calls this file directly — it does NOT load the main plugin
 * file, so the full plugin bootstrap is never executed during uninstall.
 *
 * Cleanup scope (BUG-10):
 *  - plugin-owned options: rpba_settings, rpba_cache_salt, widget instance;
 *  - plugin-owned post meta: all _rpba_* keys (bulk prepared delete);
 *  - plugin-owned cache entries: rpba_q_* transients AND their timeout
 *    rows (both LIKE patterns are required — the timeout rows live under
 *    a different prefix than the transient rows themselves).
 *
 * Object-cache note: when a persistent object cache is active, transients
 * are stored in the cache backend rather than the options table; the SQL
 * cleanup below then finds no rows and the cached entries simply live out
 * their TTL (bounded, never longer than the configured cache hours) — a
 * cache flush removes them immediately.
 *
 * Multisite note: on network-wide removal every site of the network (up to
 * 100) is cleaned. Networks with MORE than 100 sites deliberately skip the
 * per-site loop to avoid an unbounded request — plugin data on those sites
 * is inert once the plugin is deleted and expires via the cache TTL. The
 * complete per-site manual cleanup procedure (options, post meta and
 * transients, including the orphaned-timeout-row and persistent-object-cache
 * caveats) is documented in the readme.txt FAQ entry "What happens on
 * uninstall for very large multisite networks?" — keep that FAQ as the
 * single authoritative reference; do not re-inline WP-CLI commands here.
 *
 * @package RPBA
 *
 * @see https://developer.wordpress.org/plugins/plugin-basics/uninstall-methods/
 */

// Security: block direct access — WordPress sets this constant before calling.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	die;
}

/**
 * Remove all plugin data from the current site.
 *
 * @return void
 */
function rpba_uninstall_cleanup_site() {
	global $wpdb;

	delete_option( 'rpba_settings' );
	delete_option( 'rpba_cache_salt' );
	delete_option( 'widget_rpba_related_posts_widget' );

	// Remove ALL plugin-owned transients (query cache, admin notices) AND
	// their timeout rows — every plugin transient lives under the rpba_
	// namespace, so two LIKE patterns cover values and timeouts.
	$like_t       = $wpdb->esc_like( '_transient_rpba_' ) . '%';
	$like_timeout = $wpdb->esc_like( '_transient_timeout_rpba_' ) . '%';

	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- bulk transient cleanup, no WP API exists for LIKE deletes.
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_t,
			$like_timeout
		)
	);

	// Remove post-level meta (disable flag, manual selections, exclusions).
	$meta_like = $wpdb->esc_like( '_rpba_' ) . '%';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $meta_like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- bulk meta cleanup, no WP API exists for LIKE deletes.
}

rpba_uninstall_cleanup_site();

/*
 * Multisite: when the plugin was network-deleted, uninstall.php runs in the
 * context of a single site. Iterate the network and clean every site.
 * Deliberate bound: networks above 100 sites are skipped (see file header).
 */
if ( is_multisite() ) {
	$rpba_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 101,
		)
	);

	if ( count( $rpba_site_ids ) <= 100 ) {
		foreach ( $rpba_site_ids as $rpba_site_id ) {
			switch_to_blog( $rpba_site_id );
			rpba_uninstall_cleanup_site();
			restore_current_blog();
		}
	}
}
