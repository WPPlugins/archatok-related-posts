<?php
/**
 * Shared helper functions for ArchaTok Related Posts.
 *
 * Small, stateless utilities reused across modules: per-request render
 * state, cache salt handling, validated post types, public-post checks and
 * two-phase post fetching.
 *
 * @package RPBA
 * @author  Archatok
 * @license GPL-2.0-or-later
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

// =========================================================================
// PER-REQUEST RENDER STATE
// =========================================================================

/**
 * Return the shared per-request render state, by reference.
 *
 * Tracks whether the shortcode/block is present in the raw content
 * (detected BEFORE do_shortcode/do_blocks run), whether the section was
 * already auto-appended to a post (duplicate-proofing), and whether a
 * section / Load More button was rendered (conditional asset loading).
 *
 * @return array Reference to the shared state array.
 */
function &rpba_render_state() {
	static $state = array(
		'content_override'   => array(),
		'auto_appended'      => array(),
		'section_rendered'   => false,
		'load_more_rendered' => false,
	);

	return $state;
}

/**
 * Whether any related-posts section was rendered during this request.
 *
 * @return bool True when at least one section was rendered.
 */
function rpba_section_was_rendered() {
	$state = &rpba_render_state();

	return ! empty( $state['section_rendered'] );
}

/**
 * Whether a Load More button was rendered during this request.
 *
 * @return bool True when at least one Load More button was rendered.
 */
function rpba_load_more_was_rendered() {
	$state = &rpba_render_state();

	return ! empty( $state['load_more_rendered'] );
}

// =========================================================================
// CACHE SALT
// =========================================================================

/**
 * Whether the lightweight query cache is enabled.
 *
 * @return bool True when the plugin's query cache should be used.
 */
function rpba_query_cache_enabled() {
	$opts = Rpba_Settings::get();

	return ! empty( $opts['rpba_cache_enabled'] ) && (bool) apply_filters( 'rpba_enable_query_cache', true );
}

/**
 * Cache lifetime in hours (settings-driven, filterable).
 *
 * @return int TTL in seconds, minimum 60.
 */
function rpba_query_cache_ttl() {
	$opts  = Rpba_Settings::get();
	$hours = max( 1, min( 168, absint( $opts['rpba_cache_hours'] ) ) );

	return max( 60, (int) apply_filters( 'rpba_query_cache_ttl', $hours * HOUR_IN_SECONDS ) );
}

/**
 * Return the current cache salt (self-healing when missing).
 *
 * The salt is part of every cache key; bumping it instantly invalidates
 * all cached results without enumerating keys.
 *
 * FIX-01: with the query cache disabled there are no cache keys to
 * invalidate, and rpba_bump_cache_salt() would generate randomness it
 * cannot persist (it only writes the option when caching is on) — every
 * call returned a fresh salt. A stable placeholder is returned instead so
 * every salt-derived value stays deterministic across requests.
 *
 * @return string Current salt.
 */
function rpba_get_cache_salt() {
	$salt = get_option( 'rpba_cache_salt', '' );

	if ( ! is_string( $salt ) || '' === $salt ) {
		if ( ! rpba_query_cache_enabled() ) {
			return 'rpba-cache-disabled';
		}

		return rpba_bump_cache_salt();
	}

	return $salt;
}

/**
 * Bump the cache salt, invalidating every cached related-posts result.
 *
 * @return string The new salt.
 */
function rpba_bump_cache_salt() {
	$new_salt = md5( uniqid( '', true ) );

	if ( rpba_query_cache_enabled() ) {
		update_option( 'rpba_cache_salt', $new_salt );
	}

	return $new_salt;
}

/**
 * Invalidate the query cache when a post is saved.
 *
 * @param int     $post_id Saved post ID.
 * @param WP_Post $post    Saved post object.
 * @return void
 */
function rpba_bump_cache_on_save_post( $post_id, $post ) {
	// Revisions and autosaves never appear in the public query results.
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	/*
	 * Only content of enabled post types can change relevance results or
	 * pool composition — avoid invalidating the whole cache for unrelated
	 * post types (PERF-01: avoid unnecessary invalidation events).
	 */
	$opts  = Rpba_Settings::get();
	$types = rpba_validate_post_types( $opts['rpba_post_types'] );

	if ( empty( $types ) || ! in_array( $post->post_type, $types, true ) ) {
		return;
	}

	rpba_bump_cache_salt();
}
add_action( 'save_post', 'rpba_bump_cache_on_save_post', 10, 2 );

/**
 * Invalidate the query cache when a post is deleted.
 *
 * @param int $post_id Deleted post ID.
 * @return void
 */
function rpba_bump_cache_on_deleted_post( $post_id ) {
	unset( $post_id );
	rpba_bump_cache_salt();
}
add_action( 'deleted_post', 'rpba_bump_cache_on_deleted_post' );

/**
 * Invalidate the query cache when a post's terms change.
 *
 * @param int    $post_id  Post ID.
 * @param array  $terms    Term names/slugs/IDs (unused).
 * @param array  $tt_ids   Term taxonomy IDs (unused).
 * @param string $taxonomy Taxonomy name.
 * @return void
 */
function rpba_bump_cache_on_set_object_terms( $post_id, $terms, $tt_ids, $taxonomy ) {
	$taxonomy = (string) $taxonomy;

	/*
	 * Only matched taxonomies influence scoring/candidate narrowing.
	 * (PERF-01: avoid unnecessary invalidation events.) The action passes
	 * (post_id, terms, tt_ids, taxonomy) — the taxonomy is the FOURTH arg.
	 */
	if ( ! in_array( $taxonomy, Rpba_Relevance_Engine::match_taxonomies( Rpba_Settings::get() ), true ) ) {
		return;
	}

	rpba_bump_cache_salt();
}
add_action( 'set_object_terms', 'rpba_bump_cache_on_set_object_terms', 10, 4 );

/**
 * Invalidate the query cache when the comment count changes.
 *
 * @param int $post_id Post ID.
 * @return void
 */


// =========================================================================
// VALIDATION HELPERS
// =========================================================================

/**
 * Validate and normalize a list of post type slugs.
 *
 * Only currently registered, public post types survive. This prevents
 * manipulated option values or override payloads from querying non-public
 * content (e.g. private CPTs).
 *
 * @param mixed $types Raw post type list.
 * @return string[] Validated public post types, values re-indexed.
 */
function rpba_validate_post_types( $types ) {
	$types           = array_map( 'sanitize_key', (array) $types );
	$public_types    = get_post_types( array( 'public' => true ) );
	$validated_types = array_values( array_intersect( $types, $public_types ) );

	return array_values( array_unique( $validated_types ) );
}

/**
 * List of image size slugs that are safe to pass to get_the_post_thumbnail().
 *
 * @return string[] Registered intermediate image sizes plus "full".
 */
function rpba_allowed_thumbnail_sizes() {
	$sizes = get_intermediate_image_sizes();

	if ( ! is_array( $sizes ) || empty( $sizes ) ) {
		$sizes = array( 'thumbnail', 'medium', 'medium_large', 'large' );
	}

	return array_merge( $sizes, array( 'full' ) );
}

/**
 * Whether the related-posts feature may be displayed for a given post.
 *
 * Checks (in order): post type is registered, public AND enabled in the
 * plugin settings (feature availability); the post is not password
 * protected (or the current visitor has already unlocked it); and the
 * post status is publicly visible — with a grace path for editors
 * previewing drafts/pending posts.
 *
 * Used by the content placement, the shortcode, the block, the widget and
 * the AJAX endpoint, so all display paths share one definition of "allowed".
 *
 * @param WP_Post|null $post The source post.
 * @return bool True when the section may be shown for this post.
 */
function rpba_can_display_for_post( $post ) {
	if ( ! $post instanceof WP_Post ) {
		return false;
	}

	$opts  = Rpba_Settings::get();
	$types = rpba_validate_post_types( $opts['rpba_post_types'] );

	if ( empty( $types ) || ! in_array( $post->post_type, $types, true ) ) {
		return false;
	}

	if ( post_password_required( $post ) ) {
		return false;
	}

	if ( 'publish' === $post->post_status ) {
		return true;
	}

	// Editors/authors previewing unpublished posts still get the section.
	if ( current_user_can( 'edit_post', $post->ID ) ) {
		return true;
	}

	return false;
}

/**
 * Fetch full post objects for a page of IDs, preserving order.
 *
 * The candidate/pool queries only select IDs (cheap and cacheable); this
 * query loads exactly the posts that are about to be rendered. Posts that
 * disappeared between pool fetch and object fetch are skipped.
 *
 * @param int[] $ids Post IDs in render order.
 * @return WP_Post[] Post objects keyed by ID.
 */
function rpba_query_page_objects( $ids ) {
	$ids = array_map( 'absint', (array) $ids );

	if ( empty( $ids ) ) {
		return array();
	}

	$query = new WP_Query(
		array(
			'post_type'              => get_post_types( array( 'public' => true ) ),
			'post_status'            => 'publish',
			'has_password'           => false,
			'post__in'               => $ids,
			'orderby'                => 'post__in',
			'posts_per_page'         => count( $ids ),
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		)
	);

	$map = array();

	foreach ( $query->posts as $post ) {
		/*
		 * Final eligibility filter (SEC-02): only publicly viewable posts
		 * can appear as results, independent of any cookie state.
		 */
		if ( rpba_post_is_public( $post ) ) {
			$map[ $post->ID ] = $post;
		}
	}

	return $map;
}

/**
 * Generate a unique HTML ID, with a fallback for WordPress < 5.0.3.
 *
 * The wp_unique_id() function ships with 5.0.3+; every auto-updated 5.0 install has it,
 * but the fallback keeps the plugin truly compatible with the declared
 * minimum "Requires at least: 5.0" even on unpatched point releases.
 *
 * @param string $prefix ID prefix.
 * @return string Unique ID.
 */
function rpba_unique_id( $prefix ) {
	if ( function_exists( 'wp_unique_id' ) ) {
		return wp_unique_id( $prefix );
	}

	static $counter = 0;
	++$counter;

	return $prefix . $counter;
}

/**
 * Parse a comma/space/newline separated list of positive integer IDs.
 *
 * Used for excluded-post and manual-selection inputs. Returns unique,
 * re-indexed, positive integers only; everything else is dropped.
 *
 * @param mixed $raw Raw string (or array) of IDs.
 * @return int[] Validated positive integers.
 */
function rpba_parse_id_list( $raw ) {
	if ( is_array( $raw ) ) {
		$raw = implode( ',', $raw );
	}

	$raw   = (string) $raw;
	$parts = preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
	$ids   = array();

	foreach ( (array) $parts as $part ) {
		$part = trim( $part );

		// Strict digit tokens only: '-5' or '12abc' are dropped, never coerced.
		if ( ! ctype_digit( $part ) || '0' === $part ) {
			continue;
		}

		$ids[] = absint( $part );
	}

	/*
	 * Bound the accepted list size: ID/term lists are inputs into queries
	 * and cache keys, so they must never grow unbounded.
	 */
	return array_values( array_unique( array_slice( $ids, 0, 200 ) ) );
}

/**
 * Whether a post is publicly viewable, independently of visitor cookies.
 *
 * Checks publish status, a registered public post type, and the raw
 * password field (post_password_required() is cookie-aware and would let a
 * user who already unlocked the post influence eligibility checks — public
 * results must be eligible for every visitor). Used by the relevance engine,
 * the AJAX endpoint and the metabox validation.
 *
 * @param WP_Post|null $post Post object.
 * @return bool True when the post is public and unlocked for everyone.
 */
function rpba_post_is_public( $post ) {
	if ( ! $post instanceof WP_Post ) {
		return false;
	}

	if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
		return false;
	}

	$public_types = get_post_types( array( 'public' => true ) );

	return in_array( $post->post_type, $public_types, true );
}

/**
 * Whether the related-posts feature may display for a post on a PUBLIC path.
 *
 * Unlike rpba_can_display_for_post(), this has no editor-preview grace: the
 * AJAX endpoint and other public consumers must serve only published,
 * enabled, unlocked post types regardless of the current user.
 *
 * @param WP_Post|null $post Post object.
 * @return bool True when public display is allowed.
 */
function rpba_can_display_public( $post ) {
	if ( ! $post instanceof WP_Post ) {
		return false;
	}

	$opts  = Rpba_Settings::get();
	$types = rpba_validate_post_types( $opts['rpba_post_types'] );

	if ( empty( $types ) || ! in_array( $post->post_type, $types, true ) ) {
		return false;
	}

	return rpba_post_is_public( $post );
}

/**
 * Back-compat entry point (used by the widget, tests and third parties).
 *
 * @param int   $post_id  Source post ID.
 * @param array $override Overrides in internal option-key form.
 * @return string Section HTML.
 */
function rpba_get_related_posts_html( $post_id, $override = array() ) {
	return Rpba_Renderer::render( $post_id, $override, 'auto' );
}

// =========================================================================
// CACHE STORAGE LIFECYCLE (PERF-01)
// =========================================================================

/**
 * Schedule the daily expired-entry prune on activation.
 *
 * @return void
 */
function rpba_schedule_cache_prune() {
	if ( ! wp_next_scheduled( 'rpba_prune_cache_cron' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'rpba_prune_cache_cron' );
	}
}

/**
 * Remove the daily prune schedule on deactivation.
 *
 * @return void
 */
function rpba_unschedule_cache_prune() {
	wp_clear_scheduled_hook( 'rpba_prune_cache_cron' );
}

/**
 * Prune expired rpba_q_* cache entries (bounded).
 *
 * Obsolete cache generations (after salt bumps or result changes) would
 * otherwise linger until their TTL. This deletes at most 200 expired
 * entries per run — simple and bounded; everything expires anyway.
 *
 * @return void
 */
function rpba_prune_expired_cache_entries() {
	global $wpdb;

	$prefix  = '_transient_timeout_rpba_q_';
	$expired = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- bounded bulk prune, no WP API exists for LIKE+expire queries.
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value <= %d LIMIT 200",
			$wpdb->esc_like( $prefix ) . '%',
			time()
		),
		ARRAY_A
	);

	if ( empty( $expired ) ) {
		return;
	}

	foreach ( (array) $expired as $row ) {
		// Build the transient option name from the timeout option name.
		$transient_option = '_transient_' . substr( $row['option_name'], strlen( '_transient_timeout_' ) );
		delete_option( $row['option_name'] );
		delete_option( $transient_option );
	}
}
add_action( 'rpba_prune_cache_cron', 'rpba_prune_expired_cache_entries' );
