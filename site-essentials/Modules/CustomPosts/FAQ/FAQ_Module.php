<?php
/**
 * FAQ Module — Site Essentials
 *
 * Owns the entire FAQ submodule (CPT, meta boxes, admin columns, shortcode,
 * Gutenberg block, REST endpoint for the editor, and schema-graph injection).
 *
 * Naming:
 *   Post type:    faq
 *   Meta:         scos_faq_schema_answer, scos_faq_enable_schema
 *                 (legacy _faq_schema_answer / _faq_enable_schema dual-written for
 *                  back-compat with existing data; reads prefer scos_faq_* and
 *                  fall back to _faq_*)
 *   Options:      scos_faq_archive_enabled, scos_faq_archive_redirect,
 *                 scos_faq_topic_redirect, scos_faq_rewrite_version,
 *                 scos_faq_singles_enabled, scos_faq_single_redirect
 *   Block:        brighter/faq-selector (name retained for backward
 *                 compatibility with existing post_content references)
 *   Breakdance:    bd_brighter_elements_faq_post_type → POST_TYPE (faq)
 *   REST routes:  site-essentials/v1/faqs       (editor only — current_user_can edit_posts)
 *                 brighter-core/v1/faqs         (token-auth, owned by brighter-core API
 *                                                — still used by external GPT/MCP/Postly)
 *
 * v1.3 | 2026-05-25 — Added scos_faq_is_intent_goal checkbox, column, and auto-set logic.
 * v1.4 | 2026-06-23 — Auto-register 301 redirects to scos_redirects_301 when a published FAQ's scos_topic changes.
 * v1.5 | 2026-10-25 — Topic change drops any rule redirecting away from the FAQ's new URL. Moving an
 *                      FAQ back to an earlier topic used to leave new => old beside old => new: a loop (#222).
 * v1.6 | 2026-10-30 — Schema answer expands shortcodes before stripping them, so a value shortcode
 *                      (e.g. an ACF options-page price) reaches the FAQPage schema instead of vanishing.
 * v1.7 | 2026-10-30 — Schema answer keeps a space between paragraphs, and is no longer cut to 50 words.
 * v1.8 | 2026-12-19 — [faqs] reports the FAQs it renders, so a page that uses only the shortcode
 *                     gets FAQPage schema; schema="false" now switches it off (#368).
 * v1.8 | 2026-11-07 — FAQ single pages can be switched off (scos_faq_singles_enabled); their URLs then
 *                      301 via Single_Url_Guard to the intent-goal page, scos_faq_single_redirect, or
 *                      scos_faq_archive_redirect. /faq/ now honours the archive redirect when the archive
 *                      is off (it used to 404), and /faq/topic/ goes straight to the final URL in one hop.
 * v1.9 | 2026-11-27 — get_by_ids() leaves out FAQs with no visible answer (has_visible_answer()), so a
 *                      published stub never shows as an empty question, and page and schema list the same
 *                      FAQs (#248). Pass $answered_only = false to get them all.
 * v1.10 | 2026-12-18 — Admin menu sits directly below Reviews (#119).
 *
 * @package    SiteEssentials
 * @subpackage Modules\CustomPosts\FAQ
 * @since      1.0.0
 */

namespace SiteEssentials\Modules\CustomPosts\FAQ;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FAQ_Module {

	/** Post type slug. */
	const POST_TYPE = 'faq';

	/** Primary meta key for the concise schema answer (scos_faq_*). */
	const META_SCHEMA_ANSWER = 'scos_faq_schema_answer';

	/** Primary meta key for the per-FAQ schema toggle (scos_faq_*). */
	const META_ENABLE_SCHEMA = 'scos_faq_enable_schema';

	/**
	 * Meta key: is this FAQ being used as a Search Intent Goal on one or more pages?
	 * Value '1' = yes. Absence / '' = no.
	 * Set automatically when a page links this FAQ via scos_ca_intent_goal_faq_id,
	 * and also available as a manual checkbox on the FAQ edit screen.
	 */
	const META_IS_INTENT_GOAL = 'scos_faq_is_intent_goal';

	/** Legacy meta keys — still dual-written so any existing reader keeps working. */
	const LEGACY_META_SCHEMA_ANSWER = '_faq_schema_answer';
	const LEGACY_META_ENABLE_SCHEMA = '_faq_enable_schema';

	/** Block name — retained for backward compatibility with existing post_content. */
	const BLOCK_NAME = 'brighter/faq-selector';

	/** Option: FAQ single pages on (default) or off. Off = single URLs 301 away. */
	const OPTION_SINGLES_ENABLED = 'scos_faq_singles_enabled';

	/** Option: where FAQ single URLs go when singles are off. Empty = the archive redirect. */
	const OPTION_SINGLE_REDIRECT = 'scos_faq_single_redirect';

	/** Option: where /faq/ goes when the archive is off. Required when singles are off. */
	const OPTION_ARCHIVE_REDIRECT = 'scos_faq_archive_redirect';

	// =========================================================================
	// Bootstrap
	// =========================================================================

	/**
	 * Initialise the FAQ submodule.
	 *
	 * Called by Cpt_Module::init() only when the enable_faq option is true.
	 * Registers the CPT, permalinks, redirects, admin UI, block, REST and
	 * schema-graph injection.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init(): void {
		if ( ! defined( 'SCOS_FAQ_ACTIVE' ) ) {
			define( 'SCOS_FAQ_ACTIVE', true );
		}

		// ── Register enhanced CPT ─────────────────────────────────────────────
		// IMPORTANT: Taxonomies::associate_post_types() fires at init priority 20
		// and populates a static cache of supported post types used by the CA and
		// SEO meta boxes. We must register the faq CPT BEFORE priority 20 so it
		// is included in that cache (and therefore gets the CA + SEO meta boxes).
		add_action( 'init', [ self::class, 'register_rewrite_tag' ], 15 );
		add_action( 'init', [ self::class, 'register_cpt' ],         16 );
		add_action( 'init', [ self::class, 'add_topic_support' ],    25 ); // after associate_post_types (20)
		add_action( 'init', [ self::class, 'maybe_flush_rewrites' ], 999 );

		// ── Permalink generation ──────────────────────────────────────────────
		add_filter( 'post_type_link', [ self::class, 'faq_permalink' ], 10, 2 );

		// ── Auto 301 on topic reassignment ────────────────────────────────────
		// Runs globally (not admin-only) so block editor, REST, and WP-CLI saves
		// all trigger the redirect registration.
		add_action( 'set_object_terms', [ self::class, 'on_topic_reassigned' ], 10, 6 );

		// ── Archive / topic-folder redirects ──────────────────────────────────
		add_action( 'template_redirect', [ self::class, 'handle_redirects' ] );

		// ── Sitemap exclusion (Yoast) ─────────────────────────────────────────
		add_filter( 'wpseo_sitemap_exclude_post_type', [ self::class, 'exclude_from_yoast_sitemap' ], 10, 2 );

		// ── Shortcode ─────────────────────────────────────────────────────────
		add_shortcode( 'faqs', [ self::class, 'shortcode' ] );

		// Breakdance Brighter Elements FAQ block — post type slug for FAQ queries.
		add_filter( 'bd_brighter_elements_faq_post_type', [ self::class, 'breakdance_faq_post_type' ] );

		if ( is_admin() ) {
			add_action( 'add_meta_boxes',                 [ self::class, 'register_meta_boxes' ], 20 );
			add_action( 'save_post_faq',                  [ self::class, 'save_meta' ],          20 );
			add_filter( 'manage_faq_posts_columns',       [ self::class, 'admin_columns' ] );
			add_action( 'manage_faq_posts_custom_column', [ self::class, 'admin_column_content' ], 10, 2 );
			add_action( 'edit_form_after_title',          [ self::class, 'maybe_show_intent_goal_notice' ] );
		}

		// ── Sub-components ────────────────────────────────────────────────────
		require_once __DIR__ . '/FAQ_Block.php';
		FAQ_Block::register();

		require_once __DIR__ . '/FAQ_REST.php';
		FAQ_REST::register();

		require_once __DIR__ . '/FAQ_Schema_Graph.php';
		FAQ_Schema_Graph::register();
	}

	/**
	 * Post type slug for Breakdance Brighter Elements FAQ custom block.
	 *
	 * @since 1.1.0
	 * @return string
	 */
	public static function breakdance_faq_post_type(): string {
		return self::POST_TYPE;
	}

	// =========================================================================
	// CPT Registration
	// =========================================================================

	/**
	 * Register %scos_topic% rewrite tag so it can be used in the CPT
	 * rewrite slug and substituted with the actual topic slug.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function register_rewrite_tag(): void {
		add_rewrite_tag( '%scos_topic%', '([^/]+)', 'scos_topic=' );

		// Single-segment /faq/topic-slug/ rule → handled by template_redirect redirect
		add_rewrite_rule( '^faq/([^/]+)/?$', 'index.php?scos_faq_topic_browse=$matches[1]', 'top' );
		add_filter( 'query_vars', [ self::class, 'add_query_vars' ] );
	}

	/**
	 * Register the topic-folder query var.
	 *
	 * @param array $vars Public query vars.
	 * @return array
	 */
	public static function add_query_vars( array $vars ): array {
		$vars[] = 'scos_faq_topic_browse';
		return $vars;
	}

	/**
	 * Register the faq CPT.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function register_cpt(): void {
		$labels = [
			'name'               => __( 'FAQs',                   'site-essentials' ),
			'singular_name'      => __( 'FAQ',                    'site-essentials' ),
			'menu_name'          => __( 'FAQs',                   'site-essentials' ),
			'add_new'            => __( 'Add New FAQ',             'site-essentials' ),
			'add_new_item'       => __( 'Add New FAQ',             'site-essentials' ),
			'edit_item'          => __( 'Edit FAQ',                'site-essentials' ),
			'new_item'           => __( 'New FAQ',                 'site-essentials' ),
			'view_item'          => __( 'View FAQ',                'site-essentials' ),
			'search_items'       => __( 'Search FAQs',             'site-essentials' ),
			'not_found'          => __( 'No FAQs found',           'site-essentials' ),
			'not_found_in_trash' => __( 'No FAQs found in trash',  'site-essentials' ),
			'parent_item_colon'  => __( 'Parent FAQ:',             'site-essentials' ),
			'all_items'          => __( 'All FAQs',                'site-essentials' ),
		];

		// has_archive mirrors the scos_faq_archive_enabled option so the CPT's
		// built-in archive is only active when explicitly switched on.
		$archive_enabled = (bool) get_option( 'scos_faq_archive_enabled', false );

		register_post_type( self::POST_TYPE, [
			'labels'              => $labels,
			'public'              => true,
			'publicly_queryable'  => true,
			'show_ui'             => true,
			'show_in_menu'        => true, // Top-level menu — FAQs stay as a first-class admin menu item
			'query_var'           => true,
			'rewrite'             => [
				'slug'       => 'faq/%scos_topic%',
				'with_front' => false,
			],
			'exclude_from_search' => true,
			'capability_type'     => 'post',
			'has_archive'         => $archive_enabled ? 'faq' : false,
			'hierarchical'        => true,   // Enables parent/child FAQ grouping
			'menu_position'       => 22, // Directly below Projects (20) and Reviews (21).
			'menu_icon'           => 'dashicons-editor-help',
			'show_in_rest'        => true,
			'supports'            => [ 'title', 'editor', 'revisions', 'page-attributes' ],
		] );
	}

	/**
	 * Attach scos_topic taxonomy to the faq CPT so FAQs share the
	 * site-wide topic vocabulary (and the CA meta box shows Primary Topic).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function add_topic_support(): void {
		if ( taxonomy_exists( 'scos_topic' ) ) {
			register_taxonomy_for_object_type( 'scos_topic', self::POST_TYPE );
		}
	}

	// =========================================================================
	// Permalink — /faq/{topic-slug}/{faq-slug}/
	// =========================================================================

	/**
	 * Replace %scos_topic% placeholder with the FAQ's assigned topic slug.
	 * Falls back to 'general' when no topic is assigned.
	 *
	 * @param string   $link The permalink.
	 * @param \WP_Post $post The post.
	 * @return string
	 */
	public static function faq_permalink( string $link, \WP_Post $post ): string {
		if ( self::POST_TYPE !== $post->post_type || false === strpos( $link, '%scos_topic%' ) ) {
			return $link;
		}

		$terms = get_the_terms( $post->ID, 'scos_topic' );
		$slug  = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->slug : 'general';

		return str_replace( '%scos_topic%', $slug, $link );
	}

	// =========================================================================
	// Auto 301 on topic reassignment
	// =========================================================================

	/**
	 * Register a 301 redirect when a published FAQ's scos_topic changes.
	 *
	 * Fires on set_object_terms (after WP updates term relationships).
	 * Appends or updates a rule in the scos_redirects_301 option using the
	 * same /old-path => /new-path format consumed by Redirections::handle_redirect().
	 *
	 * Guards:
	 *  - Only runs for scos_topic taxonomy changes on faq CPT.
	 *  - Skips non-published posts (draft stubs, etc. have no live URL to protect).
	 *  - Skips if there were no previous terms (FAQ never had a real topic-prefixed URL).
	 *  - Skips if the computed old and new paths are identical.
	 *
	 * @param int    $object_id  Post ID.
	 * @param array  $terms      Terms passed to wp_set_object_terms().
	 * @param int[]  $tt_ids     New term taxonomy IDs.
	 * @param string $taxonomy   Taxonomy name.
	 * @param bool   $append     Whether terms were appended rather than replaced.
	 * @param int[]  $old_tt_ids Previous term taxonomy IDs (before this change).
	 * @return void
	 */
	public static function on_topic_reassigned(
		int    $object_id,
		array  $terms,
		array  $tt_ids,
		string $taxonomy,
		bool   $append,
		array  $old_tt_ids
	): void {
		if ( 'scos_topic' !== $taxonomy ) {
			return;
		}

		// Singles off: the old URL redirects anyway (Single_Url_Guard), so no rule is needed.
		if ( ! self::singles_enabled() ) {
			return;
		}

		$post = get_post( $object_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}

		// No previous topic means the old URL was /faq/general/slug/ — likely never live.
		if ( empty( $old_tt_ids ) ) {
			return;
		}

		// Resolve old topic slug from the previous term taxonomy ID.
		global $wpdb;
		$old_term_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d",
				(int) reset( $old_tt_ids )
			)
		);

		$old_slug = 'general';
		if ( $old_term_id > 0 ) {
			$old_term = get_term( $old_term_id, 'scos_topic' );
			if ( $old_term && ! is_wp_error( $old_term ) ) {
				$old_slug = $old_term->slug;
			}
		}

		// Build old path manually: terms are already updated, so get_permalink() returns the new URL.
		$old_path = rtrim( '/faq/' . $old_slug . '/' . $post->post_name, '/' );
		$new_path = rtrim( (string) wp_make_link_relative( (string) get_permalink( $object_id ) ), '/' );

		if ( $old_path === $new_path || '' === $new_path ) {
			return;
		}

		$raw      = (string) get_option( 'scos_redirects_301', '' );
		$new_rule = $old_path . ' => ' . $new_path;

		// The new path is live again, so a rule from an earlier move must stop redirecting it.
		$raw = (string) preg_replace( '/^' . preg_quote( $new_path, '/' ) . '\/?[ \t]*=>.*\R?/m', '', $raw );
		$pattern  = '/^' . preg_quote( $old_path, '/' ) . '\s*=>.*$/m';

		if ( preg_match( $pattern, $raw ) ) {
			// An existing rule points from this old path — update its destination.
			$updated = (string) preg_replace( $pattern, $new_rule, $raw );
		} else {
			// Append as a new rule with a datestamped comment.
			$updated  = rtrim( $raw, "\n" );
			$updated .= ( '' !== $updated ? "\n" : '' );
			$updated .= '# Auto: FAQ topic change ' . current_time( 'Y-m-d' ) . "\n";
			$updated .= $new_rule . "\n";
		}

		update_option( 'scos_redirects_301', $updated, false );
	}

	// =========================================================================
	// Rewrites flush
	// =========================================================================

	/**
	 * Flush rewrite rules when our registered structure version changes.
	 * Runs at init priority 999, after everything is registered.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function maybe_flush_rewrites(): void {
		$version = '2.3'; // Bump when slug/tag structure changes
		if ( get_option( 'scos_faq_rewrite_version' ) !== $version ) {
			flush_rewrite_rules( false );
			update_option( 'scos_faq_rewrite_version', $version );
		}
	}

	// =========================================================================
	// Archive / topic-folder redirects
	// =========================================================================

	/**
	 * Handle redirects for /faq/ archive and /faq/topic-slug/ pages.
	 *
	 * Settings (stored as wp_options):
	 *   scos_faq_archive_enabled  (bool)   — allow the /faq/ archive; false = redirect/404
	 *   scos_faq_archive_redirect (string) — redirect /faq/ to this URL (empty = 404)
	 *   scos_faq_topic_redirect   (string) — redirect /faq/topic/ to this URL (empty = where /faq/ ends up)
	 *
	 * Single FAQ URLs (when singles are off) are Single_Url_Guard's job, not this method's.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function handle_redirects(): void {
		$archive_enabled  = (bool) get_option( 'scos_faq_archive_enabled', false );
		$archive_redirect = (string) get_option( self::OPTION_ARCHIVE_REDIRECT, '' );

		// /faq/ with the archive off ──────────────────────────────────────────
		// has_archive is false then, so WordPress 404s /faq/ before is_post_type_archive()
		// could ever be true. Match the path instead; a real Page at /faq/ isn't a 404
		// and is left alone.
		if ( ! $archive_enabled && is_404() && '/faq/' === self::request_path() ) {
			if ( '' !== $archive_redirect ) {
				wp_safe_redirect( esc_url_raw( $archive_redirect ), 301 );
				exit;
			}
			return; // No redirect configured: the 404 stands.
		}

		// /faq/topic-slug/ (single segment, matched by our rewrite rule) ──────
		$topic_browse = get_query_var( 'scos_faq_topic_browse', '' );
		if ( '' !== $topic_browse ) {
			$topic_redirect = (string) get_option( 'scos_faq_topic_redirect', '' );

			// One hop: go where /faq/ itself would end up, not via /faq/.
			if ( '' !== $topic_redirect ) {
				$target = $topic_redirect;
			} elseif ( $archive_enabled ) {
				$target = home_url( '/faq/' );
			} else {
				$target = $archive_redirect;
			}

			if ( '' === $target ) {
				global $wp_query;
				$wp_query->set_404();
				status_header( 404 );
				nocache_headers();
				return;
			}

			wp_safe_redirect( esc_url_raw( $target ), 301 );
			exit;
		}
	}

	/**
	 * The request path relative to home, e.g. '/faq/'.
	 *
	 * @return string
	 */
	private static function request_path(): string {
		if ( class_exists( \SiteEssentials\Modules\CustomPosts\Single_Url_Guard::class ) ) {
			return \SiteEssentials\Modules\CustomPosts\Single_Url_Guard::request_path();
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared, not output
		return '/' . ltrim( trailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) ), '/' );
	}

	// =========================================================================
	// Single pages on / off
	// =========================================================================

	/**
	 * Whether FAQ single pages are on. Default on, so existing sites don't change.
	 *
	 * @return bool
	 */
	public static function singles_enabled(): bool {
		return (bool) get_option( self::OPTION_SINGLES_ENABLED, true );
	}

	/**
	 * The admin-set destination for FAQ single URLs: the single redirect, or the
	 * archive redirect. Empty when neither is set.
	 *
	 * @return string
	 */
	public static function configured_single_redirect(): string {
		$single = trim( (string) get_option( self::OPTION_SINGLE_REDIRECT, '' ) );
		if ( '' !== $single ) {
			return $single;
		}
		return trim( (string) get_option( self::OPTION_ARCHIVE_REDIRECT, '' ) );
	}

	/**
	 * Where one FAQ's single URL goes when singles are off.
	 *
	 * 1. The published page that uses this FAQ as its intent goal (it answers the
	 *    same question, so the redirect keeps its relevance).
	 * 2. scos_faq_single_redirect.
	 * 3. scos_faq_archive_redirect.
	 * 4. Empty: Single_Url_Guard falls back to the home page, and an admin notice flags it.
	 *
	 * @param int $faq_id FAQ post ID, or 0 when the URL didn't resolve to an FAQ.
	 * @return string
	 */
	public static function single_redirect_target( int $faq_id ): string {
		if ( $faq_id > 0 ) {
			$pages = get_posts( [
				'post_type'              => 'any',
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => [
					[
						'key'   => 'scos_ca_intent_goal_faq_id',
						'value' => $faq_id,
						'type'  => 'NUMERIC',
					],
				],
			] );
			if ( ! empty( $pages ) ) {
				$url = get_permalink( (int) $pages[0] );
				if ( $url ) {
					return (string) $url;
				}
			}
		}

		return self::configured_single_redirect();
	}

	// =========================================================================
	// Sitemap exclusion (Yoast)
	// =========================================================================

	/**
	 * Exclude FAQ CPT from the Yoast XML sitemap.
	 *
	 * The CPT is also `exclude_from_search => true`, so WordPress core
	 * sitemap excludes it automatically. This filter handles Yoast.
	 * Returns the existing $excluded flag for non-faq post types so we
	 * don't accidentally exclude everything else.
	 *
	 * @since 1.0.0
	 * @param bool   $excluded  Existing exclusion flag from Yoast.
	 * @param string $post_type Post type being evaluated.
	 * @return bool
	 */
	public static function exclude_from_yoast_sitemap( $excluded, $post_type = '' ): bool {
		if ( self::POST_TYPE === (string) $post_type ) {
			return true;
		}
		return (bool) $excluded;
	}

	// =========================================================================
	// Meta Boxes
	// =========================================================================

	/**
	 * Register the FAQ Schema Answer meta box.
	 *
	 * Primary Topic is intentionally omitted — the Content Architecture meta box
	 * handles scos_topic assignment and appears automatically on this CPT.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function register_meta_boxes(): void {
		add_meta_box(
			'scos_faq_schema',
			__( 'FAQ Schema Answer', 'site-essentials' ),
			[ self::class, 'render_meta_box' ],
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Show a notice above the FAQ editor when the FAQ is used as an intent goal
	 * on one or more pages and is still incomplete.
	 *
	 * @since 1.2.0
	 * @param \WP_Post $post Current post.
	 * @return void
	 */
	public static function maybe_show_intent_goal_notice( \WP_Post $post ): void {
		if ( self::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( ! class_exists( \SiteEssentials\Modules\ContentArchitecture\Intent_Goal_Resolver::class ) ) {
			return;
		}

		$incomplete = \SiteEssentials\Modules\ContentArchitecture\Intent_Goal_Resolver::is_faq_incomplete( $post->ID );
		if ( ! $incomplete ) {
			return;
		}

		$page_ids = \SiteEssentials\Modules\ContentArchitecture\Intent_Goal_Resolver::get_pages_using_faq( $post->ID );
		if ( empty( $page_ids ) ) {
			return;
		}

		$count = count( $page_ids );
		printf(
			'<div class="notice notice-warning inline" style="margin:10px 0 0;padding:8px 12px;">' .
			'<p><strong>%s</strong> %s</p>' .
			'</div>',
			esc_html__( 'Search Intent Goal:', 'site-essentials' ),
			esc_html(
				sprintf(
					/* translators: %d = number of pages using this FAQ as intent goal */
					_n(
						'This FAQ is used as the search intent goal on %d page and still needs an answer or content.',
						'This FAQ is used as the search intent goal on %d pages and still needs an answer or content.',
						$count,
						'site-essentials'
					),
					$count
				)
			)
		);
	}

	/**
	 * Render the FAQ Schema Answer meta box.
	 *
	 * @since 1.0.0
	 * @param \WP_Post $post Current post.
	 * @return void
	 */
	public static function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'scos_faq_meta_save', 'scos_faq_nonce' );

		// Read: scos_faq_schema_answer primary, _faq_schema_answer legacy fallback
		$schema_answer = (string) get_post_meta( $post->ID, self::META_SCHEMA_ANSWER, true );
		if ( '' === $schema_answer ) {
			$schema_answer = (string) get_post_meta( $post->ID, self::LEGACY_META_SCHEMA_ANSWER, true );
		}

		// Read: is_intent_goal flag
		$is_intent_goal = '1' === (string) get_post_meta( $post->ID, self::META_IS_INTENT_GOAL, true );

		// TLDR for pre-fill (SEO module field)
		$tldr = get_post_meta( $post->ID, 'scos_seo_tldr', true );
		?>

		<p class="description" style="margin-bottom:10px;">
			<?php esc_html_e( 'Optional concise answer used in FAQPage schema markup generated by the FAQ Selector block. If left empty, the full post content is trimmed and used instead.', 'site-essentials' ); ?>
			<?php esc_html_e( 'Recommended: 100–300 characters, plain text.', 'site-essentials' ); ?>
		</p>

		<?php if ( ! empty( $tldr ) ) : ?>
			<p class="description" style="margin-bottom:6px;">
				<?php esc_html_e( 'TLDR available:', 'site-essentials' ); ?>
				<em><?php echo esc_html( wp_trim_words( $tldr, 20 ) ); ?></em>
				&nbsp;<a href="#" id="scos-faq-use-tldr" style="font-size:12px;">
					<?php esc_html_e( '↑ Use as schema answer', 'site-essentials' ); ?>
				</a>
			</p>
			<script>
			( function() {
				var btn = document.getElementById( 'scos-faq-use-tldr' );
				if ( btn ) {
					btn.addEventListener( 'click', function( e ) {
						e.preventDefault();
						var ta = document.getElementById( 'scos_faq_schema_answer' );
						ta.value = <?php echo wp_json_encode( $tldr ); ?>;
						document.getElementById( 'scos-faq-cc' ).textContent = ta.value.length;
					} );
				}
			} )();
			</script>
		<?php endif; ?>

		<textarea
			name="scos_faq_schema_answer"
			id="scos_faq_schema_answer"
			rows="3"
			style="width:100%;"
			placeholder="<?php esc_attr_e( 'Concise answer for schema (plain text, no HTML)', 'site-essentials' ); ?>"
		><?php echo esc_textarea( $schema_answer ); ?></textarea>
		<p class="description">
			<span id="scos-faq-cc"><?php echo esc_html( (string) strlen( $schema_answer ) ); ?></span>
			<?php esc_html_e( ' chars', 'site-essentials' ); ?>
		</p>
		<script>
		( function() {
			var ta = document.getElementById( 'scos_faq_schema_answer' );
			var cc = document.getElementById( 'scos-faq-cc' );
			if ( ta && cc ) {
				ta.addEventListener( 'input', function() { cc.textContent = ta.value.length; } );
			}
		} )();
		</script>

		<hr style="margin:14px 0 10px;border:none;border-top:1px solid #dcdcde;">

		<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;">
			<input
				type="checkbox"
				name="scos_faq_is_intent_goal"
				id="scos_faq_is_intent_goal"
				value="1"
				<?php checked( $is_intent_goal ); ?>
			>
			<span>
				<strong><?php esc_html_e( 'Is Search Intent Goal', 'site-essentials' ); ?></strong>
				&mdash; <code style="font-size:11px;"><?php echo esc_html( self::META_IS_INTENT_GOAL ); ?></code>
			</span>
		</label>
		<p class="description" style="margin:4px 0 0 22px;">
			<?php esc_html_e( 'Mark this FAQ as the primary search intent question for one or more pages. Set automatically when a page links this FAQ as its intent goal.', 'site-essentials' ); ?>
		</p>
		<?php
	}

	// =========================================================================
	// Save Meta
	// =========================================================================

	/**
	 * Save the FAQ Schema Answer meta. Dual-writes scos_faq_* and _faq_*
	 * for backward compatibility with any reader still on the legacy keys.
	 *
	 * @since 1.0.0
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function save_meta( int $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['scos_faq_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['scos_faq_nonce'] ) ), 'scos_faq_meta_save' )
		) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$schema_answer = isset( $_POST['scos_faq_schema_answer'] )
			? sanitize_textarea_field( wp_unslash( $_POST['scos_faq_schema_answer'] ) )
			: '';

		update_post_meta( $post_id, self::META_SCHEMA_ANSWER,        $schema_answer );
		update_post_meta( $post_id, self::LEGACY_META_SCHEMA_ANSWER, $schema_answer );

		// scos_faq_is_intent_goal — checkbox: store '1' when checked, delete when unchecked.
		if ( isset( $_POST['scos_faq_is_intent_goal'] ) && '1' === $_POST['scos_faq_is_intent_goal'] ) {
			update_post_meta( $post_id, self::META_IS_INTENT_GOAL, '1' );
		} else {
			delete_post_meta( $post_id, self::META_IS_INTENT_GOAL );
		}

		// Per-FAQ enable_schema is deprecated — no longer written. Schema is
		// controlled at the embed point (block `enableSchema`, element
		// `schema_enabled`). Existing scos_faq_enable_schema / _faq_enable_schema
		// values are intentionally left in the DB and ignored by readers.
	}

	// =========================================================================
	// Admin Columns
	// =========================================================================

	/**
	 * Replace the default columns with Primary Topic + Parent.
	 *
	 * @since 1.0.0
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public static function admin_columns( array $columns ): array {
		$new = [];
		foreach ( $columns as $key => $value ) {
			$new[ $key ] = $value;
			if ( 'title' === $key ) {
				$new['scos_faq_topic']            = __( 'Primary Topic', 'site-essentials' );
				$new['scos_faq_parent']           = __( 'Parent', 'site-essentials' );
				$new['scos_faq_is_intent_goal']   = __( 'Intent Goal?', 'site-essentials' );
				$new['scos_faq_intent_goal_used'] = __( 'Used by', 'site-essentials' );
			}
		}
		return $new;
	}

	/**
	 * Populate custom admin column content.
	 *
	 * @since 1.0.0
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public static function admin_column_content( string $column, int $post_id ): void {
		if ( 'scos_faq_topic' === $column ) {
			$terms = get_the_terms( $post_id, 'scos_topic' );
			if ( $terms && ! is_wp_error( $terms ) ) {
				echo esc_html( $terms[0]->name );
			} else {
				echo '<span style="color:#999">—</span>';
			}
			return;
		}

		if ( 'scos_faq_parent' === $column ) {
			$post = get_post( $post_id );
			if ( $post && $post->post_parent ) {
				$parent = get_post( $post->post_parent );
				if ( $parent ) {
					printf(
						'<a href="%s">%s</a>',
						esc_url( (string) get_edit_post_link( $parent->ID ) ),
						esc_html( get_the_title( $parent->ID ) )
					);
				}
			} else {
				echo '<span style="color:#999">—</span>';
			}
		}

		if ( 'scos_faq_is_intent_goal' === $column ) {
			$val = '1' === (string) get_post_meta( $post_id, self::META_IS_INTENT_GOAL, true );
			if ( $val ) {
				echo '<span style="display:inline-block;padding:1px 8px;border-radius:10px;background:#dcfce7;color:#15803d;font-size:11px;font-weight:600;">'
					. esc_html__( 'Yes', 'site-essentials' )
					. '</span>';
			} else {
				echo '<span style="color:#999">—</span>';
			}
			return;
		}

		if ( 'scos_faq_intent_goal_used' === $column ) {
			// Only attempt reverse lookup when the resolver class is available.
			if ( ! class_exists( \SiteEssentials\Modules\ContentArchitecture\Intent_Goal_Resolver::class ) ) {
				echo '<span style="color:#999">—</span>';
				return;
			}

			$page_ids = \SiteEssentials\Modules\ContentArchitecture\Intent_Goal_Resolver::get_pages_using_faq( $post_id );
			$count    = count( $page_ids );

			if ( 0 === $count ) {
				echo '<span style="color:#999">—</span>';
				return;
			}

			// Link to the posts list filtered by the meta key.
			$filter_url = add_query_arg(
				[
					'post_type'                   => 'any',
					'meta_key'                    => 'scos_ca_intent_goal_faq_id',
					'meta_value'                  => $post_id,
					'filter_action'               => 'Filter',
				],
				admin_url( 'edit.php' )
			);

			$incomplete = \SiteEssentials\Modules\ContentArchitecture\Intent_Goal_Resolver::is_faq_incomplete( $post_id );

			printf(
				'<a href="%s" title="%s">%d %s</a>',
				esc_url( $filter_url ),
				esc_attr(
					sprintf(
						/* translators: %d = number of pages */
						_n( 'Used as intent goal by %d page', 'Used as intent goal by %d pages', $count, 'site-essentials' ),
						$count
					)
				),
				absint( $count ),
				esc_html( _n( 'page', 'pages', $count, 'site-essentials' ) )
			);

			if ( $incomplete ) {
				echo ' <span style="display:inline-block;padding:1px 6px;border-radius:10px;background:#fef3c7;color:#92400e;font-size:11px;">'
					. esc_html__( 'Needs answer', 'site-essentials' )
					. '</span>';
			}
		}
	}

	// =========================================================================
	// Shortcode
	// =========================================================================

	/**
	 * [faqs ids="123,456" format="accordion" heading="h3" schema="true"]   manual selection
	 * [faqs topic="pricing" format="accordion" heading="h3" schema="true"] all FAQs tagged with that scos_topic slug
	 *
	 * `ids` wins if both are supplied. Delegates to the block render for the markup.
	 *
	 * Schema: FAQ_Schema_Graph finds block and Breakdance element FAQs by reading
	 * the post's data, which a shortcode is not part of. So the shortcode reports
	 * what it rendered through `scos_faq_ids_rendered`, the same action the
	 * Breakdance element fires, unless schema="false".
	 *
	 * @since 1.0.0
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			[
				'ids'     => '',
				'topic'   => '',
				'format'  => 'accordion',
				'heading' => 'h3',
				'schema'  => 'true',
			],
			(array) $atts,
			'faqs'
		);

		$faq_ids = array_filter( array_map( 'intval', explode( ',', (string) $atts['ids'] ) ) );

		// Fall through to topic-based query only when no explicit IDs supplied.
		if ( empty( $faq_ids ) && '' !== (string) $atts['topic'] ) {
			$faq_ids = self::get_ids_by_topic( sanitize_title( (string) $atts['topic'] ) );
		}

		$faq_ids       = array_values( $faq_ids );
		$enable_schema = 'true' === strtolower( (string) $atts['schema'] );

		if ( $enable_schema && ! empty( $faq_ids ) ) {
			// The post being rendered: inside a post loop this is the loop item, and
			// FAQ_Schema_Graph ignores FAQs that do not belong to the page itself.
			$current = get_post();

			/** This action is documented in FAQ_Schema_Graph::collect_rendered_ids(). */
			do_action(
				'scos_faq_ids_rendered',
				$faq_ids,
				$current instanceof \WP_Post
					? [ 'type' => 'post', 'object' => $current ]
					: [ 'type' => 'none', 'object' => null ]
			);
		}

		return FAQ_Block::render( [
			'selectedFaqs'  => $faq_ids,
			'displayFormat' => sanitize_key( (string) $atts['format'] ),
			'headingLevel'  => sanitize_key( (string) $atts['heading'] ),
			'enableSchema'  => $enable_schema,
		] );
	}

	// =========================================================================
	// Helpers — used by FAQ_Block, FAQ_REST, FAQ_Schema_Graph
	// =========================================================================

	/**
	 * Get the schema answer for an FAQ (stripped of HTML), or false when
	 * the FAQ post itself cannot be found.
	 *
	 * Per-FAQ enable_schema is intentionally NOT checked here — that toggle
	 * was removed from the editor UI. Schema enable/disable is now
	 * controlled at the place where the FAQ is embedded:
	 *  - Gutenberg block: `enableSchema` attribute (see FAQ_Schema_Graph::walk_blocks)
	 *  - Breakdance element: `schema_enabled` content prop (see walk_bd_tree)
	 *
	 * Legacy `_faq_enable_schema = '0'` values left over from the bw-faq.php
	 * meta box are deliberately ignored — they would otherwise permanently
	 * exclude an FAQ from schema with no UI to flip them back.
	 *
	 * @since 1.0.0
	 * @param int $faq_id FAQ post ID.
	 * @return string|false
	 */
	public static function get_schema_answer( int $faq_id ) {
		// Prefer scos_faq_schema_answer, fall back to legacy _faq_schema_answer.
		$schema_answer = (string) get_post_meta( $faq_id, self::META_SCHEMA_ANSWER, true );
		if ( '' === $schema_answer ) {
			$schema_answer = (string) get_post_meta( $faq_id, self::LEGACY_META_SCHEMA_ANSWER, true );
		}

		if ( '' !== $schema_answer ) {
			$answer = $schema_answer;
		} else {
			$post = get_post( $faq_id );
			if ( ! $post ) {
				return false;
			}
			$answer = $post->post_content;
		}

		// Expand first: a value shortcode (an ACF options-page price, say) is part of
		// the answer. strip_shortcodes() then drops only what did not expand.
		$answer = do_shortcode( $answer );
		$answer = strip_shortcodes( $answer );
		// Block ends become spaces, or stripping the tags runs paragraphs together.
		$answer = preg_replace( '#</(p|li|h[1-6]|div)>|<br\s*/?>#i', ' ', $answer );
		$answer = wp_strip_all_tags( $answer );
		// No word limit: Google wants the full answer in FAQ schema. Shorten with the Schema Answer field.
		$answer = preg_replace( '/\s+/', ' ', $answer );

		return trim( (string) $answer );
	}

	/**
	 * Whether the FAQ's body has text a visitor would read. The visible answer is the
	 * post body, so the Schema Answer field alone doesn't count (#248).
	 *
	 * Shortcode text counts as an answer (it renders), so no do_shortcode() here.
	 *
	 * @since 1.9
	 * @param \WP_Post $faq FAQ post.
	 */
	public static function has_visible_answer( \WP_Post $faq ): bool {
		return '' !== trim( html_entity_decode( wp_strip_all_tags( (string) $faq->post_content ), ENT_QUOTES, 'UTF-8' ), " \t\n\r\0\x0B\xC2\xA0" );
	}

	/**
	 * Get multiple published FAQ posts by IDs, preserving order.
	 *
	 * Every caller renders them (block, [faqs], the Breakdance element, FAQPage
	 * schema), so by default FAQs with no visible answer are left out (#248).
	 *
	 * @since 1.0.0
	 * @param int[] $faq_ids       FAQ post IDs.
	 * @param bool  $answered_only Leave out FAQs with no visible answer.
	 * @return \WP_Post[]
	 */
	public static function get_by_ids( array $faq_ids, bool $answered_only = true ): array {
		$faq_ids = array_filter( array_map( 'intval', $faq_ids ) );
		if ( empty( $faq_ids ) ) {
			return [];
		}

		$faqs = get_posts( [
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'post__in'       => $faq_ids,
			'orderby'        => 'post__in',
			'no_found_rows'  => true,
		] );

		if ( ! $answered_only ) {
			return $faqs;
		}
		return array_values( array_filter( $faqs, [ self::class, 'has_visible_answer' ] ) );
	}

	/**
	 * Get published FAQ post IDs assigned to a scos_topic term, by term slug.
	 *
	 * Ordered by menu_order (page-attributes order), then title — same order
	 * the editor sees in the FAQ admin list. Returns int[] (not WP_Post[])
	 * because both callers (shortcode + FAQ_Schema_Graph) only need IDs.
	 *
	 * @since 1.1.0
	 * @param string $topic_slug scos_topic term slug.
	 * @param int    $limit      Posts per page (-1 for all).
	 * @return int[]
	 */
	public static function get_ids_by_topic( string $topic_slug, int $limit = -1 ): array {
		if ( '' === $topic_slug || ! taxonomy_exists( 'scos_topic' ) ) {
			return [];
		}

		$ids = get_posts( [
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'fields'         => 'ids',
			'orderby'        => [ 'menu_order' => 'ASC', 'title' => 'ASC' ],
			'no_found_rows'  => true,
			'tax_query'      => [
				[
					'taxonomy' => 'scos_topic',
					'field'    => 'slug',
					'terms'    => $topic_slug,
				],
			],
		] );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Search published FAQs by keyword.
	 *
	 * @since 1.0.0
	 * @param string $keyword Search term.
	 * @param int    $limit   Posts per page (-1 for all).
	 * @return \WP_Post[]
	 */
	public static function search( string $keyword, int $limit = -1 ): array {
		return get_posts( [
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			's'              => $keyword,
			'orderby'        => 'relevance',
			'no_found_rows'  => true,
		] );
	}
}
