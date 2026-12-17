<?php
/**
 * ArchaTok Related Posts
 *
 * Lightweight, privacy-friendly contextual related posts: scored relevance
 * matching, four responsive layouts, block/shortcode/widget/auto placement,
 * bounded caching, and accessible AJAX pagination.
 *
 * Provenance note: developed from the same original codebase as the author's
 * earlier "Zyonix Related Posts" project (see CODE-PROVENANCE.md shipped with
 * the development documentation). Original branding: Archatok.
 *
 * @package   RPBA
 * @author    Archatok
 * @license   GPL-2.0-or-later
 * @link      https://archatok.com/plugins/archatok-related-posts
 *
 * Plugin Name:       ArchaTok Related Posts
 * Plugin URI:        https://archatok.com/plugins/archatok-related-posts
 * Description:       Show genuinely relevant posts after your content — scored matching, 4 layouts, Load More, shortcode, block and widget.
 * Version:           1.2.2
 * Author:            ArchaTok
 * Author URI:        https://archatok.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       archatok-related-posts
 * Domain Path:       /languages
 * Requires at least: 5.6
 * Requires PHP:      7.4
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/*
 * Migration guard (1.2.1 → 1.2.2): this release renames the plugin folder
 * and the main file. During a manual upgrade both copies can be present.
 * Every rpba_* identifier is shared between the two versions, and the
 * released 1.2.1 main file carries no guard of its own, so two safeguards
 * apply here:
 *
 * 1. PHP declares unconditional top-level functions at file compile time,
 *    so an early `return` alone cannot prevent redeclaration — every
 *    function declaration therefore lives in includes/rpba-bootstrap.php,
 *    which is only compiled when the require below actually runs. When the
 *    legacy copy is loaded first, this file stays inert (no redeclare).
 *
 * 2. If this renamed copy is about to be activated while the legacy copy
 *    is still running, activation is refused with actionable guidance:
 *    WordPress stores active plugins alphabetically, so keeping both
 *    active would make this renamed copy load BEFORE the legacy copy on
 *    the next request, and the unguarded legacy file would fatal. Blocking
 *    activation leaves the site on 1.2.1 until the admin deactivates it —
 *    all settings, widget instances and per-post selections carry over.
 */
if ( defined( 'RPBA_VERSION' ) ) {
	if ( '1.2.2' !== RPBA_VERSION ) {
		wp_die(
			esc_html__( 'ArchaTok Related Posts (1.2.2) cannot be activated while the previous "Related Posts by ArchaTok" (1.2.1) copy is still active. Deactivate it on the Plugins screen first — all settings, widget instances and per-post selections carry over automatically.', 'archatok-related-posts' ),
			esc_html__( 'ArchaTok Related Posts — activation blocked', 'archatok-related-posts' ),
			array( 'response' => 500 )
		);
	}
	return; // Defensive: an identical-version double include never declares twice.
}

define( 'RPBA_VERSION', '1.2.2' );
define( 'RPBA_SCHEMA_VERSION', 2 );
define( 'RPBA_PLUGIN_FILE', __DIR__ . '/archatok-related-posts.php' );
define( 'RPBA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RPBA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Hard upper bound for the paginatable related-posts pool.
 */
define( 'RPBA_MAX_POOL_SIZE', 100 );

/**
 * Hard upper bound for the scored candidate pool examined per source post.
 */
define( 'RPBA_MAX_CANDIDATES', 200 );

/**
 * Hard upper bound for the offset accepted by the AJAX endpoint.
 */
define( 'RPBA_MAX_OFFSET', 1000 );

/**
 * Hard upper bound for shortcode/block override "count" values.
 */
define( 'RPBA_MAX_COUNT', 20 );

require_once RPBA_PLUGIN_DIR . 'includes/rpba-bootstrap.php';
