<?php
/**
 * AJAX "Load More" endpoint for ArchaTok Related Posts.
 *
 * Security: nonce-verified; strict parameter validation; source-post ACL;
 * the paginated result set is a bounded, cached pool sliced deterministically,
 * so no request can paginate an unbounded query. Nonces protect against
 * CSRF — they are not an authorization mechanism; authorization is the
 * public-post ACL below.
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
 * AJAX manager.
 */
class Rpba_Ajax {

	/**
	 * Send an AJAX error response and terminate.
	 *
	 * @param string $message     Translated, plain-text message for the UI.
	 * @param int    $status_code HTTP status code (400 malformed, 403 forbidden).
	 * @return void This function never returns.
	 */
	protected static function send_error( $message, $status_code ) {
		wp_send_json_error(
			array( 'message' => $message ),
			$status_code
		);
		wp_die(); // Defensive: wp_send_json_error() normally terminates on its own.
	}


	/**
	 * Handle the load-more request.
	 *
	 * Security: nonce-verified; feature-gated (SEC-01); strictly validated
	 * scalar inputs with numeric ranges and payload size caps (SEC-02);
	 * public-only source authorization (SEC-02); pagination served from
	 * the section's stable result snapshot by token (BUG-03); the rendered
	 * page size follows the snapshot so client and server counters stay
	 * consistent.
	 *
	 * @return void
	 */
	public static function handle() {
		// --- Feature gating (SEC-01): the endpoint exists only when Load
		// More is enabled — the frontend button's visibility is irrelevant.
		if ( empty( Rpba_Settings::get()['rpba_load_more'] ) ) {
			self::send_error(
				esc_html__( 'Load More is not available.', 'archatok-related-posts' ),
				403
			);
		}

		// Nonce verification (rejects forged/replayed requests). Nonces are
		// CSRF protection — they are not an authorization mechanism; public
		// content rules below are the authorization.
		if ( ! check_ajax_referer( 'rpba_load_more_nonce', 'nonce', false ) ) {
			self::send_error(
				esc_html__( 'Session expired. Please reload the page.', 'archatok-related-posts' ),
				403
			);
		}

		// --- Strict parameter validation (SEC-02) ---
		$post_id_raw = isset( $_REQUEST['post_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['post_id'] ) ) : '';
		$offset_raw  = isset( $_REQUEST['offset'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['offset'] ) ) : '';
		$token_raw   = isset( $_REQUEST['token'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['token'] ) ) : '';

		// Scalars only, exact digit strings, bounded length, positive values.
		if ( ! is_string( $post_id_raw ) || ! ctype_digit( $post_id_raw )
			|| strlen( $post_id_raw ) > 9 || '0' === $post_id_raw ) {
			self::send_error(
				esc_html__( 'Invalid post ID.', 'archatok-related-posts' ),
				400
			);
		}

		if ( ! is_string( $offset_raw ) || ! ctype_digit( $offset_raw )
			|| strlen( $offset_raw ) > 4 || (int) $offset_raw > RPBA_MAX_OFFSET ) {
			self::send_error(
				esc_html__( 'Invalid pagination offset.', 'archatok-related-posts' ),
				400
			);
		}

		$post_id = (int) $post_id_raw;
		$offset  = (int) $offset_raw;

		// Optional pool snapshot token (BUG-03): 32 lowercase hex chars.
		if ( '' !== $token_raw && ! preg_match( '/^[a-f0-9]{32}$/', $token_raw ) ) {
			self::send_error(
				esc_html__( 'Invalid pagination token.', 'archatok-related-posts' ),
				400
			);
		}

		// --- Override payload: canonical contract, strict per-field
		// validation, bounded size (SEC-02, BUG-01) ---
		$override = array();

		if ( isset( $_REQUEST['override'] ) && '' !== $_REQUEST['override'] ) {
			// sanitize_text_field() is safe for JSON payloads (it never
			// touches braces, quotes or colons); values are strictly
			// whitelisted afterwards.
			$override_raw = sanitize_text_field( wp_unslash( $_REQUEST['override'] ) );

			// Bounded payload size: the canonical contract can never need
			// more than this, so anything larger is malformed by definition.
			if ( ! is_string( $override_raw ) || strlen( $override_raw ) > 1000 ) {
				self::send_error(
					esc_html__( 'Malformed override parameter.', 'archatok-related-posts' ),
					400
				);
			}

			$decoded = json_decode( $override_raw, true );

			if ( ! is_array( $decoded ) ) {
				self::send_error(
					esc_html__( 'Malformed override parameter.', 'archatok-related-posts' ),
					400
				);
			}

			// Unknown fields are rejected; values must be scalar (arrays and
			// nested objects are malformed).
			$allowed_keys = array( 'count', 'layout', 'title' );

			if ( count( $decoded ) > count( $allowed_keys )
				|| count( array_diff( array_keys( $decoded ), $allowed_keys ) ) > 0 ) {
				self::send_error(
					esc_html__( 'Malformed override parameter.', 'archatok-related-posts' ),
					400
				);
			}

			foreach ( $decoded as $value ) {
				if ( ! is_scalar( $value ) && null !== $value ) {
					self::send_error(
						esc_html__( 'Malformed override parameter.', 'archatok-related-posts' ),
						400
					);
				}
			}

			$validated = Rpba_Renderer::validate_override( $decoded, true );

			// Strict mode: partially invalid payloads are rejected whole.
			if ( is_wp_error( $validated ) ) {
				self::send_error(
					esc_html__( 'Malformed override parameter.', 'archatok-related-posts' ),
					400
				);
			}

			$override = $validated;
		}

		// --- Source post validation (SEC-02): public authorization path —
		// published, enabled public post type, unlocked for every visitor.
		// No editor-preview grace here, independent of cookies. ---
		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			self::send_error(
				esc_html__( 'Post not found.', 'archatok-related-posts' ),
				404
			);
		}

		if ( ! rpba_can_display_public( $post ) || Rpba_Renderer::is_disabled_for_post( $post_id ) ) {
			// Covers non-published status, disabled post types and
			// password-protected posts (cookie-independent).
			self::send_error(
				esc_html__( 'Post not available.', 'archatok-related-posts' ),
				403
			);
		}

		// --- Pool resolution (BUG-03, FIX-03): serve pagination strictly
		// from the snapshot the section was rendered with; rebuild + reset
		// only when the snapshot is gone (expired/flushed), the token is
		// foreign, or — in query-cache-disabled mode — the freshly rebuilt
		// pool no longer matches the client's fingerprint. ---
		$reset    = false;
		$pool     = null;
		$cache_on = rpba_query_cache_enabled();

		if ( '' !== $token_raw && $cache_on ) {
			$pool = Rpba_Relevance_Engine::get_pool_by_token( $token_raw );

			if ( null === $pool ) {
				$reset = true; // Snapshot expired — client replaces the list.
			} elseif ( ! isset( $pool['source_id'] ) || (int) $pool['source_id'] !== $post_id ) {
				/*
				 * Token-to-post binding: a snapshot may only serve the post
				 * it was rendered for. A token from a different section (or
				 * pre-binding stale markup) is treated as expired and the
				 * pool is rebuilt for the requested post.
				 */
				$pool  = null;
				$reset = true;
			}
		} elseif ( '' !== $token_raw ) {
			/*
			 * FIX-03: query caching disabled — stable pagination WITHOUT
			 * persistent storage. The token is the stateless fingerprint of
			 * the exact ordered ID list the section was rendered with. The
			 * pool is rebuilt fresh (same bounded queries as a cache miss)
			 * and compared: a matching fingerprint means the client's
			 * pagination view is still exact and the requested offset is
			 * served; any publish/delete/update that changes the ordered
			 * list changes the fingerprint and triggers a clean reset.
			 */
			$pool = Rpba_Relevance_Engine::build_related_ids( $post_id, false );

			if ( isset( $pool['fingerprint'], $pool['source_id'] )
				&& (int) $pool['source_id'] === $post_id
				&& hash_equals( (string) $pool['fingerprint'], $token_raw ) ) {
				$reset = false; // Client view identical to the current pool.
			} else {
				$pool  = null; // List changed (or foreign token): reset below.
				$reset = true;
			}
		}

		if ( null === $pool ) {
			$pool = Rpba_Relevance_Engine::build_related_ids( $post_id, true );
		}

		/*
		 * FIX-01: a reset hands the client a NEW pool — the previous offset
		 * belongs to the OLD list and must never be applied to the rebuilt
		 * one (it would skip items or point past a smaller pool). The
		 * effective offset is zeroed BEFORE bounds checking, slicing,
		 * rendering and the returned counters.
		 */
		if ( $reset ) {
			$offset = 0;
		}

		$ids = $pool['ids'];

		if ( empty( $ids ) || $offset >= count( $ids ) ) {
			wp_send_json_success(
				array(
					'html'     => '',
					'has_more' => false,
					'offset'   => $offset,
					'loaded'   => $offset,
					'reset'    => $reset,
					'total'    => isset( $pool['total'] ) ? (int) $pool['total'] : 0,
					'token'    => self::pool_response_token( $pool ),
				)
			);
			wp_die();
		}

		/*
		 * Page size priority: explicit override > snapshot page size (BUG-03:
		 * every page of a snapshot uses the same size as its first page) >
		 * current settings (only for snapshots without a stored size).
		 */
		if ( isset( $override['count'] ) ) {
			$number = (int) $override['count'];
		} elseif ( isset( $pool['number'] ) && (int) $pool['number'] > 0 ) {
			$number = (int) $pool['number'];
		} else {
			$number = (int) Rpba_Settings::get()['rpba_number_of_posts'];
		}

		$number = max( 1, min( RPBA_MAX_COUNT, $number ) );
		// The slice this page COVERS in the pool — entries skipped at render
		// time (deleted/unpublished) are still covered by the advancement.
		$slice    = min( $number, count( $ids ) - $offset );
		$has_more = ( $offset + $slice ) < count( $ids );

		$html = Rpba_Renderer::render(
			$post_id,
			array_merge( $override, array( 'offset' => $offset ) ),
			'ajax',
			$pool
		);

		wp_reset_postdata();

		/*
		 * Offset advancement is INDEPENDENT of the number of successfully
		 * rendered items: the counter moves past every pool entry this page
		 * covered, so a deleted/unpublished entry can never be re-served
		 * (and thus never rendered twice) on the following page.
		 */
		$loaded = $offset + $slice;

		wp_send_json_success(
			array(
				'html'     => $html,
				'has_more' => $has_more,
				'offset'   => $offset,
				'loaded'   => $loaded,
				'reset'    => $reset,
				'total'    => (int) $pool['total'],
				'token'    => self::pool_response_token( $pool ),
			)
		);
		wp_die();
	}

	/**
	 * Token echoed back to the client (FIX-03): the snapshot lookup token
	 * when query caching is enabled, or the stateless pool fingerprint when
	 * it is disabled. Both are opaque 32-hex strings for the frontend.
	 *
	 * @param array $pool Resolved pool.
	 * @return string 32-hex token (may be '' only for malformed pools).
	 */
	protected static function pool_response_token( $pool ) {
		if ( isset( $pool['cache_key'] ) && '' !== (string) $pool['cache_key'] ) {
			return (string) $pool['cache_key'];
		}

		return isset( $pool['fingerprint'] ) ? (string) $pool['fingerprint'] : '';
	}
}
add_action( 'wp_ajax_rpba_load_more', array( 'Rpba_Ajax', 'handle' ) );
add_action( 'wp_ajax_nopriv_rpba_load_more', array( 'Rpba_Ajax', 'handle' ) );
