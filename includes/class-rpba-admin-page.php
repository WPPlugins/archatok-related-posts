<?php
/**
 * Admin settings page for ArchaTok Related Posts.
 *
 * Native WordPress Settings API: register_setting with a sanitize
 * callback, settings_fields() nonce, accessible native controls (labels,
 * selects, checkboxes, number/color inputs). Six small sections; no React,
 * no UI framework, no external assets.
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
 * Admin page manager.
 */
class Rpba_Admin_Page {

	/**
	 * Add the settings page under Settings.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_options_page(
			esc_html__( 'ArchaTok Related Posts Settings', 'archatok-related-posts' ),
			esc_html__( 'ArchaTok Related Posts', 'archatok-related-posts' ),
			'manage_options',
			'rpba_related_posts',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register the setting group with the Settings API.
	 *
	 * @return void
	 */
	public static function register_setting() {
		register_setting(
			'rpba_settings_group',
			'rpba_settings',
			array(
				'sanitize_callback' => array( 'Rpba_Settings', 'sanitize' ),
			)
		);
	}

	/**
	 * Clear the related-posts cache (cache salt bump).
	 *
	 * Runs on the settings page when the clear-cache button is submitted;
	 * requires manage_options and a settings-page nonce.
	 *
	 * @return void
	 */
	public static function handle_clear_cache() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! isset( $_POST['rpba_clear_cache'] ) ) {
			return;
		}

		if ( ! isset( $_POST['rpba_clear_cache_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rpba_clear_cache_nonce'] ) ), 'rpba_clear_cache' ) ) {
			return;
		}

		rpba_bump_cache_salt();

		set_transient(
			'rpba_cache_cleared_' . get_current_user_id(),
			1,
			60
		);
	}

	/**
	 * Show a one-time confirmation after clearing the cache.
	 *
	 * @return void
	 */
	public static function cache_cleared_notice() {
		if ( is_admin() && get_transient( 'rpba_cache_cleared_' . get_current_user_id() ) ) {
			delete_transient( 'rpba_cache_cleared_' . get_current_user_id() );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'ArchaTok Related Posts: cached results cleared.', 'archatok-related-posts' ) . '</p></div>';
		}
	}

	/**
	 * Render a checkbox toggle row.
	 *
	 * @param array  $opts  Settings.
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $desc  Description.
	 * @return void
	 */
	protected static function toggle( $opts, $key, $label, $desc ) {
		?>
		<div class="rpba-field rpba-toggle-field">
			<div class="rpba-toggle-info">
				<label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
				<p class="rpba-desc"><?php echo esc_html( $desc ); ?></p>
			</div>
			<label class="rpba-switch">
				<input type="checkbox" id="<?php echo esc_attr( $key ); ?>"
					name="rpba_settings[<?php echo esc_attr( $key ); ?>]"
					value="1" <?php checked( $opts[ $key ], '1' ); ?> />
				<span class="rpba-slider"></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Render a number input row.
	 *
	 * @param array  $opts    Settings.
	 * @param string $key     Setting key.
	 * @param string $label   Label.
	 * @param int    $min     Min value.
	 * @param int    $max     Max value.
	 * @param string $desc    Description.
	 * @return void
	 */
	protected static function number( $opts, $key, $label, $min, $max, $desc = '' ) {
		?>
		<div class="rpba-field">
			<label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="number" id="<?php echo esc_attr( $key ); ?>"
				name="rpba_settings[<?php echo esc_attr( $key ); ?>]"
				value="<?php echo esc_attr( $opts[ $key ] ); ?>" min="<?php echo esc_attr( $min ); ?>"
				max="<?php echo esc_attr( $max ); ?>" />
			<?php if ( '' !== $desc ) : ?>
			<p class="rpba-desc"><?php echo esc_html( $desc ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the settings page HTML.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$opts           = Rpba_Settings::get();
		$all_post_types = get_post_types( array( 'public' => true ), 'objects' );
		$exclude_types  = array( 'attachment', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles' );
		$checked_types  = (array) $opts['rpba_post_types'];
		?>
		<div class="wrap rpba-settings-wrap">

			<div class="rpba-admin-header">
				<span class="dashicons dashicons-images-alt2"></span>
				<div>
					<h1><?php esc_html_e( 'ArchaTok Related Posts', 'archatok-related-posts' ); ?></h1>
					<p><?php esc_html_e( 'Scored relevance matching with four layouts, manual control, and lightweight caching.', 'archatok-related-posts' ); ?></p>
				</div>
			</div>

			<?php settings_errors(); ?>

			<form action="options.php" method="post">
				<?php settings_fields( 'rpba_settings_group' ); ?>

				<div class="rpba-settings-grid">

					<!-- ===== GENERAL ===== -->
					<div class="rpba-settings-card">
						<h2 class="rpba-card-title">
							<span class="dashicons dashicons-admin-settings"></span>
							<?php esc_html_e( 'General', 'archatok-related-posts' ); ?>
						</h2>

						<div class="rpba-field">
							<label for="rpba_title"><?php esc_html_e( 'Section Heading', 'archatok-related-posts' ); ?></label>
							<input type="text" id="rpba_title" name="rpba_settings[rpba_title]"
								value="<?php echo esc_attr( $opts['rpba_title'] ); ?>" />
							<p class="rpba-desc"><?php esc_html_e( 'The heading displayed above the related posts.', 'archatok-related-posts' ); ?></p>
						</div>

						<?php
						self::number( $opts, 'rpba_number_of_posts', __( 'Number of Posts', 'archatok-related-posts' ), 1, 20, __( 'How many posts to show at once (1–20).', 'archatok-related-posts' ) );
						self::toggle( $opts, 'rpba_open_new_tab', __( 'Open Links in New Tab', 'archatok-related-posts' ), __( 'Add target="_blank" to all related post links.', 'archatok-related-posts' ) );
						?>

						<div class="rpba-field" style="margin-top:20px;">
							<label><?php esc_html_e( 'Post Types', 'archatok-related-posts' ); ?></label>
							<div class="rpba-checkbox-group">
							<?php
							foreach ( $all_post_types as $pt ) {
								if ( in_array( $pt->name, $exclude_types, true ) ) {
									continue;
								}
								?>
								<label class="rpba-checkbox-label">
									<input type="checkbox"
										name="rpba_settings[rpba_post_types][]"
										value="<?php echo esc_attr( $pt->name ); ?>"
										<?php checked( in_array( $pt->name, $checked_types, true ), true ); ?>>
									<?php echo esc_html( $pt->labels->singular_name ); ?>
								</label>
								<?php
							}
							?>
							</div>
							<p class="rpba-desc"><?php esc_html_e( 'Where the section can be shown and which types can appear as results.', 'archatok-related-posts' ); ?></p>
						</div>
					</div>

					<!-- ===== RELEVANCE ===== -->
					<div class="rpba-settings-card">
						<h2 class="rpba-card-title">
							<span class="dashicons dashicons-filter"></span>
							<?php esc_html_e( 'Relevance', 'archatok-related-posts' ); ?>
						</h2>
						<p class="rpba-desc" style="margin:0 0 14px;">
							<?php esc_html_e( 'Weights are relative: the weighted factors are normalized so the total score stays within 0–100 for any configuration, preserving each weight\'s share. Higher weight = stronger influence.', 'archatok-related-posts' ); ?>
						</p>

						<?php
						self::number( $opts, 'rpba_weight_category', __( 'Shared Categories Weight', 'archatok-related-posts' ), 0, 100 );
						self::number( $opts, 'rpba_weight_tag', __( 'Shared Tags Weight', 'archatok-related-posts' ), 0, 100 );
						self::number( $opts, 'rpba_weight_title', __( 'Title Keywords Weight', 'archatok-related-posts' ), 0, 100 );
						self::number( $opts, 'rpba_weight_recency', __( 'Recency Weight', 'archatok-related-posts' ), 0, 100 );
						self::number( $opts, 'rpba_recency_window_days', __( 'Recency Window (days)', 'archatok-related-posts' ), 7, 3650, __( 'Newer posts score higher within this window.', 'archatok-related-posts' ) );
						self::toggle( $opts, 'rpba_use_custom_taxonomies', __( 'Match Custom Taxonomies', 'archatok-related-posts' ), __( 'Also score shared terms from registered public custom taxonomies.', 'archatok-related-posts' ) );
						self::toggle( $opts, 'rpba_fallback_enabled', __( 'Fallback to Recent Posts', 'archatok-related-posts' ), __( 'When fewer relevant posts exist, fill with the most recent published posts.', 'archatok-related-posts' ) );
						?>
					</div>

					<!-- ===== DISPLAY ===== -->
					<div class="rpba-settings-card">
						<h2 class="rpba-card-title">
							<span class="dashicons dashicons-admin-appearance"></span>
							<?php esc_html_e( 'Display', 'archatok-related-posts' ); ?>
						</h2>

						<div class="rpba-field">
							<label for="rpba_layout"><?php esc_html_e( 'Layout', 'archatok-related-posts' ); ?></label>
							<select id="rpba_layout" name="rpba_settings[rpba_layout]">
								<option value="grid" <?php selected( $opts['rpba_layout'], 'grid' ); ?>><?php esc_html_e( 'Grid', 'archatok-related-posts' ); ?></option>
								<option value="list" <?php selected( $opts['rpba_layout'], 'list' ); ?>><?php esc_html_e( 'List', 'archatok-related-posts' ); ?></option>
								<option value="compact" <?php selected( $opts['rpba_layout'], 'compact' ); ?>><?php esc_html_e( 'Compact Text', 'archatok-related-posts' ); ?></option>
								<option value="overlay" <?php selected( $opts['rpba_layout'], 'overlay' ); ?>><?php esc_html_e( 'Image Overlay', 'archatok-related-posts' ); ?></option>
							</select>
						</div>

						<?php
						self::number( $opts, 'rpba_columns_desktop', __( 'Columns (Desktop)', 'archatok-related-posts' ), 1, 6 );
						self::number( $opts, 'rpba_columns_mobile', __( 'Columns (Mobile)', 'archatok-related-posts' ), 1, 3 );
						self::number( $opts, 'rpba_spacing', __( 'Card Spacing (px)', 'archatok-related-posts' ), 0, 64, __( '0 = use the stylesheet default.', 'archatok-related-posts' ) );
						self::number( $opts, 'rpba_border_radius', __( 'Card Border Radius (px)', 'archatok-related-posts' ), 0, 40, __( '0 = use the stylesheet default.', 'archatok-related-posts' ) );
						?>

						<div class="rpba-field">
							<label for="rpba_thumbnail_size"><?php esc_html_e( 'Thumbnail Size', 'archatok-related-posts' ); ?></label>
							<select id="rpba_thumbnail_size" name="rpba_settings[rpba_thumbnail_size]">
								<?php
								$sizes = array(
									'thumbnail'    => __( 'Thumbnail (150×150)', 'archatok-related-posts' ),
									'medium'       => __( 'Medium (300×300)', 'archatok-related-posts' ),
									'medium_large' => __( 'Medium Large (768w)', 'archatok-related-posts' ),
									'large'        => __( 'Large (1024w)', 'archatok-related-posts' ),
								);
								foreach ( $sizes as $val => $label ) {
									echo '<option value="' . esc_attr( $val ) . '"' . selected( $opts['rpba_thumbnail_size'], $val, false ) . '>' . esc_html( $label ) . '</option>';
								}
								?>
							</select>
						</div>

						<div class="rpba-field">
							<label><?php esc_html_e( 'Colors (empty = inherit from theme)', 'archatok-related-posts' ); ?></label>
							<div class="rpba-color-row">
								<label class="rpba-color-label"><input type="color" name="rpba_settings[rpba_color_accent]" value="<?php echo esc_attr( '' !== $opts['rpba_color_accent'] ? $opts['rpba_color_accent'] : '#1a73e8' ); ?>" /> <?php esc_html_e( 'Accent', 'archatok-related-posts' ); ?></label>
								<label class="rpba-color-label"><input type="color" name="rpba_settings[rpba_color_background]" value="<?php echo esc_attr( '' !== $opts['rpba_color_background'] ? $opts['rpba_color_background'] : '#ffffff' ); ?>" /> <?php esc_html_e( 'Card Background', 'archatok-related-posts' ); ?></label>
								<label class="rpba-color-label"><input type="color" name="rpba_settings[rpba_color_text]" value="<?php echo esc_attr( '' !== $opts['rpba_color_text'] ? $opts['rpba_color_text'] : '#1a1a1a' ); ?>" /> <?php esc_html_e( 'Text', 'archatok-related-posts' ); ?></label>
							</div>
						</div>

						<?php
						self::toggle( $opts, 'rpba_show_thumbnail', __( 'Show Thumbnails', 'archatok-related-posts' ), __( 'Not applied to the Compact Text layout.', 'archatok-related-posts' ) );
						self::toggle( $opts, 'rpba_show_excerpt', __( 'Show Excerpt', 'archatok-related-posts' ), __( 'Grid and List layouts only.', 'archatok-related-posts' ) );
						self::toggle( $opts, 'rpba_show_date', __( 'Show Publish Date', 'archatok-related-posts' ), __( 'Display the post publish date.', 'archatok-related-posts' ) );
						self::toggle( $opts, 'rpba_show_author', __( 'Show Author', 'archatok-related-posts' ), __( 'Display the post author name.', 'archatok-related-posts' ) );
						self::toggle( $opts, 'rpba_show_category', __( 'Show Category', 'archatok-related-posts' ), __( 'Display the first category name.', 'archatok-related-posts' ) );
						self::toggle( $opts, 'rpba_show_read_time', __( 'Show Reading Time', 'archatok-related-posts' ), __( 'Estimated reading time (~200 words/min, ~400 CJK chars/min).', 'archatok-related-posts' ) );
						?>
					</div>

					<!-- ===== PLACEMENT ===== -->
					<div class="rpba-settings-card">
						<h2 class="rpba-card-title">
							<span class="dashicons dashicons-editor-insertmore"></span>
							<?php esc_html_e( 'Placement', 'archatok-related-posts' ); ?>
						</h2>

						<div class="rpba-field">
							<label for="rpba_placement"><?php esc_html_e( 'Automatic Placement', 'archatok-related-posts' ); ?></label>
							<select id="rpba_placement" name="rpba_settings[rpba_placement]">
								<option value="after" <?php selected( $opts['rpba_placement'], 'after' ); ?>><?php esc_html_e( 'After post content', 'archatok-related-posts' ); ?></option>
								<option value="before" <?php selected( $opts['rpba_placement'], 'before' ); ?>><?php esc_html_e( 'Before post content', 'archatok-related-posts' ); ?></option>
								<option value="none" <?php selected( $opts['rpba_placement'], 'none' ); ?>><?php esc_html_e( 'Disabled (use shortcode, block or widget)', 'archatok-related-posts' ); ?></option>
							</select>
							<p class="rpba-desc"><?php esc_html_e( 'Auto-placement is skipped automatically when the shortcode or the block is already present in the post content, and it never renders inside feeds, embeds or REST responses.', 'archatok-related-posts' ); ?></p>
						</div>

						<p class="rpba-desc">
							<strong><?php esc_html_e( 'Other placements:', 'archatok-related-posts' ); ?></strong><br />
							<code>[rpba_related_posts]</code> —
							<?php esc_html_e( 'shortcode with optional', 'archatok-related-posts' ); ?>
							<code>count</code>, <code>layout</code>, <code>title</code> —
							<?php esc_html_e( 'attributes.', 'archatok-related-posts' ); ?><br />
							<?php esc_html_e( '“ArchaTok Related Posts” block in the editor; “ArchaTok Related Posts” widget; per-post controls in the post editor sidebar.', 'archatok-related-posts' ); ?>
						</p>
					</div>

					<!-- ===== EXCLUSIONS ===== -->
					<div class="rpba-settings-card">
						<h2 class="rpba-card-title">
							<span class="dashicons dashicons-hidden"></span>
							<?php esc_html_e( 'Exclusions', 'archatok-related-posts' ); ?>
						</h2>

						<div class="rpba-field">
							<label for="rpba_excluded_post_ids"><?php esc_html_e( 'Excluded Post IDs', 'archatok-related-posts' ); ?></label>
							<input type="text" class="widefat" id="rpba_excluded_post_ids"
								name="rpba_settings[rpba_excluded_post_ids]"
								value="<?php echo esc_attr( $opts['rpba_excluded_post_ids'] ); ?>" placeholder="123, 456" />
							<p class="rpba-desc"><?php esc_html_e( 'Comma-separated post IDs that must never appear in any related posts section. Per-post exclusions are available in the post editor.', 'archatok-related-posts' ); ?></p>
						</div>

						<div class="rpba-field">
							<label for="rpba_excluded_terms"><?php esc_html_e( 'Excluded Term IDs', 'archatok-related-posts' ); ?></label>
							<input type="text" class="widefat" id="rpba_excluded_terms"
								name="rpba_settings[rpba_excluded_terms]"
								value="<?php echo esc_attr( $opts['rpba_excluded_terms'] ); ?>" placeholder="12, 34" />
							<p class="rpba-desc"><?php esc_html_e( 'Comma-separated term IDs; posts carrying any of these terms (category, tag or matched custom taxonomy) are excluded.', 'archatok-related-posts' ); ?></p>
						</div>
					</div>

					<!-- ===== ADVANCED ===== -->
					<div class="rpba-settings-card">
						<h2 class="rpba-card-title">
							<span class="dashicons dashicons-performance"></span>
							<?php esc_html_e( 'Advanced', 'archatok-related-posts' ); ?>
						</h2>

						<?php
						self::toggle( $opts, 'rpba_load_more', __( 'Enable "Load More" Button', 'archatok-related-posts' ), __( 'Add an AJAX-powered button to load additional related posts (deterministic, no duplicates).', 'archatok-related-posts' ) );
						self::toggle( $opts, 'rpba_cache_enabled', __( 'Enable Query Cache', 'archatok-related-posts' ), __( 'Cache related-post IDs and invalidate them automatically on content changes.', 'archatok-related-posts' ) );
						self::number( $opts, 'rpba_cache_hours', __( 'Cache Lifetime (hours)', 'archatok-related-posts' ), 1, 168 );
						?>
					</div>

				</div><!-- .rpba-settings-grid -->

				<div class="rpba-submit-row">
					<?php submit_button( esc_html__( 'Save Settings', 'archatok-related-posts' ), 'primary rpba-save-btn', 'submit', false ); ?>
				</div>
			</form>

			<form method="post" action="">
				<?php wp_nonce_field( 'rpba_clear_cache', 'rpba_clear_cache_nonce' ); ?>
				<div class="rpba-clear-cache-row">
					<button type="submit" name="rpba_clear_cache" value="1" class="button">
						<?php esc_html_e( 'Clear Cached Results', 'archatok-related-posts' ); ?>
					</button>
					<span class="rpba-desc" style="display:inline-block;margin:0 0 0 10px;">
						<?php esc_html_e( 'Forces fresh queries on the next page load.', 'archatok-related-posts' ); ?>
					</span>
				</div>
			</form>
		</div>
		<?php
	}
}
add_action( 'admin_menu', array( 'Rpba_Admin_Page', 'add_menu' ) );
add_action( 'admin_init', array( 'Rpba_Admin_Page', 'register_setting' ) );
add_action( 'admin_init', array( 'Rpba_Admin_Page', 'handle_clear_cache' ) );
add_action( 'admin_notices', array( 'Rpba_Admin_Page', 'cache_cleared_notice' ) );
