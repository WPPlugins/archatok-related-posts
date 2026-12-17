<?php
/**
 * Post editor controls for ArchaTok Related Posts.
 *
 * Lightweight metabox allowing authorized editors to:
 *  - disable related posts for the current post,
 *  - select manual related posts,
 *  - exclude specific posts from its results.
 *
 * Uses native WordPress APIs (add_meta_box, nonce, capability checks,
 * get_post_meta). Selections are entered as comma-separated post IDs and
 * are strictly validated on save; invalid IDs are dropped with an admin
 * notice.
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
 * Meta box manager.
 */
class Rpba_Meta_Box {

	/**
	 * Register the metabox on the enabled public post types.
	 *
	 * @return void
	 */
	public static function register() {
		$opts  = Rpba_Settings::get();
		$types = rpba_validate_post_types( $opts['rpba_post_types'] );

		foreach ( $types as $type ) {
			add_meta_box(
				'rpba_related_posts_box',
				esc_html__( 'ArchaTok Related Posts', 'archatok-related-posts' ),
				array( __CLASS__, 'render' ),
				$type,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render the metabox fields.
	 *
	 * @param WP_Post $post Current post object.
	 * @return void
	 */
	public static function render( $post ) {
		wp_nonce_field( 'rpba_meta_save', 'rpba_meta_nonce' );

		$disable      = (bool) get_post_meta( $post->ID, '_rpba_disable', true );
		$manual_ids   = get_post_meta( $post->ID, '_rpba_manual_related', true );
		$excluded_ids = get_post_meta( $post->ID, '_rpba_excluded_posts', true );
		$manual_csv   = is_array( $manual_ids ) ? implode( ', ', array_map( 'absint', $manual_ids ) ) : '';
		$excluded_csv = is_array( $excluded_ids ) ? implode( ', ', array_map( 'absint', $excluded_ids ) ) : '';
		?>
		<p>
			<label>
				<input type="checkbox" name="rpba_disable" value="1" <?php checked( $disable ); ?>>
				<?php esc_html_e( 'Disable related posts for this post', 'archatok-related-posts' ); ?>
			</label>
		</p>
		<p>
			<label for="rpba_manual_related"><strong><?php esc_html_e( 'Manual related posts', 'archatok-related-posts' ); ?></strong></label>
			<input type="text" class="widefat" id="rpba_manual_related" name="rpba_manual_related"
				value="<?php echo esc_attr( $manual_csv ); ?>" placeholder="123, 456" />
			<span class="description"><?php esc_html_e( 'Comma-separated post IDs, shown in this order before automatic matches. Only published, public posts are used.', 'archatok-related-posts' ); ?></span>
		</p>
		<p>
			<label for="rpba_excluded_posts"><strong><?php esc_html_e( 'Excluded posts', 'archatok-related-posts' ); ?></strong></label>
			<input type="text" class="widefat" id="rpba_excluded_posts" name="rpba_excluded_posts"
				value="<?php echo esc_attr( $excluded_csv ); ?>" placeholder="789" />
			<span class="description"><?php esc_html_e( 'Comma-separated post IDs that must never appear for this post.', 'archatok-related-posts' ); ?></span>
		</p>
		<?php
	}

	/**
	 * Save the metabox values.
	 *
	 * @param int $post_id Saved post ID.
	 * @return void
	 */
	public static function save( $post_id ) {
		// Nonce + capability + autosave guards.
		if ( ! isset( $_POST['rpba_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rpba_meta_nonce'] ) ), 'rpba_meta_save' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// --- Disable flag ---
		if ( ! empty( $_POST['rpba_disable'] ) ) {
			update_post_meta( $post_id, '_rpba_disable', 1 );
		} else {
			delete_post_meta( $post_id, '_rpba_disable' );
		}

		// --- Manual related posts (validated against published public posts) ---
		$manual_raw     = isset( $_POST['rpba_manual_related'] ) ? sanitize_text_field( wp_unslash( $_POST['rpba_manual_related'] ) ) : '';
		$manual         = self::validate_selection_ids( rpba_parse_id_list( $manual_raw ), $post_id );
		$invalid_manual = array_diff( rpba_parse_id_list( $manual_raw ), $manual );

		if ( ! empty( $manual ) ) {
			update_post_meta( $post_id, '_rpba_manual_related', array_map( 'absint', array_values( $manual ) ) );
		} else {
			delete_post_meta( $post_id, '_rpba_manual_related' );
		}

		// --- Excluded posts (validated) ---
		$excluded_raw     = isset( $_POST['rpba_excluded_posts'] ) ? sanitize_text_field( wp_unslash( $_POST['rpba_excluded_posts'] ) ) : '';
		$excluded         = self::validate_selection_ids( rpba_parse_id_list( $excluded_raw ), $post_id );
		$invalid_excluded = array_diff( rpba_parse_id_list( $excluded_raw ), $excluded );

		if ( ! empty( $excluded ) ) {
			update_post_meta( $post_id, '_rpba_excluded_posts', array_map( 'absint', array_values( $excluded ) ) );
		} else {
			delete_post_meta( $post_id, '_rpba_excluded_posts' );
		}

		// Surface dropped IDs so editors understand what was not saved.
		$invalid = array_merge( $invalid_manual, $invalid_excluded );

		if ( ! empty( $invalid ) ) {
			set_transient(
				'rpba_meta_notice_' . get_current_user_id(),
				array(
					'ids'  => array_map( 'absint', $invalid ),
					'post' => absint( $post_id ),
				),
				60
			);
		}

		/*
		 * PERF-01: no global cache bump here — post-level meta (manual
		 * selections, exclusions) is part of the cache key, so saving this
		 * post's meta already invalidates exactly its own cached result.
		 */
	}

	/**
	 * Keep only IDs that exist, are published, belong to a public post type
	 * and are not the source post itself.
	 *
	 * @param int[] $ids      Candidate IDs.
	 * @param int   $post_id  Source post ID.
	 * @return int[] Validated IDs.
	 */
	protected static function validate_selection_ids( $ids, $post_id ) {
		$valid = array();

		foreach ( (array) $ids as $id ) {
			$id = absint( $id );

			if ( $id < 1 || absint( $post_id ) === $id ) {
				continue;
			}

			$target = get_post( $id );

			/*
			 * BUG-05: identical eligibility to engine results — published,
			 * public post type, and unlocked for every visitor (the raw
			 * password field, NOT the cookie-aware post_password_required).
			 */
			if ( ! rpba_post_is_public( $target ) ) {
				continue;
			}

			$opts  = Rpba_Settings::get();
			$types = rpba_validate_post_types( $opts['rpba_post_types'] );

			if ( empty( $types ) || ! in_array( $target->post_type, $types, true ) ) {
				continue;
			}

			$valid[] = $id;
		}

		return array_values( array_unique( $valid ) );
	}

	/**
	 * Show an admin notice listing dropped IDs (transient-based, one render).
	 *
	 * @return void
	 */
	public static function admin_notice() {
		$notice = get_transient( 'rpba_meta_notice_' . get_current_user_id() );

		if ( ! is_array( $notice ) || empty( $notice['ids'] ) ) {
			return;
		}

		delete_transient( 'rpba_meta_notice_' . get_current_user_id() );
		?>
		<div class="notice notice-warning is-dismissible">
			<p>
				<?php
				/* translators: %s: comma-separated post IDs. */
				echo esc_html( sprintf( __( 'ArchaTok Related Posts: these IDs were skipped because they are not published public posts: %s', 'archatok-related-posts' ), implode( ', ', $notice['ids'] ) ) );
				?>
			</p>
		</div>
		<?php
	}
}
add_action( 'add_meta_boxes', array( 'Rpba_Meta_Box', 'register' ) );
add_action( 'save_post', array( 'Rpba_Meta_Box', 'save' ) );
add_action( 'admin_notices', array( 'Rpba_Meta_Box', 'admin_notice' ) );
