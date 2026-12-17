=== ArchaTok Related Posts ===
Contributors: imarchatok
Tags: related posts, related content, similar posts, post recommendations, content discovery
Requires at least: 5.6
Tested up to: 7.2
Stable tag: 1.2.2
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show genuinely relevant posts after your content — scored matching, 4 layouts, Load More, shortcode, block and widget.

== Description ==

**ArchaTok Related Posts** shows your readers the posts they are most likely to read next: a scored relevance engine combines shared categories, shared tags, meaningful title keywords and recency into one ranking, then displays the results in four responsive layouts.

= Key Features =

* **Scored Relevance Engine** — Category (weight 40), Tag (35), Title keywords (15) and Recency (10) factors are weighted and normalized so the score always stays within 0–100 for any configuration, with deterministic tie-breaking. Recency is a ranking boost only. No random SQL ordering, bounded queries only.
* **Four Responsive Layouts** — Grid, List, Compact Text, and Image Overlay, with configurable desktop/mobile columns.
* **Custom Taxonomies** — Optionally score shared terms from registered public custom taxonomies.
* **Manual Control** — Editors can disable related posts per post, pin manually selected posts, or exclude specific posts, right in the post editor. Global post and term exclusions live in the settings.
* **Relevant-Only or Fallback** — When not enough relevant posts exist, optionally fall back to the most recent published posts.
* **Placement Options** — Before or after post content, `[rpba_related_posts]` shortcode, a native Gutenberg block, and a widget. Auto-placement is skipped when the shortcode or block is already in the content, and never renders inside feeds, embeds or REST responses.
* **AJAX Load More** — Deterministic pagination served from a stable result snapshot, so pages never repeat or skip within a browsing session (the list refreshes automatically if the snapshot expires); strict request validation and bounded result pools.
* **Multilingual Reading Time** — Unicode-aware word counting with correct handling of Bengali, Arabic and Hindi combining marks, and documented character-based estimation for Chinese and Japanese.
* **Display Controls** — Heading, counts, thumbnail visibility and size, excerpt, date, author, category, reading time, accent/background/text colors, card spacing, and border radius (via CSS custom properties — no inline style soup).
* **Lightweight & Private** — Vanilla JavaScript (no jQuery), deferred loading, conditional asset loading, ID-level caching with reliable invalidation, no custom database tables, no tracking, and no external requests.
* **Accessible** — Landmark role, labelled heading, `aria-controls` on Load More, polite screen-reader announcements, visible keyboard focus, reduced-motion support, RTL support.
* **Multisite-Safe** — Network activation seeds every site; network uninstall removes all plugin data from every site (networks with more than 100 sites skip the per-site loop by design — see the FAQ).

= Shortcode Usage =

Basic usage:
`[rpba_related_posts]`

With options (all optional, fall back to global settings):
`[rpba_related_posts count="3" layout="list" title="You May Also Like"]`

Layouts: `grid`, `list`, `compact`, `overlay`. Attribute overrides also apply to every "Load More" page.

= Block =

Add the "ArchaTok Related Posts" block in the block editor. Optional count, layout and heading overrides; the editor previews the exact front-end output.

= Requirements =
* WordPress 5.6+ (the declared minimum; runtime-verified on real WordPress 5.6.0 and 7.2 installs with MySQL 8.4 during the 1.2.2 release verification — see the changelog for runtime-verification status)
* PHP 7.4+

== Installation ==

1. Upload the `archatok-related-posts` folder to the `/wp-content/plugins/` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Go to **Settings → ArchaTok Related Posts** to configure the plugin.
4. That's it! Related posts will now appear automatically after your post content.

= Upgrading from 1.2.1 (manual upgrade only) =

Version 1.2.2 renames the plugin folder (`archatok-related-posts`) and the main file (`archatok-related-posts.php`) at the review team's request; the text domain and translation template are renamed accordingly. Because the release changes the plugin slug, WordPress.org does not offer an update path from 1.2.1 to 1.2.2 — installing the new plugin and deactivating the old one (the steps below) is the migration path:

1. Deactivate "Related Posts by ArchaTok" 1.2.1 on the Plugins screen. Do NOT delete it there — the old copy's uninstaller removes plugin settings.
2. Install and activate "ArchaTok Related Posts" 1.2.2. Settings, widget instances, per-post selections and exclusions carry over automatically (the stored option keys and meta keys are unchanged).
3. Remove the leftover old folder `wp-content/plugins/related-posts-by-archatok/` afterwards via FTP/SFTP or your host's file manager (not via the Plugins-screen Delete, which would run the old uninstaller).

If the renamed 1.2.2 copy is activated while the legacy 1.2.1 copy is still active (step 1 skipped), activation is refused with a clear message instead of creating a broken state: the two copies share every `rpba_*` identifier and the released 1.2.1 file cannot be patched, so the safest migration is one copy at a time. Deactivate the legacy copy, then activate 1.2.2 — all data carries over automatically.

== Frequently Asked Questions ==

= How is relevance calculated? =

Each candidate post gets a score from 0–100 built from four normalized factors: shared categories/custom-taxonomy terms (default weight 40), shared tags (35), matched meaningful title keywords (15), and recency within a configurable window (10). Posts with a score above zero are "relevant"; the weights, window and fallback are configurable in Settings → Relevance. The exact formula is documented in the plugin's development report.

= Related posts are not showing up. What should I do? =

Go to **Settings → ArchaTok Related Posts** and check:
1. "Automatic Placement" is not set to Disabled.
2. The current post type is checked under "Post Types".
3. At least one relevance weight is non-zero (or the fallback is enabled).
4. The post-level disable box in the editor sidebar is not checked.

= Can I show related posts manually instead of automatically? =

Yes! Set "Automatic Placement" to Disabled, then use the `[rpba_related_posts]` shortcode, the "ArchaTok Related Posts" block, or the widget wherever you want them to appear. Auto-placement is skipped automatically when the shortcode or block is present in a post's content, so the section is never duplicated.

= Can I pin specific posts or exclude posts? =

Yes. Each post editor has a "ArchaTok Related Posts" panel to disable the section for that post, pin manually selected posts (shown first), and exclude specific posts. Global exclusions (post IDs and term IDs) are in Settings → Exclusions.

= How does the "Load More" button avoid duplicates? =

The section is rendered from a stable result snapshot identified by an opaque token. Every "Load More" page is served strictly from that same snapshot (score, then date, then post ID ordering), so pages never repeat or skip, even if settings or other posts change during your visit. If the snapshot expires between clicks (cache lifetime reached), the endpoint signals a refresh and the list is replaced with a fresh page — still without duplicates. Malformed requests are rejected; the result pool is hard-capped. When the query cache is disabled, the token is a stateless fingerprint of the exact ordered result list (no persistent storage): pagination stays exact while the list is unchanged, and any publish, delete or update that changes the list triggers the same clean refresh — with the first page of the new list replacing the old one.

= Is the read time correct for non-Latin scripts such as Bangla, Arabic or Hindi? =

Yes. Word counting is Unicode-aware and treats combining marks (Bengali vowel signs, virama, Arabic diacritics, Devanagari matras) as part of their word. Chinese and Japanese do not use spaces between words, so reading time there uses a documented character-based estimate (about 400 characters per minute) and is always presented as an estimate.

= What happens on uninstall for very large multisite networks? =

On a network-wide uninstall, the plugin removes its settings, cache entries (values and timeout rows), widget option and post meta from every site of the network, up to 100 sites. Networks with more than 100 sites deliberately skip the per-site loop to keep a single request bounded; the leftover data is inert (the plugin is gone) and the cache entries expire with the configured cache lifetime. This automated loop does NOT claim to clean networks above 100 sites completely — super admins who want the remaining rows removed immediately can do so per site, targeting each site explicitly by URL. Use the WordPress-API-based WP-CLI commands below: they respect each site's custom table prefix automatically, and --url keeps every command isolated to that exact site. Do NOT use raw SQL for this cleanup — `wp db query` does NOT rewrite table names, so hardcoded wp_options/wp_postmeta statements would miss (or hit) the wrong tables on sites with a custom prefix.

`wp site list --field=url`

On each remaining site (use its exact URL from the list above), delete the plugin-owned options — plain WP-CLI option commands, no SQL involved:

`wp --url="https://example.com/site-a/" option delete rpba_settings`
`wp --url="https://example.com/site-a/" option delete rpba_cache_salt`
`wp --url="https://example.com/site-a/" option delete widget_rpba_related_posts_widget`

Remove the plugin-owned post meta (the exact keys `_rpba_disable`, `_rpba_manual_related` and `_rpba_excluded_posts`) through the WordPress core API, which respects any custom table prefix:

`wp --url="https://example.com/site-a/" eval 'delete_post_meta_by_key( "_rpba_disable" ); delete_post_meta_by_key( "_rpba_manual_related" ); delete_post_meta_by_key( "_rpba_excluded_posts" );'`

Remove the plugin-owned transients (query cache and admin notices) through delete_transient(), which removes each value row AND its timeout row together — the rows live under different prefixes (_transient_rpba_ and _transient_timeout_rpba_), so partial cleanup can leave orphaned timeout rows behind (inert, but lingering until the same command removes them):

`wp --url="https://example.com/site-a/" eval 'global $wpdb; foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( "_transient_rpba_" ) . "%", $wpdb->esc_like( "_transient_timeout_rpba_" ) . "%" ) ) as $name ) { delete_transient( preg_replace( "/^_transient_(timeout_)?/", "", $name ) ); }'`

Two storage-specific limitations apply. Without a persistent object cache, anything left simply expires with the configured cache lifetime. With a persistent object cache (Redis, Memcached or similar) transients never touch the database at all: delete_transient() clears them through the cache backend, the database-based verification below therefore reports int(0) by design even when cached entries still exist, and a cache flush removes any leftovers immediately.

Repeat for every intended site URL (use each site's exact URL from `wp site list` with `--url`). Verify per site through the WordPress API — the first command must print bool(false) for both options, the second must print int(0):

`wp --url="https://example.com/site-a/" eval 'var_dump( get_option( "rpba_settings" ), get_option( "rpba_cache_salt" ) );'`
`wp --url="https://example.com/site-a/" eval 'global $wpdb; var_dump( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( "_rpba_" ) . "%" ) ) );'`

Deleting only the three options above is a PARTIAL cleanup, not a complete one — post meta and transients are removed by the API-based commands shown here.

= Is this plugin related to the plugin previously named "Zyonix Related Posts"? =

Yes, and we disclose this openly: this plugin was developed from the same original codebase by the same developer, and is released under the new "ArchaTok" brand after the earlier listing was closed by the WordPress.org Plugin Directory. The code has been substantially reworked, audited and re-architected since the split (see the changelog). If you have questions about the history of the code, contact the author or plugins@wordpress.org.

== Screenshots ==

1. Grid layout with excerpt, date, and read time enabled.
2. Image Overlay layout on a dark hero image.
3. Compact Text layout in a sidebar widget.
4. The Settings page — General and Relevance sections.
5. The post editor panel with manual selection and exclusions.

== Changelog ==

= 1.2.2 =
* Compliance release for the WordPress.org Plugin Review Team feedback (no functional changes, no new features, no layout changes): the plugin is renamed "ArchaTok Related Posts" — plugin folder `archatok-related-posts`, main file `archatok-related-posts.php`, text domain `archatok-related-posts` (all gettext calls, script translations and the translation template), and the readme contributor is the owner's WordPress.org username `imarchatok`.
* Renamed: settings page title and admin menu label (now "Settings → ArchaTok Related Posts"), Gutenberg block display title, widget admin name and description, post-editor metabox title, and admin notice texts use the new plugin name. The visitor-facing section heading keeps following the existing "Related Posts" setting (a stored user preference, unchanged).
* Preserved for backward compatibility: every internal identifier — `rpba_` function and class names, option keys, `_rpba_*` post meta, cache and nonce keys, the AJAX action, the `[rpba_related_posts]` shortcode, the `archatok/related-posts` block name, the widget id base and the settings menu slug — plus every stored setting. Existing content and preferences carry over without reconfiguration.
* Added: a migration loader guard for the renamed main file. The plugin body now loads through a guarded bootstrap (includes/rpba-bootstrap.php), and activating 1.2.2 while the legacy 1.2.1 copy is still active is refused with an actionable message (both copies share every `rpba_*` identifier, and the released 1.2.1 file cannot be patched, so keeping both active would fatal the site). See Installation and Upgrade Notice.
* Audited: Guideline 11 (admin dashboard) — the plugin ships only two transient-based, one-time action-feedback notices (the settings-page cache-clear confirmation and the post-editor invalid-ID warning), both capability-checked, per-user, self-removing and dismissible; no promotional notices, rating prompts, forced redirects, persistent alerts or JavaScript-generated admin notifications. See the release evidence for the full audit.

= 1.2.1 =
* Fix: with the query cache disabled, the stateless pagination fingerprint no longer derives from the cache salt — the fingerprint is computed from pure inputs (plugin version, source post, pool-relevant settings, pagination configuration and the exact ordered result IDs), so identical result pools produce identical tokens across requests and Load More stays stable without persistent storage; the salt also stays deterministic when caching is off.
* Fix: the manual multisite cleanup FAQ now uses site-specific WordPress API commands (option deletes, delete_post_meta_by_key(), delete_transient()) instead of raw SQL with hardcoded table names, so custom table prefixes and per-site isolation are respected.
* Fix: the uninstall.php file header no longer inlines a partial WP-CLI cleanup one-liner for oversized multisite networks (the FAQ is the single authoritative reference), and the FAQ now documents the transient-cleanup limitations explicitly: orphaned timeout rows from partial cleanup, and persistent object caches where transients never touch the database.
* Updated: "Tested up to" bumped to WordPress 7.2 following the 1.2.1 verification run (render pipeline and Load More smoke-tested on a WordPress 7.2 / PHP 8.4 environment).
* Fix: the AJAX override contract is now one canonical payload (count/layout/title) shared by the shortcode, block, renderer markup, frontend script and endpoint — custom overrides persist correctly through Load More pages.
* Fix: the Image Overlay layout's primary link is now keyboard accessible with a visible focus outline (it previously carried aria-hidden/tabindex="-1", leaving no accessible link); keyboard focus moves to the newest loaded item when the Load More button disappears.
* Fix: pagination is served from a stable result snapshot (opaque pool token); if the snapshot expires between pages, the list refreshes instead of showing duplicates; deleted posts are skipped and client/server counters stay consistent.
* Fix: relevance scores are normalized to 0–100 for any weight configuration (including maximum and mixed weights); all-zero weights short-circuit without division by zero.
* Fix: manual selections follow the same eligibility rules as automatic results — global post exclusions, post-level exclusions, taxonomy exclusions, and password protection are now checked independently of visitor cookies.
* Fix: posts that match the title keywords but share no taxonomy terms are now retrieved by a bounded title-candidate lookup and merged into the scoring pool, so title-only relevance genuinely influences results.
* Fix: recency alone no longer marks a post as relevant — a topical match (category/tag/title) is required; recency acts purely as a ranking boost, and recent unrelated posts appear only through the enabled fallback.
* Fix: block editor assets — the editor preview stylesheet is registered and enqueued in the editor (including iframe-based editors) and script translations are registered with the plugin text domain.
* Fix: settings cache is blog-specific on multisite; switching between sites can no longer leak settings between blogs, and the 1.1.x settings migration is persisted once instead of re-running on every request.
* Fix: uninstall now also removes cache timeout rows; object-cache behavior and the 100-site network bound are documented instead of overstated.
* Security: the Load More endpoint is disabled server-side when the feature is off; public AJAX authorization is separated from editor previews (published, enabled post type, unlocked for every visitor — cookie-independent); oversized integers, malformed arrays, oversized payloads, unknown fields and partially invalid overrides are rejected.
* Performance: cache invalidation is narrower (enabled post types and matched taxonomies only; comment-count and post-meta saves no longer flush the whole cache) with a daily bounded prune of expired cache generations; the stylesheet is enqueued in the document head for the dominant automatic-placement case to avoid unstyled flashes (footer conditional loading remains the fallback).
* Updated: minimum WordPress version is 5.6 (Block API v2); claims about pagination, scoring and multisite cleanup corrected in the readme.

= 1.2.0 =
* New: scored relevance engine — shared categories (40), shared tags (35), meaningful title keywords (15) and recency (10) are normalized to a 0–100 ranking with deterministic ordering; optional custom-taxonomy matching; configurable weights and recency window.
* New: two additional layouts — Compact Text and Image Overlay — alongside Grid and List, with configurable desktop/mobile columns, card spacing, border radius, and accent/background/text colors via CSS custom properties.
* New: Gutenberg block ("Related Posts") with live server-rendered editor preview and optional count/layout/heading overrides.
* New: "Before post content" placement option (after/before/disabled).
* New: per-post editor panel — disable related posts, pin manual related posts, and exclude specific posts; global excluded post IDs and term IDs in settings.
* New: relevant-only filtering with configurable fallback to recent posts.
* New: multilingual reading time — combining-mark-aware counting for Bengali/Arabic/Hindi and documented character-based estimation for Chinese/Japanese.
* Improvement: frontend JavaScript rewritten in vanilla JS (no jQuery dependency), loaded with the defer strategy on WordPress 6.3+ and only on pages that render the section.
* Improvement: settings reorganized into six sections (General, Relevance, Display, Placement, Exclusions, Advanced) with a "Clear Cached Results" button; 1.1.x settings are migrated automatically.
* Improvement: display settings applied via CSS custom properties on the section container.
* Security: same hardened AJAX pipeline as 1.1.2 (nonce, strict validation, bounded pools, public-content ACL), extended to the new override values; metabox saves validate every selected ID and require the edit capability.
* Fix: rendering now prevents duplication across all placement paths (shortcode, block, widget, auto) with one shared renderer.
* Note: the 1.1.x "Order By (Latest / Most Commented / Random)" option is superseded by the scored relevance engine; existing settings are migrated (see the FAQ).

= 1.1.2 =
* Fix (important): related posts were rendered twice when the shortcode appeared in the content and auto-append was enabled; page builders could stack more copies. Auto-append now detects the shortcode before shortcode processing runs and appends at most once per post per request.
* Fix: "Load More" pagination is fully deterministic (secondary ID ordering); shortcode overrides persist across pages; malformed AJAX parameters are rejected; source-post visibility/type/status validated.
* Fix: Unicode word counting now includes combining marks — Bengali words count once, read time no longer inflated.
* Improvement: conditional asset loading, defer strategy, ID caching with salt invalidation, multisite-safe activation/uninstall, accessibility (region, aria-controls, live-region announcements, focus styles, reduced motion).
* Improvement: pagination depth capped (up to 100 related posts per article) to bound resource usage.

= 1.1.1 =
* Fix (Plugin Check): random ordering no longer seeds PHP's RNG with mt_srand(); a hash-based deterministic shuffle keeps "Load More" pages in sync without touching global RNG state.
* Fix (Plugin Check): removed load_plugin_textdomain(); translations load automatically for WordPress.org-hosted plugins since WordPress 4.6.

= 1.1.0 =
* Fix: quickly clicking "Load More" could miscount loaded posts.
* Fix: excerpts strip shortcode markup, honor the More tag, and no longer double-escape entities.
* Fix: clear "session expired" message when the security token expires (page-cached sites); settings page shows save confirmation.
* Improvement: widget follows "Show On Post Types"; auto-append skipped when the shortcode is present; assets load wherever the shortcode can appear.

= 1.0.5 =
* Renamed the plugin to "Related Posts by Archatok"; Plugin URI points to archatok.com; shortcode renamed to `[rpba_related_posts]` (was `[zyonrp_related_posts]`); CSS classes use the `rpba-` prefix.

= 1.0.4 =
* "Tested up to" declared only in readme.txt; removed the invalid Plugin URI header; multibyte-safe read time; excerpt ellipsis fixed; Random + Load More duplication first pass.

= 1.0.3 =
* Critical performance fix: no per-item the_content filter chain; meta cache re-enabled; content cache built for excerpt and read time.

= 1.0.2 =
* Performance fixes: no unrestricted WP_Query when a post has no category/tag; reduced meta/term cache queries; per-item permalink caching.

= 1.0.1 =
* Load More has_more logic fixed; AJAX validates post status and password protection; shuffle pool fetch avoids ORDER BY RAND(); post content cache avoids N+1 queries; post types validated against registered public types.

= 1.0.0 =
* Initial release: Grid/List layouts, excerpt/date/read time, AJAX Load More, shortcode, widget, order options, thumbnail sizes, open-in-new-tab, auto-append toggle.

== Upgrade Notice ==

= 1.2.2 =
Compliance rename to ArchaTok Related Posts: folder, main file and text domain archatok-related-posts; contributor imarchatok. No functional or settings change; no automatic update path exists between slugs. Deactivate 1.2.1 first, then install and activate 1.2.2; settings carry over.

= 1.2.1 =
Hardening release: stable snapshot-based pagination, accessible overlay links, normalized relevance scores, stricter AJAX authorization, and corrected claims. No settings change; safe to update.

= 1.2.0 =
Major release: scored relevance engine, four layouts, Gutenberg block, manual per-post control, multilingual reading time, and vanilla-JS performance. Existing settings are migrated automatically.

= 1.1.2 =
Duplicate-section fix, fully deterministic Load More pagination, shortcode overrides kept across pages, stricter AJAX validation, Bengali read-time fix, accessibility improvements, and lightweight caching. No settings change; safe to update.
