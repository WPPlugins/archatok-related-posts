<?php
/**
 * HTML renderer for ArchaTok Related Posts.
 *
 * Produces the section markup for the four layouts (grid, list, compact,
 * overlay) with CSS custom properties, semantic HTML, accessibility
 * attributes and the Load More wiring. All output is escaped; all values
 * are validated before use.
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
 * Renderer (static methods; stateless).
 */
class Rpba_Renderer {


	/**
	 * Validate an override payload into the CANONICAL override contract.
	 *
	 * The canonical contract uses public keys only — `count` (1..20),
	 * `layout` (grid|list|compact|overlay) and `title` (plain text, 200
	 * chars) — and is shared by the shortcode, the block, the renderer
	 * markup (data-rpba-override), the frontend JavaScript and the AJAX
	 * endpoint (BUG-01). Internal option keys (rpba_number_of_posts,
	 * rpba_layout, rpba_title) are still accepted on input for backward
	 * compatibility but never emitted.
	 *
	 * In lenient mode (shortcode/block attributes) invalid fields are
	 * silently dropped. In strict mode (AJAX) ANY present-but-invalid field
	 * returns a WP_Error — partially invalid payloads are rejected, never
	 * partially applied.
	 *
	 * @param mixed $override Raw override array.
	 * @param bool  $strict   Reject invalid fields instead of dropping them.
	 * @return array|WP_Error Canonical override ('count'|'layout'|'title' keys, valid fields only).
	 */
	public static function validate_override( $override, $strict = false ) {
		if ( ! is_array( $override ) ) {
			return $strict
				? new WP_Error( 'rpba_invalid_override', 'Override payload must be an object.' )
				: array();
		}

		$out           = array();
		$present_count = 0;
		$valid_count   = 0;

		// --- count ---
		if ( isset( $override['count'] ) || isset( $override['rpba_number_of_posts'] ) ) {
			++$present_count;
			$count    = isset( $override['count'] ) ? $override['count'] : $override['rpba_number_of_posts'];
			$is_valid = is_int( $count )
				? ( $count > 0 )
				: ( is_string( $count ) && ctype_digit( $count ) && '' !== $count );

			if ( $is_valid ) {
				$out['count'] = max( 1, min( RPBA_MAX_COUNT, (int) $count ) );
				++$valid_count;
			} elseif ( $strict ) {
				return new WP_Error( 'rpba_invalid_count', 'The count override must be a positive integer between 1 and 20.' );
			}
		}

		// --- layout ---
		if ( isset( $override['layout'] ) || isset( $override['rpba_layout'] ) ) {
			++$present_count;
			$layout = isset( $override['layout'] ) ? $override['layout'] : $override['rpba_layout'];

			if ( is_string( $layout ) && in_array( $layout, array( 'grid', 'list', 'compact', 'overlay' ), true ) ) {
				$out['layout'] = $layout;
				++$valid_count;
			} elseif ( $strict ) {
				return new WP_Error( 'rpba_invalid_layout', 'The layout override must be one of: grid, list, compact, overlay.' );
			}
		}

		// --- title ---
		if ( isset( $override['title'] ) || isset( $override['rpba_title'] ) ) {
			++$present_count;
			$title = isset( $override['title'] ) ? $override['title'] : $override['rpba_title'];

			if ( is_string( $title ) ) {
				$clean = wp_html_excerpt( trim( sanitize_text_field( $title ) ), 200, '' );

				if ( '' !== $clean ) {
					$out['title'] = $clean;
					++$valid_count;
				} elseif ( $strict ) {
					return new WP_Error( 'rpba_invalid_title', 'The title override must be a non-empty string.' );
				}
			} elseif ( $strict ) {
				return new WP_Error( 'rpba_invalid_title', 'The title override must be a non-empty string.' );
			}
		}

		// Strict mode: a payload that yielded no valid field at all is invalid.
		if ( $strict && 0 === $valid_count ) {
			return new WP_Error( 'rpba_invalid_override', 'Override payload contained no valid fields.' );
		}

		return $out;
	}

	/**
	 * Whether related posts are disabled for a specific post (meta box).
	 *
	 * @param int $post_id Source post ID.
	 * @return bool True when the per-post disable flag is set.
	 */
	public static function is_disabled_for_post( $post_id ) {
		return (bool) get_post_meta( absint( $post_id ), '_rpba_disable', true );
	}

	/**
	 * Build the inline CSS custom properties for the section container.
	 *
	 * @param array $opts Validated settings.
	 * @return string style="…" attribute content (escaped), or '' when empty.
	 */
	public static function build_style_attr( $opts ) {
		$vars = array();

		if ( $opts['rpba_columns_desktop'] >= 1 ) {
			$vars[] = '--rpba-cols:' . (int) $opts['rpba_columns_desktop'];
		}

		if ( $opts['rpba_columns_mobile'] >= 1 ) {
			$vars[] = '--rpba-cols-mobile:' . (int) $opts['rpba_columns_mobile'];
		}

		if ( $opts['rpba_spacing'] > 0 ) {
			$vars[] = '--rpba-gap:' . (int) $opts['rpba_spacing'] . 'px';
		}

		if ( $opts['rpba_border_radius'] > 0 ) {
			$vars[] = '--rpba-radius:' . (int) $opts['rpba_border_radius'] . 'px';
		}

		if ( '' !== $opts['rpba_color_accent'] ) {
			$vars[] = '--rpba-accent:' . $opts['rpba_color_accent'];
		}

		if ( '' !== $opts['rpba_color_background'] ) {
			$vars[] = '--rpba-card-bg:' . $opts['rpba_color_background'];
		}

		if ( '' !== $opts['rpba_color_text'] ) {
			$vars[] = '--rpba-text:' . $opts['rpba_color_text'];
		}

		if ( empty( $vars ) ) {
			return '';
		}

		return ' style="' . esc_attr( implode( ';', $vars ) ) . '"';
	}

	/**
	 * Render one related post list item.
	 *
	 * @param WP_Post $post              The related post object.
	 * @param array   $opts              Validated settings.
	 * @param string  $target_attr       Target/rel attribute string for links.
	 * @param array   $post_content_cache Pre-fetched post_content keyed by ID.
	 * @param string  $layout            Active layout slug (grid|list|compact|overlay).
	 * @return string HTML for a single <li> item.
	 */
	public static function build_item_html( $post, $opts, $target_attr, $post_content_cache, $layout ) {
		$item_id    = absint( $post->ID );
		$permalink  = esc_url( get_permalink( $item_id ) );
		$show_thumb = ! empty( $opts['rpba_show_thumbnail'] ) && 'compact' !== $layout;

		$html = '<li class="rpba-post-item rpba-item-' . esc_attr( $layout ) . '">';

		// Thumbnail markup (grid/list/overlay).
		if ( $show_thumb ) {
			if ( has_post_thumbnail( $item_id ) ) {
				$thumb = get_the_post_thumbnail( $item_id, $opts['rpba_thumbnail_size'], array( 'loading' => 'lazy' ) );
			} else {
				$thumb = '<img src="' . esc_url( RPBA_PLUGIN_URL . 'assets/images/no-image.svg' ) . '" alt="" loading="lazy">';
			}

			if ( 'overlay' === $layout ) {
				/*
				 * Overlay layout: the thumbnail IS the primary link and the
				 * overlaid title is its accessible name (BUG-02). Unlike the
				 * decorative grid/list thumbnail links, this link must stay
				 * keyboard reachable — no aria-hidden/tabindex="-1".
				 */
				$html .= '<a class="rpba-overlay-link" href="' . $permalink . '"' . $target_attr . '>' . $thumb;
				$html .= '<span class="rpba-overlay-shade"></span>';
				$html .= '<span class="rpba-overlay-title">' . esc_html( get_the_title( $item_id ) ) . '</span>';
				$html .= '</a>';

				// Overlay shows date/category optionally under the title.
				$meta_bits = self::overlay_meta_bits( $item_id, $opts );
				if ( '' !== $meta_bits ) {
					$html .= '<span class="rpba-overlay-meta">' . $meta_bits . '</span>';
				}

				$html .= '</li>';

				return $html;
			}

			$html .= '<a class="rpba-thumbnail-link" href="' . $permalink . '"' . $target_attr . ' aria-hidden="true" tabindex="-1">' . $thumb . '</a>';
		}

		$html .= '<div class="rpba-post-info">';

		// Meta row (date / author / category / read time).
		$meta = self::build_meta_html( $item_id, $opts, $post_content_cache );

		if ( '' !== $meta ) {
			$html .= '<div class="rpba-meta">' . $meta . '</div>';
		}

		$html .= '<a class="rpba-post-title" href="' . $permalink . '"' . $target_attr . '>';
		$html .= esc_html( get_the_title( $item_id ) );
		$html .= '</a>';

		// Excerpt (not shown in compact/overlay layouts).
		if ( ! empty( $opts['rpba_show_excerpt'] ) && in_array( $layout, array( 'grid', 'list' ), true ) ) {
			$excerpt = self::build_excerpt_text( $item_id, $post_content_cache );

			if ( '' !== $excerpt ) {
				$html .= '<p class="rpba-excerpt">' . esc_html( wp_trim_words( $excerpt, 15, '…' ) ) . '</p>';
			}
		}

		$html .= '</div>';
		$html .= '</li>';

		return $html;
	}

	/**
	 * Meta fragments for the overlay layout (date / category only).
	 *
	 * @param int   $item_id Related post ID.
	 * @param array $opts    Validated settings.
	 * @return string Escaped meta markup ('' when nothing enabled).
	 */
	protected static function overlay_meta_bits( $item_id, $opts ) {
		$bits = array();

		if ( ! empty( $opts['rpba_show_date'] ) ) {
			$bits[] = '<span class="rpba-date">' . esc_html( get_the_date( '', $item_id ) ) . '</span>';
		}

		if ( ! empty( $opts['rpba_show_category'] ) ) {
			$categories = get_the_category( $item_id );

			if ( is_array( $categories ) && ! empty( $categories ) ) {
				$bits[] = '<span class="rpba-cat">' . esc_html( $categories[0]->name ) . '</span>';
			}
		}

		return implode( '', $bits );
	}

	/**
	 * Meta row fragments (date / author / category / read time).
	 *
	 * @param int   $item_id            Related post ID.
	 * @param array $opts               Validated settings.
	 * @param array $post_content_cache Pre-fetched content keyed by ID.
	 * @return string Escaped meta markup ('' when nothing enabled).
	 */
	protected static function build_meta_html( $item_id, $opts, $post_content_cache ) {
		$bits = array();

		if ( ! empty( $opts['rpba_show_date'] ) ) {
			$bits[] = '<span class="rpba-date">' . esc_html( get_the_date( '', $item_id ) ) . '</span>';
		}

		if ( ! empty( $opts['rpba_show_author'] ) ) {
			$author = get_the_author_meta( 'display_name', absint( get_post_field( 'post_author', $item_id ) ) );

			if ( '' !== $author ) {
				$bits[] = '<span class="rpba-author">' . esc_html( $author ) . '</span>';
			}
		}

		if ( ! empty( $opts['rpba_show_category'] ) ) {
			$categories = get_the_category( $item_id );

			if ( is_array( $categories ) && ! empty( $categories ) ) {
				$bits[] = '<span class="rpba-cat">' . esc_html( $categories[0]->name ) . '</span>';
			}
		}

		if ( ! empty( $opts['rpba_show_read_time'] ) ) {
			$raw_content = isset( $post_content_cache[ $item_id ] )
				? $post_content_cache[ $item_id ]
				: get_post_field( 'post_content', $item_id );
			// Display minimum is 1 minute (empty content still reads as < 1 min).
			$minutes = max( 1, Rpba_Word_Count::reading_minutes( $raw_content ) );
			/* translators: %d: Estimated reading time in minutes. */
			$bits[] = '<span class="rpba-read-time">' . esc_html( sprintf( __( '%d min read', 'archatok-related-posts' ), $minutes ) ) . '</span>';
		}

		return implode( '', $bits );
	}

	/**
	 * Build a plain-text excerpt without firing the_content filters.
	 *
	 * Uses the manual excerpt when present; otherwise the content before the
	 * More tag, with shortcodes stripped and entities decoded once so the
	 * final esc_html() cannot double-escape.
	 *
	 * @param int   $item_id            Related post ID.
	 * @param array $post_content_cache Pre-fetched content keyed by ID.
	 * @return string Plain text excerpt ('' when none).
	 */
	protected static function build_excerpt_text( $item_id, $post_content_cache ) {
		$post_obj    = get_post( $item_id );
		$has_manual  = ( $post_obj && ! empty( $post_obj->post_excerpt ) );
		$raw_excerpt = $has_manual
			? $post_obj->post_excerpt
			: ( isset( $post_content_cache[ $item_id ] )
				? $post_content_cache[ $item_id ]
				: get_post_field( 'post_content', $item_id ) );

		if ( ! $has_manual ) {
			if ( false !== strpos( $raw_excerpt, '<!--more' ) ) {
				$raw_excerpt = strstr( $raw_excerpt, '<!--more', true );
			}

			$raw_excerpt = strip_shortcodes( $raw_excerpt );
		}

		return trim( wp_strip_all_tags( html_entity_decode( $raw_excerpt, ENT_QUOTES, 'UTF-8' ) ) );
	}


	/**
	 * Render the complete related-posts section.
	 *
	 * Used by the content placement, the shortcode, the block, the widget
	 * and the AJAX endpoint. The AJAX endpoint resolves the result pool by
	 * its snapshot token and passes it in ($pool), so every page of a
	 * session is served from the same result set; all other paths build
	 * the pool from the shared engine pipeline.
	 *
	 * @param int        $post_id  Source post ID.
	 * @param array      $override Optional overrides (canonical or internal keys).
	 * @param string     $context  Render context (auto|shortcode|block|widget|ajax).
	 * @param array|null $pool     Optional pre-resolved result pool (AJAX).
	 * @return string Section HTML ('' when nothing should be shown).
	 */
	public static function render( $post_id, $override = array(), $context = 'auto', $pool = null ) {
		/*
		 * Context guard (single choke point for every display path):
		 * never render inside feeds, embeds, while an excerpt is being
		 * generated (themes that call the_excerpt on single views), or in
		 * REST responses — except the block-editor preview route, which is
		 * exactly where ServerSideRender needs the markup.
		 */
		if ( is_feed() || is_embed() || doing_filter( 'get_the_excerpt' ) ) {
			return '';
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$rest_route = isset( $GLOBALS['wp']->query_vars['rest_route'] )
				? (string) $GLOBALS['wp']->query_vars['rest_route']
				: '';

			// '/block-render' matches both 'block-render' (WP <= 6.x) and
			// 'block-renderer' (WP 7.x) REST route names.
			if ( false === strpos( $rest_route, '/block-render' ) ) {
				return '';
			}
		}

		$post_id = absint( $post_id );
		$post    = get_post( $post_id );

		if ( ! rpba_can_display_for_post( $post ) ) {
			return '';
		}

		if ( self::is_disabled_for_post( $post_id ) ) {
			return '';
		}

		$opts           = Rpba_Settings::get();
		$clean_override = self::validate_override( $override );

		// Canonical override (BUG-01) → internal option keys for merging.
		$internal_override = array();

		if ( is_array( $clean_override ) ) {
			if ( isset( $clean_override['count'] ) ) {
				$internal_override['rpba_number_of_posts'] = (int) $clean_override['count'];
			}

			if ( isset( $clean_override['layout'] ) ) {
				$internal_override['rpba_layout'] = $clean_override['layout'];
			}

			if ( isset( $clean_override['title'] ) ) {
				$internal_override['rpba_title'] = $clean_override['title'];
			}
		} else {
			$clean_override = array();
		}

		if ( ! empty( $internal_override ) ) {
			$opts = array_merge( $opts, $internal_override );
		}

		if ( empty( $opts['rpba_post_types'] ) ) {
			return '';
		}

		/*
		 * Result pool: the AJAX endpoint passes a resolved pool (snapshot by
		 * token or fresh rebuild) so pagination is served from one stable
		 * result set (BUG-03); every other path builds it here.
		 */
		if ( null !== $pool && is_array( $pool ) && isset( $pool['ids'], $pool['total'] ) ) {
			$engine_result = $pool;
		} else {
			$engine_result = Rpba_Relevance_Engine::build_related_ids( $post_id, true );
		}

		$ids = $engine_result['ids'];

		if ( empty( $ids ) ) {
			return '';
		}

		/*
		 * Page size: an explicit count override wins; otherwise a supplied
		 * pool snapshot keeps its own page size so a settings change
		 * mid-session cannot resize later pages (BUG-03).
		 */
		$number = (int) $opts['rpba_number_of_posts'];

		if ( null !== $pool && isset( $pool['number'] ) && (int) $pool['number'] > 0 && ! isset( $clean_override['count'] ) ) {
			$number = (int) $pool['number'];
		}

		$offset      = ( 'ajax' === $context && isset( $override['offset'] ) ) ? max( 0, (int) $override['offset'] ) : 0;
		$offset      = min( $offset, max( 0, count( $ids ) - 1 ) );
		$page_ids    = array_slice( $ids, $offset, $number );
		$posts_by_id = rpba_query_page_objects( $page_ids );
		$target_attr = ! empty( $opts['rpba_open_new_tab'] ) ? ' target="_blank" rel="noopener noreferrer"' : '';
		$layout      = in_array( $opts['rpba_layout'], array( 'grid', 'list', 'compact', 'overlay' ), true ) ? $opts['rpba_layout'] : 'grid';

		// Pre-fetch content for read time and excerpt.
		$post_content_cache = array();

		if ( ! empty( $opts['rpba_show_read_time'] ) || ! empty( $opts['rpba_show_excerpt'] ) ) {
			foreach ( $posts_by_id as $rp ) {
				$post_content_cache[ $rp->ID ] = $rp->post_content;
			}
		}

		$items_html = '';

		foreach ( $page_ids as $item_id ) {
			if ( ! isset( $posts_by_id[ $item_id ] ) ) {
				continue; // Post vanished between pool and render (deleted, etc.).
			}

			$items_html .= self::build_item_html( $posts_by_id[ $item_id ], $opts, $target_attr, $post_content_cache, $layout );
		}

		if ( '' === $items_html ) {
			return '';
		}

		$is_ajax_page = ( 'ajax' === $context );

		// For AJAX pages, mark the items as newly loaded.
		if ( $is_ajax_page ) {
			$items_html = str_replace( 'class="rpba-post-item ', 'class="rpba-post-item rpba-new-item ', $items_html );
		}

		$load_more = ! empty( $opts['rpba_load_more'] ) && ! $is_ajax_page
			&& ( $offset + count( $page_ids ) ) < count( $ids );

		// AJAX pages return bare items; full sections wrap them.
		if ( $is_ajax_page ) {
			wp_reset_postdata();

			return $items_html;
		}

		$layout_class  = 'rpba-layout-' . esc_attr( $layout );
		$section_title = $opts['rpba_title'];
		$title_id      = rpba_unique_id( 'rpba-title-' );
		$list_id       = rpba_unique_id( 'rpba-list-' );

		/*
		 * Pool token (BUG-03, FIX-03): the snapshot lookup token when query
		 * caching is enabled; the stateless pool fingerprint when it is
		 * disabled (stable pagination without persistent storage). Both are
		 * opaque 32-hex strings the AJAX endpoint understands.
		 */
		$pool_token = isset( $engine_result['cache_key'] ) && '' !== (string) $engine_result['cache_key']
			? (string) $engine_result['cache_key']
			: ( isset( $engine_result['fingerprint'] ) ? (string) $engine_result['fingerprint'] : '' );

		$html  = '<section class="rpba-related-posts ' . $layout_class . '" role="region" aria-labelledby="' . esc_attr( $title_id ) . '"';
		$html .= self::build_style_attr( $opts );
		$html .= ' data-post-id="' . absint( $post_id ) . '"';
		$html .= ' data-loaded="' . count( $page_ids ) . '"';
		$html .= ' data-total="' . absint( count( $ids ) ) . '"';

		// Stable pagination snapshot token (BUG-03): the AJAX endpoint serves
		// every page from this exact result snapshot.
		if ( '' !== $pool_token ) {
			$html .= ' data-pool-token="' . esc_attr( $pool_token ) . '"';
		}

		// Canonical override contract (BUG-01): echoed back verbatim by the
		// frontend during AJAX pagination.
		if ( ! empty( $clean_override ) ) {
			$html .= ' data-rpba-override="' . esc_attr( (string) wp_json_encode( $clean_override ) ) . '"';
		}

		$html .= '>';
		$html .= '<h3 class="rpba-section-title" id="' . esc_attr( $title_id ) . '">' . esc_html( $section_title ) . '</h3>';
		$html .= '<ul class="rpba-posts-list" id="' . esc_attr( $list_id ) . '">';
		$html .= $items_html;
		$html .= '</ul>';
		$html .= '<div class="rpba-sr-only" role="status" aria-live="polite"></div>';

		if ( $load_more ) {
			$html .= '<div class="rpba-load-more-wrap">';
			$html .= '<button type="button" class="rpba-load-more-btn" data-post-id="' . absint( $post_id ) . '" aria-controls="' . esc_attr( $list_id ) . '">';
			$html .= esc_html__( 'Load More', 'archatok-related-posts' );
			$html .= '</button>';
			$html .= '</div>';
		}

		$html .= '</section>';

		// Remember that this request really rendered a section (asset loading).
		$state                     = &rpba_render_state();
		$state['section_rendered'] = true;

		if ( $load_more ) {
			$state['load_more_rendered'] = true;
		}

		wp_reset_postdata();

		return $html;
	}
}
