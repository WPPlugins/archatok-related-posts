<?php
/**
 * Contextual relevance engine for ArchaTok Related Posts.
 *
 * Bounded candidate retrieval + normalized scoring. Design goals: no full
 * table scans, no unbounded queries, no random SQL ordering, deterministic
 * secondary ordering, and documented factors.
 *
 * Scoring model (BUG-04): every factor is normalized to 0..1, multiplied by
 * its configured weight, and the weighted sum is divided by the sum of all
 * configured weights, scaled to 0..100 — the total score is therefore always
 * within 0..100 for ANY weight configuration, with relative importance
 * preserved proportionally. All-zero weights short-circuit to no scoring.
 *
 *  - Category factor (default weight 40): shared category/custom-taxonomy
 *    terms ÷ min(source term count, 5). Custom taxonomies (optional) fold
 *    into this factor because they are also "topic" terms.
 *  - Tag factor (default weight 35): shared tags ÷ min(source tag count, 5).
 *  - Title factor (default weight 15): matched meaningful keywords
 *    (tokenized, min length 4; CJK uses character bigrams) ÷ source keyword
 *    count. Set-based matching — no substring matching.
 *  - Recency factor (default weight 10): 1 − (age in days ÷ window), clamped
 *    to 0..1 (window default 365 days). Recency is a RANKING BOOST only
 *    (BUG-07): it never makes a candidate relevant on its own.
 *
 * A candidate is "relevant" when it has a genuine topical match (shared
 * category/custom term, shared tag, or matched title keyword) and its total
 * score > 0. Manual selections are pinned ahead of scored results; a
 * configurable fallback fills the pool with the most recent published posts
 * when not enough relevant ones exist. Pagination is served from a stable
 * snapshot addressed by the pool token (BUG-03).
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
 * Relevance engine (static methods; stateless and unit-testable).
 */
class Rpba_Relevance_Engine {

	/**
	 * Build the list of taxonomies used for matching on this site.
	 *
	 * @param array $opts Validated settings.
	 * @return string[] Taxonomy names (always includes category and post_tag).
	 */
	public static function match_taxonomies( $opts ) {
		$taxonomies = array( 'category', 'post_tag' );

		if ( ! empty( $opts['rpba_use_custom_taxonomies'] ) ) {
			$object_taxonomies = get_object_taxonomies( $opts['rpba_post_types'], 'objects' );

			foreach ( $object_taxonomies as $taxonomy ) {
				if ( empty( $taxonomy->public ) || $taxonomy->_builtin ) {
					continue;
				}

				$taxonomies[] = $taxonomy->name;
			}
		}

		return array_values( array_unique( $taxonomies ) );
	}

	/**
	 * Collect the source post's terms per taxonomy.
	 *
	 * @param int   $post_id Source post ID.
	 * @param array $opts    Validated settings.
	 * @return array taxonomy => term_id[] (empty arrays omitted).
	 */
	public static function get_source_terms( $post_id, $opts ) {
		$taxonomies = self::match_taxonomies( $opts );
		$terms      = array();

		foreach ( $taxonomies as $taxonomy ) {
			$object_terms = get_the_terms( $post_id, $taxonomy );

			if ( is_array( $object_terms ) && ! empty( $object_terms ) ) {
				$terms[ $taxonomy ] = array_map( 'absint', wp_list_pluck( $object_terms, 'term_id' ) );
			}
		}

		return $terms;
	}

	/**
	 * IDs excluded from the results (global setting + post-level exclusions).
	 *
	 * @param int   $post_id Source post ID.
	 * @param array $opts    Validated settings.
	 * @return int[] Excluded post IDs (always includes the source post).
	 */
	public static function excluded_post_ids( $post_id, $opts ) {
		$excluded = array( absint( $post_id ) );

		// Global exclusions.
		foreach ( rpba_parse_id_list( $opts['rpba_excluded_post_ids'] ) as $id ) {
			$excluded[] = $id;
		}

		// Post-level exclusions (meta box).
		$post_excluded = get_post_meta( $post_id, '_rpba_excluded_posts', true );

		if ( is_array( $post_excluded ) ) {
			foreach ( $post_excluded as $id ) {
				$excluded[] = absint( $id );
			}
		}

		return array_values( array_unique( array_filter( $excluded ) ) );
	}

	/**
	 * Fetch the bounded candidate pool.
	 *
	 * One WP_Query: publish-only, public types, no passwords, excluding the
	 * source post, excluded posts and excluded terms; ordered deterministically
	 * (date DESC, ID DESC); capped at the candidate pool size.
	 *
	 * @param int   $post_id      Source post ID.
	 * @param array $opts         Validated settings.
	 * @param array $source_terms taxonomy => term_id[] for the source post.
	 * @return WP_Post[] Candidate post objects (IDs, titles, dates used for scoring).
	 */
	public static function query_candidates( $post_id, $opts, $source_terms ) {
		$pool_size = (int) apply_filters( 'rpba_candidate_pool_size', RPBA_MAX_CANDIDATES );
		$pool_size = max( 10, min( RPBA_MAX_CANDIDATES, $pool_size ) );

		$args = array(
			'post_type'              => $opts['rpba_post_types'],
			'post_status'            => 'publish',
			'has_password'           => false,
			'ignore_sticky_posts'    => 1,
			'post__not_in'           => self::excluded_post_ids( $post_id, $opts ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
			'posts_per_page'         => $pool_size,
			'no_found_rows'          => true,
			'orderby'                => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
			'order'                  => 'DESC',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		// Term-based candidate narrowing (skip when all term weights are 0).
		$term_conditions = array();

		if ( ! empty( $opts['rpba_weight_category'] ) && ! empty( $source_terms['category'] ) ) {
			$term_conditions[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => $source_terms['category'],
				'include_children' => false,
			);
		}

		if ( ! empty( $opts['rpba_weight_tag'] ) && ! empty( $source_terms['post_tag'] ) ) {
			$term_conditions[] = array(
				'taxonomy'         => 'post_tag',
				'field'            => 'term_id',
				'terms'            => $source_terms['post_tag'],
				'include_children' => false,
			);
		}

		if ( ! empty( $opts['rpba_use_custom_taxonomies'] ) ) {
			foreach ( $source_terms as $taxonomy => $term_ids ) {
				if ( 'category' === $taxonomy || 'post_tag' === $taxonomy ) {
					continue; // Already handled above.
				}

				if ( ! empty( $opts['rpba_weight_category'] ) && ! empty( $term_ids ) ) {
					$term_conditions[] = array(
						'taxonomy'         => $taxonomy,
						'field'            => 'term_id',
						'terms'            => $term_ids,
						'include_children' => false,
					);
				}
			}
		}

		$tax_query = array();

		if ( ! empty( $term_conditions ) ) {
			$tax_query[] = array_merge( array( 'relation' => 'OR' ), $term_conditions );
		}

		// Excluded terms: posts carrying any of these terms never qualify.
		$excluded_terms = rpba_parse_id_list( $opts['rpba_excluded_terms'] );

		if ( ! empty( $excluded_terms ) ) {
			foreach ( self::match_taxonomies( $opts ) as $taxonomy ) {
				$tax_query[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $excluded_terms,
					'operator' => 'NOT IN',
				);
			}
		}

		if ( ! empty( $tax_query ) ) {
			$args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		$query = new WP_Query( $args );

		return is_array( $query->posts ) ? $query->posts : array();
	}

	/**
	 * Fetch a bounded recent-posts pool for the fallback (no term narrowing,
	 * but global term exclusions still apply).
	 *
	 * @param int   $post_id Source post ID.
	 * @param array $opts    Validated settings.
	 * @return WP_Post[] Recent candidate posts.
	 */
	public static function query_recent_posts( $post_id, $opts ) {
		$pool_size = (int) apply_filters( 'rpba_candidate_pool_size', RPBA_MAX_CANDIDATES );
		$pool_size = max( 10, min( RPBA_MAX_CANDIDATES, $pool_size ) );

		$args = array(
			'post_type'              => $opts['rpba_post_types'],
			'post_status'            => 'publish',
			'has_password'           => false,
			'ignore_sticky_posts'    => 1,
			'post__not_in'           => self::excluded_post_ids( $post_id, $opts ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
			'posts_per_page'         => $pool_size,
			'no_found_rows'          => true,
			'orderby'                => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
			'order'                  => 'DESC',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		// Global term exclusions still apply to the fallback pool.
		$excluded_terms = rpba_parse_id_list( $opts['rpba_excluded_terms'] );

		if ( ! empty( $excluded_terms ) ) {
			$tax_query = array();

			foreach ( self::match_taxonomies( $opts ) as $taxonomy ) {
				$tax_query[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $excluded_terms,
					'operator' => 'NOT IN',
				);
			}

			$args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		$query = new WP_Query( $args );

		return is_array( $query->posts ) ? $query->posts : array();
	}

	/**
	 * Fetch a bounded pool of title-keyword candidates (BUG-06).
	 *
	 * The taxonomy-narrowed candidate query cannot see posts that match the
	 * title keywords while sharing no taxonomy terms. This retrieves a
	 * hard-capped set of published, public, unlocked posts whose title
	 * contains one of the source title's most distinctive keywords. The
	 * LIKE conditions ride on the indexed post_status/post_type columns and
	 * the result is capped, so the lookup stays bounded; results are merged
	 * with the term-narrowed candidates and deduplicated by ID in
	 * build_related_ids().
	 *
	 * @param int   $post_id Source post ID.
	 * @param array $opts    Validated settings.
	 * @return WP_Post[] Candidate posts (may be empty).
	 */
	public static function query_title_candidates( $post_id, $opts ) {
		if ( empty( $opts['rpba_weight_title'] ) ) {
			return array();
		}

		$source = get_post( $post_id );

		if ( ! $source instanceof WP_Post ) {
			return array();
		}

		// Most distinctive tokens first: longer tokens are rarer and more selective.
		$tokens = Rpba_Word_Count::tokenize( $source->post_title );

		if ( empty( $tokens ) ) {
			return array();
		}

		usort(
			$tokens,
			static function ( $a, $b ) {
				return mb_strlen( $b ) - mb_strlen( $a );
			}
		);

		$tokens = array_slice( array_unique( $tokens ), 0, 3 );

		$pool_size = (int) apply_filters( 'rpba_candidate_pool_size', RPBA_MAX_CANDIDATES );
		$pool_size = max( 10, min( RPBA_MAX_CANDIDATES, $pool_size ) );

		$excluded_ids = self::excluded_post_ids( $post_id, $opts );

		global $wpdb;

		$types     = array_map( 'esc_sql', (array) $opts['rpba_post_types'] );
		$type_list = "'" . implode( "','", $types ) . "'";

		$like_parts = array();
		$like_args  = array();

		foreach ( $tokens as $token ) {
			if ( mb_strlen( $token ) < 3 ) {
				continue; // Very short tokens would match too broadly.
			}

			$like_parts[] = 'post_title LIKE %s';
			$like_args[]  = '%' . $wpdb->esc_like( $token ) . '%';
		}

		if ( empty( $like_parts ) ) {
			return array();
		}

		$where  = "post_status = 'publish' AND post_password = '' AND post_type IN ( " . $type_list . ' )';
		$where .= ' AND ( ' . implode( ' OR ', $like_parts ) . ' )';

		if ( ! empty( $excluded_ids ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $excluded_ids ), '%d' ) );
			$where       .= ' AND ID NOT IN ( ' . $placeholders . ' )';
			$like_args    = array_merge( $like_args, $excluded_ids );
		}

		$sql         = "SELECT ID FROM {$wpdb->posts} WHERE {$where} ORDER BY post_date DESC, ID DESC LIMIT %d";
		$like_args[] = $pool_size;

		/*
		 * Bounded, fully prepared title-candidate lookup: $sql is assembled
		 * exclusively from fixed literals, esc_sql()-ed type names and
		 * placeholders; all user input rides in $like_args.
		 */
		$rows = $wpdb->get_col( $wpdb->prepare( $sql, $like_args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( empty( $rows ) ) {
			return array();
		}

		$ids = array_map( 'absint', (array) $rows );

		$query = new WP_Query(
			array(
				'post_type'              => $opts['rpba_post_types'],
				'post_status'            => 'publish',
				'has_password'           => false,
				'ignore_sticky_posts'    => 1,
				'post__in'               => $ids,
				'orderby'                => 'post__in',
				'posts_per_page'         => count( $ids ),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return is_array( $query->posts ) ? $query->posts : array();
	}

	/**
	 * Score all candidates against the source post.
	 *
	 * @param WP_Post   $source       Source post object.
	 * @param WP_Post[] $candidates   Candidate posts.
	 * @param array     $opts         Validated settings.
	 * @param array     $source_terms Source post terms (taxonomy => term_id[]).
	 * @return array[] Sorted score rows: array( 'id' => int, 'score' => float ).
	 */
		/**
		 * Score all candidates against the source post.
		 *
		 * Applies globally excluded terms to EVERY candidate regardless of how
		 * it was retrieved (BUG-06), requires a topical match for relevance
		 * (BUG-07), and normalizes the total score into 0..100 for any weight
		 * configuration (BUG-04).
		 *
		 * @param WP_Post   $source       Source post object.
		 * @param WP_Post[] $candidates   Candidate posts.
		 * @param array     $opts         Validated settings.
		 * @param array     $source_terms Source post terms (taxonomy => term_id[]).
		 * @return array[] Sorted score rows: array( 'id' => int, 'score' => float ).
		 */
	public static function score_candidates( $source, $candidates, $opts, $source_terms ) {
		if ( empty( $candidates ) ) {
			return array();
		}

		$weight_category = max( 0, min( 100, (int) $opts['rpba_weight_category'] ) );
		$weight_tag      = max( 0, min( 100, (int) $opts['rpba_weight_tag'] ) );
		$weight_title    = max( 0, min( 100, (int) $opts['rpba_weight_title'] ) );
		$weight_recency  = max( 0, min( 100, (int) $opts['rpba_weight_recency'] ) );
		$window_days     = max( 1, (int) $opts['rpba_recency_window_days'] );
		$weight_sum      = $weight_category + $weight_tag + $weight_title + $weight_recency;

		// All-zero weights: nothing can be scored (also avoids a division
		// by zero in the normalization below).
		if ( $weight_sum <= 0 ) {
			return array();
		}

		$taxonomies     = self::match_taxonomies( $opts );
		$excluded_terms = rpba_parse_id_list( $opts['rpba_excluded_terms'] );

		// Candidate terms: one query for all candidates.
		$ids       = array_map( 'absint', wp_list_pluck( $candidates, 'ID' ) );
		$all_terms = wp_get_object_terms(
			$ids,
			$taxonomies,
			array( 'fields' => 'all_with_object_id' )
		);

		$terms_by_post = array();

		foreach ( (array) $all_terms as $term ) {
			$object_id = isset( $term->object_id ) ? absint( $term->object_id ) : 0;

			if ( $object_id ) {
				$terms_by_post[ $object_id ][ $term->taxonomy ][] = absint( $term->term_id );
			}
		}

		// Source tokens for the title factor.
		$source_tokens = Rpba_Word_Count::tokenize( $source->post_title );
		$now           = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$rows          = array();

		foreach ( $candidates as $candidate ) {
			$candidate_id = absint( $candidate->ID );
			$c_terms      = isset( $terms_by_post[ $candidate_id ] ) ? $terms_by_post[ $candidate_id ] : array();

			// Candidates carrying globally excluded terms never qualify —
			// applies to term-narrowed AND title-retrieved candidates alike.
			if ( ! empty( $excluded_terms ) ) {
				$carried = array();

				foreach ( $c_terms as $term_ids ) {
					$carried = array_merge( $carried, $term_ids );
				}

				if ( ! empty( array_intersect( $excluded_terms, $carried ) ) ) {
					continue;
				}
			}

			// --- Category factor (includes custom taxonomies when enabled) ---
			$factor_category = 0.0;

			if ( $weight_category > 0 ) {
				$shared   = 0;
				$source_n = 0;

				foreach ( $taxonomies as $taxonomy ) {
					if ( 'post_tag' === $taxonomy ) {
						continue; // Tags have their own factor.
					}

					$src_ids  = isset( $source_terms[ $taxonomy ] ) ? $source_terms[ $taxonomy ] : array();
					$cand_ids = isset( $c_terms[ $taxonomy ] ) ? $c_terms[ $taxonomy ] : array();

					$source_n += count( $src_ids );
					$shared   += count( array_intersect( $src_ids, $cand_ids ) );
				}

				if ( $shared > 0 && $source_n > 0 ) {
					$factor_category = min( 1.0, $shared / min( $source_n, 5 ) );
				}
			}

			// --- Tag factor ---
			$factor_tag = 0.0;

			if ( $weight_tag > 0 ) {
				$src_tags  = isset( $source_terms['post_tag'] ) ? $source_terms['post_tag'] : array();
				$cand_tags = isset( $c_terms['post_tag'] ) ? $c_terms['post_tag'] : array();

				if ( ! empty( $src_tags ) ) {
					$shared_tags = count( array_intersect( $src_tags, $cand_tags ) );

					if ( $shared_tags > 0 ) {
						$factor_tag = min( 1.0, $shared_tags / min( count( $src_tags ), 5 ) );
					}
				}
			}

			// --- Title keyword factor ---
			$factor_title = 0.0;

			if ( $weight_title > 0 && ! empty( $source_tokens ) ) {
				$cand_tokens = Rpba_Word_Count::tokenize( $candidate->post_title );
				$matched     = count( array_intersect( $source_tokens, $cand_tokens ) );

				if ( $matched > 0 ) {
					$factor_title = min( 1.0, $matched / max( 1, count( $source_tokens ) ) );
				}
			}

			// --- Recency factor (boost only) ---
			$factor_recency = 0.0;

			if ( $weight_recency > 0 ) {
				$days           = max( 0, ( $now - mysql2date( 'U', $candidate->post_date_gmt ) ) / DAY_IN_SECONDS );
				$factor_recency = max( 0.0, min( 1.0, 1 - ( $days / $window_days ) ) );
			}

			// BUG-07: recency alone is not evidence of relevance — require a
			// genuine topical match before the candidate can be "relevant".
			$topical = ( $factor_category > 0.0 || $factor_tag > 0.0 || $factor_title > 0.0 );

			if ( ! $topical ) {
				continue;
			}

			// BUG-04: normalized total score, always within 0..100 for any
			// weight configuration; relative importance stays proportional.
			$raw = ( $factor_category * $weight_category )
				+ ( $factor_tag * $weight_tag )
				+ ( $factor_title * $weight_title )
				+ ( $factor_recency * $weight_recency );

			$score = 100.0 * $raw / $weight_sum;

			$rows[] = array(
				'id'    => $candidate_id,
				'score' => (float) $score,
			);
		}

		// Only relevant candidates participate in scored ordering.
		$rows = array_values(
			array_filter(
				$rows,
				static function ( $row ) {
					return $row['score'] > 0;
				}
			)
		);

		// Deterministic ordering: score DESC, then date DESC, then ID DESC.
		$dates = array();
		foreach ( $candidates as $candidate ) {
			$dates[ absint( $candidate->ID ) ] = (string) $candidate->post_date_gmt;
		}

		usort(
			$rows,
			static function ( $a, $b ) use ( $dates ) {
				if ( $a['score'] !== $b['score'] ) {
					return ( $a['score'] > $b['score'] ) ? -1 : 1;
				}

				$date_a = isset( $dates[ $a['id'] ] ) ? $dates[ $a['id'] ] : '';
				$date_b = isset( $dates[ $b['id'] ] ) ? $dates[ $b['id'] ] : '';

				if ( $date_a !== $date_b ) {
					return strcmp( $date_b, $date_a ); // Newer first.
				}

				return ( $a['id'] < $b['id'] ) ? -1 : 1;
			}
		);

		return $rows;
	}

	/**
	 * Build the cache key for a related-posts result set.
	 *
	 * Covers every input that changes the result: source post, settings
	 * snapshot, post-level meta (manual selection, exclusions), pool size,
	 * plugin version and the global cache salt.
	 *
	 * @param int   $post_id Source post ID.
	 * @param array $opts    Validated settings.
	 * @return string Transient key.
	 */
	public static function get_cache_key( $post_id, $opts ) {
		$manual   = get_post_meta( $post_id, '_rpba_manual_related', true );
		$excluded = get_post_meta( $post_id, '_rpba_excluded_posts', true );

		$key_parts = array(
			'v'          => RPBA_VERSION,
			'post'       => absint( $post_id ),
			'settings'   => $opts,
			'manual'     => is_array( $manual ) ? array_map( 'absint', $manual ) : array(),
			'excluded'   => is_array( $excluded ) ? array_map( 'absint', $excluded ) : array(),
			'pool'       => (int) apply_filters( 'rpba_max_pool_size', RPBA_MAX_POOL_SIZE ),
			'candidates' => (int) apply_filters( 'rpba_candidate_pool_size', RPBA_MAX_CANDIDATES ),
			'salt'       => rpba_get_cache_salt(),
		);

		return 'rpba_q_' . md5( (string) wp_json_encode( $key_parts ) );
	}

	/**
	 * Build the deterministic stateless pool fingerprint (FIX-01).
	 *
	 * Unlike get_cache_key(), this digest deliberately covers NO mutable
	 * runtime state: it binds the pool token to the plugin version, the
	 * source post, the pool-relevant settings, the pagination configuration
	 * and the EXACT ordered result IDs — and never to the cache salt. With
	 * query caching disabled and rpba_cache_salt missing, the legacy
	 * salt-derived fingerprint changed on every request (the self-healed
	 * salt cannot be persisted) and reset pagination endlessly. Identical
	 * ordered pools therefore produce identical fingerprints across
	 * separate requests, while any publish/delete/update that changes the
	 * ordered IDs produces a new fingerprint and a clean reset. Pure
	 * computation — no persistent storage is involved.
	 *
	 * @param int   $post_id Source post ID.
	 * @param array $opts    Validated settings.
	 * @param int[] $ids     Exact ordered result IDs (may be empty).
	 * @return string 32-hex fingerprint.
	 */
	public static function get_stateless_fingerprint( $post_id, $opts, $ids ) {
		$parts = array(
			'v'          => RPBA_VERSION,
			'post'       => absint( $post_id ),
			'settings'   => array(
				'types'      => array_values( array_map( 'sanitize_key', (array) $opts['rpba_post_types'] ) ),
				'w_category' => (int) $opts['rpba_weight_category'],
				'w_tag'      => (int) $opts['rpba_weight_tag'],
				'w_title'    => (int) $opts['rpba_weight_title'],
				'w_recency'  => (int) $opts['rpba_weight_recency'],
				'window'     => (int) $opts['rpba_recency_window_days'],
				'custom_tax' => (int) ! empty( $opts['rpba_use_custom_taxonomies'] ),
				'fallback'   => (int) ! empty( $opts['rpba_fallback_enabled'] ),
				'ex_ids'     => rpba_parse_id_list( $opts['rpba_excluded_post_ids'] ),
				'ex_terms'   => rpba_parse_id_list( $opts['rpba_excluded_terms'] ),
			),
			'pagination' => array(
				'number'     => max( 1, min( RPBA_MAX_COUNT, (int) $opts['rpba_number_of_posts'] ) ),
				'pool'       => (int) apply_filters( 'rpba_max_pool_size', RPBA_MAX_POOL_SIZE ),
				'candidates' => (int) apply_filters( 'rpba_candidate_pool_size', RPBA_MAX_CANDIDATES ),
			),
			'ids'        => array_map( 'absint', (array) $ids ),
		);

		return md5( (string) wp_json_encode( $parts ) );
	}

	/**
	 * Build (and cache) the ordered related-post ID list for a source post.
	 *
	 * Order: manually selected posts (validated, in chosen order) first,
	 * then scored-relevant posts (score > 0), then — when the fallback is
	 * enabled — the most recent remaining candidates. The list is capped at
	 * the pagination pool size.
	 *
	 * @param int  $post_id   Source post ID.
	 * @param bool $use_cache Whether to consult/store the transient cache.
	 * @return array { ids: int[], total: int, manual: int, scored: int, fallback: int }
	 */
	public static function build_related_ids( $post_id, $use_cache = true ) {
		$post_id    = absint( $post_id );
		$opts       = Rpba_Settings::get();
		$pool_limit = max( 1, min( RPBA_MAX_POOL_SIZE, (int) apply_filters( 'rpba_max_pool_size', RPBA_MAX_POOL_SIZE ) ) );

		$result = array(
			'ids'       => array(),
			'total'     => 0,
			'number'    => max( 1, min( RPBA_MAX_COUNT, (int) $opts['rpba_number_of_posts'] ) ),
			'manual'    => 0,
			'scored'    => 0,
			'fallback'  => 0,
			'source_id' => $post_id,
			'cache_key' => '',
		);

		$cache_key = ( $use_cache && rpba_query_cache_enabled() ) ? self::get_cache_key( $post_id, $opts ) : '';

		if ( '' !== $cache_key ) {
			$cached = get_transient( $cache_key );

			if ( is_array( $cached ) && isset( $cached['ids'], $cached['total'] ) ) {
				// Older cache entries may predate the pool-token field (BUG-03)
				// or the fingerprint field (FIX-03): backfill both so the
				// snapshot contract stays complete for every stored entry.
				// FIX-01: the fingerprint uses the deterministic stateless
				// formula (one canonical definition for every pool).
				if ( ! isset( $cached['cache_key'] ) || '' === $cached['cache_key'] ) {
					$cached['cache_key'] = substr( $cache_key, 7 );
				}
				if ( ! isset( $cached['fingerprint'] ) ) {
					$cached['fingerprint'] = self::get_stateless_fingerprint( $post_id, $opts, $cached['ids'] );
				}

				return $cached;
			}
		}

		$source = get_post( $post_id );

		if ( ! $source instanceof WP_Post ) {
			// FIX-01: salt-independent fingerprint (empty ordered pool).
			$result['fingerprint'] = self::get_stateless_fingerprint( $post_id, $opts, array() );
			return $result;
		}

		$excluded_terms = rpba_parse_id_list( $opts['rpba_excluded_terms'] );

		// --- 1. Manual selections (validated, kept in editor order) ---
		$ordered = array();
		$seen    = array();

		$manual_meta = get_post_meta( $post_id, '_rpba_manual_related', true );

		if ( is_array( $manual_meta ) ) {
			foreach ( $manual_meta as $raw_id ) {
				$id = absint( $raw_id );

				if ( $id < 1 || $id === $post_id || isset( $seen[ $id ] ) ) {
					continue;
				}

				$manual_post = get_post( $id );

				/*
				 * Manual picks follow the same eligibility rules as scored
				 * and fallback results (BUG-05): published, public post
				 * type, unlocked for EVERY visitor (cookie-independent
				 * password check), enabled type, not excluded by post or
				 * by taxonomy.
				 */
				if ( ! $manual_post instanceof WP_Post
					|| ! rpba_post_is_public( $manual_post )
					|| ! in_array( $manual_post->post_type, rpba_validate_post_types( $opts['rpba_post_types'] ), true )
					|| in_array( $id, self::excluded_post_ids( $post_id, $opts ), true ) ) {
					continue;
				}

				if ( ! empty( $excluded_terms ) ) {
					$carried = wp_get_object_terms( $id, self::match_taxonomies( $opts ), array( 'fields' => 'ids' ) );

					if ( ! empty( array_intersect( $excluded_terms, (array) $carried ) ) ) {
						continue;
					}
				}

				$ordered[]   = $id;
				$seen[ $id ] = true;
			}
		}

		$result['manual'] = count( $ordered );

		// --- 2. Scored candidates (term-narrowed + title-keyword retrieved) ---
		$source_terms = self::get_source_terms( $post_id, $opts );
		$candidates   = self::query_candidates( $post_id, $opts, $source_terms );

		// BUG-06: merge title-keyword candidates (posts matching the title
		// while sharing no taxonomy terms) and deduplicate by ID.
		$title_candidates = self::query_title_candidates( $post_id, $opts );

		if ( ! empty( $title_candidates ) ) {
			$existing = array();

			foreach ( $candidates as $candidate ) {
				$existing[ absint( $candidate->ID ) ] = true;
			}

			foreach ( $title_candidates as $candidate ) {
				if ( ! isset( $existing[ absint( $candidate->ID ) ] ) ) {
					$candidates[] = $candidate;
				}
			}
		}

		$rows = self::score_candidates( $source, $candidates, $opts, $source_terms );

		foreach ( $rows as $row ) {
			$id = absint( $row['id'] );

			if ( isset( $seen[ $id ] ) ) {
				continue;
			}

			$ordered[]   = $id;
			$seen[ $id ] = true;
		}

		$result['scored'] = count( $ordered ) - $result['manual'];

		// --- 3. Fallback: most recent published posts (bounded query) ---
		//
		// The scored candidate pool is term-narrowed (a performance bound), so
		// the fallback draws from its own recent-posts pool — otherwise posts
		// without shared terms could never appear as fallback results.
		if ( ! empty( $opts['rpba_fallback_enabled'] ) && count( $ordered ) < $pool_limit ) {
			$recent = self::query_recent_posts( $post_id, $opts );

			foreach ( $recent as $candidate ) {
				if ( count( $ordered ) >= $pool_limit ) {
					break;
				}

				$id = absint( $candidate->ID );

				if ( isset( $seen[ $id ] ) ) {
					continue;
				}

				$ordered[]   = $id;
				$seen[ $id ] = true;
			}
		}

		$ordered = array_slice( $ordered, 0, $pool_limit );

		$result['ids']      = array_map( 'absint', $ordered );
		$result['total']    = count( $result['ids'] );
		$result['fallback'] = $result['total'] - $result['scored'] - $result['manual'];

		// Pool token for stable pagination (BUG-03): the raw 32-hex cache-key
		// digest (transient prefix stripped) when caching is on. It is
		// assigned BEFORE the transient is stored so cached snapshots carry
		// their own token.
		$result['cache_key'] = ( '' !== $cache_key ) ? substr( $cache_key, 7 ) : '';

		/*
		 * Stateless pool fingerprint (FIX-03, FIX-01): binds the token to the
		 * EXACT ordered ID list this pool contains, independent of any
		 * storage. The fingerprint is computed from pure inputs — plugin
		 * version, source post, pool-relevant settings, pagination
		 * configuration and the ordered IDs — and NEVER from the mutable
		 * cache salt: with query caching disabled and rpba_cache_salt
		 * missing, the legacy salt-derived digest changed on every request
		 * and reset pagination endlessly. An unchanged site state now
		 * reproduces the same fingerprint on every request. When query
		 * caching is disabled the fingerprint BECOMES the section token:
		 * pagination stays exact for as long as the list is unchanged, and
		 * any publish/delete/update that changes the ordered list alters
		 * the fingerprint and triggers a clean reset (offset restarts at
		 * zero) instead of duplicates or gaps. No persistent storage is
		 * involved.
		 */
		$result['fingerprint'] = self::get_stateless_fingerprint( $post_id, $opts, $result['ids'] );

		if ( '' !== $cache_key && ! empty( $result['ids'] ) ) {
			set_transient( $cache_key, $result, rpba_query_cache_ttl() );
		}

		return $result;
	}

	/**
	 * Retrieve a previously built result pool by its cache-key token (BUG-03).
	 *
	 * The token is the cache key embedded in the section markup. Serving
	 * pagination strictly from the same snapshot keeps every page consistent
	 * even when settings or content change and would otherwise rebuild the
	 * pool with a different ordering. Returns null when the snapshot is gone
	 * (expired or flushed) so the caller can rebuild and signal a reset.
	 *
	 * @param string $token Cache-key token (32 hex chars).
	 * @return array|null Pool array (ids/total/...) or null when missing.
	 */
	public static function get_pool_by_token( $token ) {
		$token = is_string( $token ) ? strtolower( $token ) : '';

		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}

		$cached = get_transient( 'rpba_q_' . $token );

		if ( is_array( $cached ) && isset( $cached['ids'], $cached['total'] ) ) {
			return $cached;
		}

		return null;
	}
}
