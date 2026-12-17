<?php
/**
 * Settings storage, validation and migration for ArchaTok Related Posts.
 *
 * Single option row (rpba_settings) with a schema_version marker. Sites
 * upgrading from 1.1.x are migrated once (old toggle-based matching is
 * mapped onto the scored relevance weights); sites installing fresh get
 * the defaults. Every value is re-validated when it is read, so a tampered
 * option row cannot inject unsafe values.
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
 * Settings manager.
 */
class Rpba_Settings {

	/**
	 * Per-request settings cache, keyed by blog ID (BUG-09: switching blogs
	 * with switch_to_blog() must never leak settings between sites).
	 *
	 * @var array[]
	 */
	private static $cached = array();

	/**
	 * Default (schema 2) settings.
	 *
	 * @return array Default settings.
	 */
	public static function defaults() {
		return array(
			'schema_version'             => RPBA_SCHEMA_VERSION,

			// General.
			'rpba_title'                 => __( 'Related Posts', 'archatok-related-posts' ),
			'rpba_number_of_posts'       => 5,
			'rpba_post_types'            => array( 'post' ),
			'rpba_open_new_tab'          => '0',

			// Relevance weights (normalized to a 0-100 scale; see class-rpba-relevance-engine.php).
			'rpba_weight_category'       => 40,
			'rpba_weight_tag'            => 35,
			'rpba_weight_title'          => 15,
			'rpba_weight_recency'        => 10,
			'rpba_use_custom_taxonomies' => '0',
			'rpba_recency_window_days'   => 365,
			'rpba_fallback_enabled'      => '1',

			// Display.
			'rpba_layout'                => 'grid',
			'rpba_columns_desktop'       => 4,
			'rpba_columns_mobile'        => 2,
			'rpba_show_thumbnail'        => '1',
			'rpba_thumbnail_size'        => 'thumbnail',
			'rpba_show_excerpt'          => '1',
			'rpba_show_date'             => '1',
			'rpba_show_author'           => '0',
			'rpba_show_category'         => '0',
			'rpba_show_read_time'        => '1',
			'rpba_color_accent'          => '',
			'rpba_color_background'      => '',
			'rpba_color_text'            => '',
			'rpba_spacing'               => 0,
			'rpba_border_radius'         => 0,

			// Placement.
			'rpba_placement'             => 'after',

			// Exclusions.
			'rpba_excluded_post_ids'     => '',
			'rpba_excluded_terms'        => '',

			// Advanced.
			'rpba_load_more'             => '0',
			'rpba_cache_enabled'         => '1',
			'rpba_cache_hours'           => 12,
		);
	}

	/**
	 * Get merged settings (saved + defaults), with a per-request static cache.
	 *
	 * Missing keys fall back to defaults; the array is re-validated so the
	 * returned values are always safe to use directly.
	 *
	 * @return array Validated settings.
	 */
	public static function get() {
		$blog_id = get_current_blog_id();

		if ( ! isset( self::$cached[ $blog_id ] ) ) {
			$saved = get_option( 'rpba_settings', array() );

			if ( ! is_array( $saved ) ) {
				$saved = array();
			}

			$migrated = false;

			// One-time schema migration (1.1.x -> 2).
			if ( empty( $saved['schema_version'] ) || (int) $saved['schema_version'] < RPBA_SCHEMA_VERSION ) {
				$saved    = self::migrate( $saved );
				$migrated = true;
			}

			$settings = self::sanitize( wp_parse_args( $saved, self::defaults() ) );

			/*
			 * Persist the migration once so later requests do not re-run it
			 * on every page load (settings migration persistence).
			 */
			if ( $migrated ) {
				update_option( 'rpba_settings', $settings );
			}

			self::$cached[ $blog_id ] = $settings;
		}

		return self::$cached[ $blog_id ];
	}

	/**
	 * Clear the per-request settings cache (used by tests and the admin UI).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$cached = array();
	}


	/**
	 * Seed default options when no settings exist yet (activation).
	 *
	 * @return void
	 */
	public static function seed_defaults() {
		if ( false === get_option( 'rpba_settings', false ) ) {
			add_option( 'rpba_settings', self::defaults() );
		}
	}

	/**
	 * Migrate 1.1.x settings (schema 1) to schema 2.
	 *
	 * Mapping (documented in the development report):
	 *  - title / number_of_posts / thumbnail / layout (grid|list) /
	 *    excerpt / date / read time / new tab / load more / post types
	 *    carry over unchanged;
	 *  - match_by_category / match_by_tag toggles map onto the scored
	 *    weights (off = 0, on = default weight);
	 *  - "random"/"comment_count" ordering is superseded by the relevance
	 *    engine (weights apply instead);
	 *  - show_on_content=true maps to placement "after".
	 *
	 * @param array $old Saved 1.1.x settings.
	 * @return array Merged schema-2 settings.
	 */
	public static function migrate( $old ) {
		$old      = is_array( $old ) ? $old : array();
		$new      = wp_parse_args( $old, self::defaults() );
		$defaults = self::defaults();

		$new['schema_version'] = RPBA_SCHEMA_VERSION;

		// Match toggles -> relevance weights.
		if ( isset( $old['rpba_match_by_category'] ) ) {
			$new['rpba_weight_category'] = ! empty( $old['rpba_match_by_category'] ) ? (int) $defaults['rpba_weight_category'] : 0;
		}

		if ( isset( $old['rpba_match_by_tag'] ) ) {
			$new['rpba_weight_tag'] = ! empty( $old['rpba_match_by_tag'] ) ? (int) $defaults['rpba_weight_tag'] : 0;
		}

		if ( isset( $old['rpba_match_by_author'] ) && ! empty( $old['rpba_match_by_author'] ) ) {
			/*
			 * 1.1.x author matching has no equivalent weight in the new
			 * scored model; recency keeps its weight instead (documented
			 * behavioral change, noted in the changelog).
			 */
			$new['rpba_weight_recency'] = (int) $defaults['rpba_weight_recency'];
		}

		// Auto-append toggle -> placement.
		if ( isset( $old['rpba_show_on_content'] ) ) {
			$new['rpba_placement'] = ! empty( $old['rpba_show_on_content'] ) ? 'after' : 'none';
		}

		return $new;
	}

	/**
	 * Sanitize a settings payload (settings-API callback and read-time guard).
	 *
	 * Every field is type-checked, clamped or whitelisted; unknown keys are
	 * ignored.
	 *
	 * @param mixed $input Raw settings array (e.g. from the settings form).
	 * @return array Sanitized settings.
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();

		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$out = array();

		// Text fields.
		$out['rpba_title'] = isset( $input['rpba_title'] )
			? wp_html_excerpt( sanitize_text_field( (string) $input['rpba_title'] ), 200, '' )
			: $defaults['rpba_title'];

		if ( '' === $out['rpba_title'] ) {
			$out['rpba_title'] = $defaults['rpba_title'];
		}

		// Integers with bounds.
		$int_fields = array(
			'rpba_number_of_posts'     => array( 1, RPBA_MAX_COUNT, 5 ),
			'rpba_weight_category'     => array( 0, 100, 40 ),
			'rpba_weight_tag'          => array( 0, 100, 35 ),
			'rpba_weight_title'        => array( 0, 100, 15 ),
			'rpba_weight_recency'      => array( 0, 100, 10 ),
			'rpba_recency_window_days' => array( 7, 3650, 365 ),
			'rpba_columns_desktop'     => array( 1, 6, 4 ),
			'rpba_columns_mobile'      => array( 1, 3, 2 ),
			'rpba_spacing'             => array( 0, 64, 0 ),
			'rpba_border_radius'       => array( 0, 40, 0 ),
			'rpba_cache_hours'         => array( 1, 168, 12 ),
		);

		foreach ( $int_fields as $key => $bounds ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = max( $bounds[0], min( $bounds[1], absint( $input[ $key ] ) ) );
			} else {
				$out[ $key ] = $defaults[ $key ];
			}
		}

		// Enum fields.
		$layouts            = array( 'grid', 'list', 'compact', 'overlay' );
		$out['rpba_layout'] = ( isset( $input['rpba_layout'] ) && in_array( $input['rpba_layout'], $layouts, true ) )
			? $input['rpba_layout']
			: $defaults['rpba_layout'];

		$placements            = array( 'before', 'after', 'none' );
		$out['rpba_placement'] = ( isset( $input['rpba_placement'] ) && in_array( $input['rpba_placement'], $placements, true ) )
			? $input['rpba_placement']
			: $defaults['rpba_placement'];

		// Post types: only registered public types survive.
		$out['rpba_post_types'] = isset( $input['rpba_post_types'] )
			? rpba_validate_post_types( $input['rpba_post_types'] )
			: $defaults['rpba_post_types'];

		if ( empty( $out['rpba_post_types'] ) ) {
			$out['rpba_post_types'] = array( 'post' );
		}

		// Thumbnail size: whitelisted against registered sizes.
		$allowed_sizes              = rpba_allowed_thumbnail_sizes();
		$out['rpba_thumbnail_size'] = ( isset( $input['rpba_thumbnail_size'] ) && in_array( $input['rpba_thumbnail_size'], $allowed_sizes, true ) )
			? $input['rpba_thumbnail_size']
			: $defaults['rpba_thumbnail_size'];

		// Checkboxes.
		$checkbox_keys = array(
			'rpba_open_new_tab',
			'rpba_use_custom_taxonomies',
			'rpba_fallback_enabled',
			'rpba_show_thumbnail',
			'rpba_show_excerpt',
			'rpba_show_date',
			'rpba_show_author',
			'rpba_show_category',
			'rpba_show_read_time',
			'rpba_load_more',
			'rpba_cache_enabled',
		);

		foreach ( $checkbox_keys as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] ) ? '1' : '0';
		}

		// Colors: empty string allowed (means "inherit from theme").
		$color_keys = array( 'rpba_color_accent', 'rpba_color_background', 'rpba_color_text' );

		foreach ( $color_keys as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? self::sanitize_hex( $input[ $key ] ) : $defaults[ $key ];
		}

		// ID / term lists (positive integers only, stored as CSV strings).
		$out['rpba_excluded_post_ids'] = isset( $input['rpba_excluded_post_ids'] )
			? implode( ',', rpba_parse_id_list( $input['rpba_excluded_post_ids'] ) )
			: $defaults['rpba_excluded_post_ids'];

		$out['rpba_excluded_terms'] = isset( $input['rpba_excluded_terms'] )
			? implode( ',', rpba_parse_id_list( $input['rpba_excluded_terms'] ) )
			: $defaults['rpba_excluded_terms'];

		$out['schema_version'] = RPBA_SCHEMA_VERSION;

		return $out;
	}

	/**
	 * Sanitize a hex color (or empty string for "inherit").
	 *
	 * @param mixed $color Raw color value.
	 * @return string 3- or 6-digit hex with leading #, or ''.
	 */
	public static function sanitize_hex( $color ) {
		$color = trim( (string) $color );

		if ( '' === $color ) {
			return '';
		}

		$color = sanitize_hex_color( $color );

		return is_string( $color ) ? $color : '';
	}
}
