<?php
/**
 * General post permalink helpers (default `post` type only).
 *
 * Options live in the CPT module (`site_essentials_cpt`); UI is on
 * Site Essentials → Custom Posts (no separate module card).
 *
 * v1.1 | 2026-12-27 — First-category mode (#120): the category is chosen the way
 *                      core's %category% does it (lowest ID, `post_link_category`
 *                      filter), not by a term order that is never stored; the
 *                      editor slug field keeps its placeholder; other addresses
 *                      of a post redirect to its link; a page under a slug that
 *                      is also a category still opens; a category that cannot
 *                      carry a rule no longer gives a dead link.
 * v1.0 | 2026-11-30 — Breadcrumbs: skip a prefix/category crumb whose URL is
 *                      already in the trail (custom_prefix "blog" + a posts page
 *                      at /blog/ gave Home › Blog › Blog › Post).
 *
 * @package SiteEssentials
 */

namespace SiteEssentials\Modules\CustomPosts;

use SiteEssentials\Core\Settings_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class General_Post_Permalink_Settings {

	/** Option: hash of category slugs used to know when to flush rewrites. */
	private const OPTION_CAT_PREFIX_HASH = 'scos_cat_prefix_slug_hash';

	/** @var string Sanitized custom segment when mode is custom_prefix. */
	private static $custom_prefix = '';

	/** @var string post_link_mode value from last bootstrap. */
	private static $post_link_mode = 'default';

	/**
	 * Guards against re-entrancy if post_link runs during permalink/sample generation.
	 *
	 * @var int
	 */
	private static $post_link_depth = 0;

	/** Part of the stored hash: bump when the rule pattern changes, so sites flush once. */
	private const RULE_VERSION = '2';

	/** Second path segments that belong to the category archive, not to a post. */
	private const ARCHIVE_SEGMENTS = 'feed|rdf|rss|rss2|atom|embed';

	/** @var array<string,bool>|null Category slugs that have a rewrite rule (filled after init). */
	private static $routable_slugs = null;

	/**
	 * @param array $opts Parsed `cpt` module settings.
	 */
	public static function bootstrap( array $opts ): void {
		self::$custom_prefix = '';
		self::$post_link_mode = isset( $opts['post_link_mode'] ) ? sanitize_key( (string) $opts['post_link_mode'] ) : 'default';

		if ( ! empty( $opts['general_post_slug_prefix'] ) && 'custom_prefix' === self::$post_link_mode ) {
			self::$custom_prefix = sanitize_title( (string) $opts['general_post_slug_prefix'] );
		}

		if ( ! empty( $opts['general_remove_category_base'] ) ) {
			add_filter( 'category_rewrite_rules', [ self::class, 'strip_category_from_rewrite_rules' ] );
			add_filter( 'category_link', [ self::class, 'strip_category_from_category_link' ], 10, 2 );
		}

		if ( 'category_prefix' === self::$post_link_mode ) {
			add_filter( 'post_link', [ self::class, 'post_link_first_category_prefix' ], 20, 3 );
			add_action( 'init', [ self::class, 'register_category_prefix_rewrite_rules' ], 11 );
			add_action( 'init', [ self::class, 'maybe_sync_category_prefix_flush' ], 20 );
			add_filter( 'request', [ self::class, 'prefer_page_over_missing_post' ] );
			add_action( 'template_redirect', [ self::class, 'redirect_to_post_link' ] );
			add_action( 'created_term', [ self::class, 'on_category_term_saved' ], 10, 3 );
			add_action( 'edited_term', [ self::class, 'on_category_term_saved' ], 10, 3 );
			add_action( 'delete_term', [ self::class, 'on_category_term_deleted' ], 10, 4 );
		} elseif ( self::$custom_prefix !== '' ) {
			add_action( 'init', [ self::class, 'register_custom_prefix_rewrite_rule' ], 11 );
			add_filter( 'post_link', [ self::class, 'post_link_custom_prefix' ], 20, 3 );
		}

		add_filter( 'bw_breadcrumb_items', [ self::class, 'filter_breadcrumb_items' ], 10, 1 );
	}

	/**
	 * @param array<string,string> $rules Raw rewrite rule map.
	 * @return array<string,string>
	 */
	public static function strip_category_from_rewrite_rules( $rules ) {
		if ( ! is_array( $rules ) ) {
			return $rules;
		}

		// Build explicit per-category archive rules (no broad catch-all).
		// The previous naive str_replace('category/', ...) could generate:
		//   (.+?)/?$ => index.php?category_name=$matches[1]
		// which hijacks CPT archives/pages and causes widespread 404s.
		$new_rules = [];
		$slugs     = self::get_all_category_slugs();

		foreach ( $slugs as $slug ) {
			if ( $slug === '' || self::is_reserved_url_segment( $slug ) || self::is_protected_root_segment( $slug ) ) {
				continue;
			}

			$quoted = preg_quote( $slug, '/' );
			$new_rules[ $quoted . '/?$' ]                           = 'index.php?category_name=' . $slug;
			$new_rules[ $quoted . '/page/?([0-9]{1,})/?$' ]         = 'index.php?category_name=' . $slug . '&paged=$matches[1]';
			$new_rules[ $quoted . '/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$' ] = 'index.php?category_name=' . $slug . '&feed=$matches[1]';
		}

		return $new_rules;
	}

	/**
	 * @param string $termlink Category archive link.
	 * @param int    $term_id  Term ID.
	 * @return string
	 */
	public static function strip_category_from_category_link( $termlink, $term_id ) {
		unset( $term_id );
		if ( ! is_string( $termlink ) || $termlink === '' ) {
			return $termlink;
		}
		$base = get_option( 'category_base' );
		$slug = ( $base !== '' && $base !== false ) ? trim( (string) $base, '/' ) : 'category';
		$needle = '/' . $slug . '/';
		$pos    = strpos( $termlink, $needle );
		if ( $pos !== false ) {
			return substr_replace( $termlink, '/', $pos, strlen( $needle ) );
		}
		return $termlink;
	}

	public static function register_custom_prefix_rewrite_rule(): void {
		if ( self::$custom_prefix === '' ) {
			return;
		}
		add_rewrite_rule(
			'^' . preg_quote( self::$custom_prefix, '/' ) . '/([^/]+)/?$',
			'index.php?name=$matches[1]',
			'top'
		);
	}

	/**
	 * Register one rewrite rule per category slug so /{cat-slug}/{post-name}/ resolves.
	 * Without this, post_link URLs 404 because core has no rule for that path.
	 *
	 * @return void
	 */
	public static function register_category_prefix_rewrite_rules(): void {
		if ( 'category_prefix' !== self::$post_link_mode ) {
			return;
		}
		foreach ( array_keys( self::routable_category_slugs() ) as $slug ) {
			// The lookahead leaves /{cat}/feed/ and /{cat}/embed/ to the category archive.
			add_rewrite_rule(
				'^' . preg_quote( $slug, '/' ) . '/(?!(?:' . self::ARCHIVE_SEGMENTS . ')/?$)([^/]+)/?$',
				'index.php?post_type=post&name=$matches[1]',
				'top'
			);
		}
	}

	/**
	 * Category slugs that get a /{slug}/{post-name}/ rule. A slug WordPress or a
	 * CPT already owns is left out, and so are its posts' links.
	 *
	 * @return array<string,bool>
	 */
	private static function routable_category_slugs(): array {
		if ( null !== self::$routable_slugs ) {
			return self::$routable_slugs;
		}
		$out = [];
		foreach ( self::get_all_category_slugs() as $slug ) {
			if ( $slug === '' || self::is_reserved_url_segment( $slug ) || self::is_protected_root_segment( $slug ) ) {
				continue;
			}
			$out[ $slug ] = true;
		}
		// CPTs and taxonomies register on init, so an earlier answer is not kept.
		if ( did_action( 'init' ) && ! doing_action( 'init' ) ) {
			self::$routable_slugs = $out;
		}
		return $out;
	}

	/**
	 * Hash of the category slugs and the rule pattern: a change to either flushes.
	 *
	 * @return string
	 */
	private static function category_rules_hash(): string {
		$slugs = self::get_all_category_slugs();
		sort( $slugs );
		return md5( self::RULE_VERSION . wp_json_encode( $slugs ) );
	}

	/**
	 * /{cat}/{name}/ where no post has that name but a page lives at that path:
	 * a category that shares its slug with a parent page must not hide the child pages.
	 *
	 * @param array<string,mixed> $vars Parsed query vars.
	 * @return array<string,mixed>
	 */
	public static function prefer_page_over_missing_post( $vars ) {
		global $wp;
		if ( ! is_array( $vars ) || empty( $vars['name'] ) || 'post' !== ( $vars['post_type'] ?? '' ) ) {
			return $vars;
		}
		if ( ! $wp instanceof \WP || 0 !== strpos( (string) $wp->matched_query, 'post_type=post&name=' ) ) {
			return $vars;
		}
		if ( get_page_by_path( (string) $vars['name'], OBJECT, 'post' ) ) {
			return $vars;
		}
		$path = trim( (string) $wp->request, '/' );
		if ( '' === $path || ! get_page_by_path( $path ) ) {
			return $vars;
		}
		unset( $vars['post_type'], $vars['name'] );
		$vars['pagename'] = $path;
		return $vars;
	}

	/**
	 * A post answers at its old address and under every category slug. Send those
	 * to the one address its links use.
	 *
	 * @return void
	 */
	public static function redirect_to_post_link(): void {
		if ( ! is_singular( 'post' ) || is_preview() || is_feed() || is_embed() || is_trackback() ) {
			return;
		}
		if ( get_query_var( 'page' ) || get_query_var( 'cpage' ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
		if ( ! in_array( $method, [ 'GET', 'HEAD' ], true ) ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			return;
		}
		$target = get_permalink( $post );
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$have   = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$want   = (string) wp_parse_url( (string) $target, PHP_URL_PATH );
		if ( '' === $have || '' === $want ) {
			return;
		}
		// Decoded and lower-cased so a differently encoded slug cannot loop.
		$key = static function ( string $path ): string {
			return strtolower( untrailingslashit( rawurldecode( $path ) ) );
		};
		if ( $key( $have ) === $key( $want ) ) {
			return;
		}
		$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		if ( '' !== $query ) {
			$target .= ( false === strpos( $target, '?' ) ? '?' : '&' ) . $query;
		}
		wp_safe_redirect( $target, 301, 'SCOS' );
		exit;
	}

	/**
	 * After rules are registered, persist them if the category slug set changed.
	 *
	 * @return void
	 */
	public static function maybe_sync_category_prefix_flush(): void {
		if ( 'category_prefix' !== self::$post_link_mode ) {
			return;
		}
		$hash   = self::category_rules_hash();
		$stored = (string) get_option( self::OPTION_CAT_PREFIX_HASH, '' );
		if ( $hash === $stored ) {
			return;
		}
		update_option( self::OPTION_CAT_PREFIX_HASH, $hash, false );
		flush_rewrite_rules( false );
	}

	/**
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return void
	 */
	public static function on_category_term_saved( $term_id, $tt_id, $taxonomy ): void {
		unset( $term_id, $tt_id );
		if ( 'category' !== $taxonomy || 'category_prefix' !== self::$post_link_mode ) {
			return;
		}
		self::rewrite_flush_after_category_slugs_changed();
	}

	/**
	 * @param int          $term_id       Term ID.
	 * @param int          $tt_id         Term taxonomy ID.
	 * @param string       $taxonomy      Taxonomy name.
	 * @param mixed        $deleted_term  Copy of deleted term (WP_Term) when available.
	 * @param array<mixed> $object_ids    Object IDs that were linked (WP 4.5+).
	 * @return void
	 */
	public static function on_category_term_deleted( $term_id, $tt_id, $taxonomy, $deleted_term = null, $object_ids = null ): void {
		unset( $term_id, $tt_id, $deleted_term, $object_ids );
		if ( 'category' !== $taxonomy || 'category_prefix' !== self::$post_link_mode ) {
			return;
		}
		self::rewrite_flush_after_category_slugs_changed();
	}

	/**
	 * Recompute slug hash and flush so new/edited/removed categories get matching rules.
	 *
	 * @return void
	 */
	private static function rewrite_flush_after_category_slugs_changed(): void {
		self::$routable_slugs = null;
		update_option( self::OPTION_CAT_PREFIX_HASH, self::category_rules_hash(), false );
		flush_rewrite_rules( false );
	}

	/**
	 * @return string[]
	 */
	private static function get_all_category_slugs(): array {
		$terms = get_terms(
			[
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'fields'     => 'slugs',
			]
		);
		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return [];
		}
		$out = [];
		foreach ( $terms as $slug ) {
			if ( ! is_string( $slug ) || $slug === '' ) {
				continue;
			}
			$out[] = sanitize_title( $slug );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Avoid stealing core paths (feed, embed, wp-json is not matched as single segment).
	 *
	 * @param string $slug Category slug.
	 * @return bool
	 */
	private static function is_reserved_url_segment( string $slug ): bool {
		$reserved = [
			'wp-admin',
			'wp-content',
			'wp-includes',
			'feed',
			'rss',
			'embed',
			'trackback',
			'page',
			'comments',
			'search',
			'author',
			'attachment',
			'post',
			'category',
			'tag',
		];
		return in_array( $slug, $reserved, true );
	}

	/**
	 * Protect root segments already used by CPT archives or custom taxonomy rewrite bases.
	 * These WP-post/category URL options must never override CPT/custom-tax URLs.
	 *
	 * @param string $slug Candidate root segment.
	 * @return bool
	 */
	private static function is_protected_root_segment( string $slug ): bool {
		$slug = sanitize_title( $slug );
		if ( $slug === '' ) {
			return false;
		}

		$protected = [];

		// CPT archive rewrite roots (excluding default "post" and "page").
		$post_types = get_post_types( [ 'public' => true ], 'objects' );
		foreach ( $post_types as $pt => $obj ) {
			if ( ! $obj instanceof \WP_Post_Type || in_array( $pt, [ 'post', 'page', 'attachment' ], true ) ) {
				continue;
			}
			if ( empty( $obj->rewrite ) || ! is_array( $obj->rewrite ) ) {
				continue;
			}
			$pt_slug = isset( $obj->rewrite['slug'] ) ? sanitize_title( (string) $obj->rewrite['slug'] ) : '';
			if ( $pt_slug !== '' ) {
				$protected[] = explode( '/', trim( $pt_slug, '/' ) )[0];
			}
		}

		// Custom taxonomy rewrite roots (excluding WP default category/tag).
		$taxes = get_taxonomies( [ 'public' => true ], 'objects' );
		foreach ( $taxes as $tax => $obj ) {
			if ( ! $obj instanceof \WP_Taxonomy || in_array( $tax, [ 'category', 'post_tag' ], true ) ) {
				continue;
			}
			$rw = $obj->rewrite;
			if ( empty( $rw ) ) {
				continue;
			}
			$tax_slug = '';
			if ( is_array( $rw ) && isset( $rw['slug'] ) ) {
				$tax_slug = sanitize_title( (string) $rw['slug'] );
			} elseif ( is_string( $rw ) ) {
				$tax_slug = sanitize_title( $rw );
			}
			if ( $tax_slug !== '' ) {
				$protected[] = explode( '/', trim( $tax_slug, '/' ) )[0];
			}
		}

		return in_array( $slug, array_unique( array_filter( $protected ) ), true );
	}

	/**
	 * @param string         $permalink Default permalink.
	 * @param \WP_Post|null  $post        Post object.
	 * @param bool           $leavename   Whether to leave the post name.
	 * @return string
	 */
	public static function post_link_custom_prefix( $permalink, $post, $leavename ) {
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || self::$custom_prefix === '' ) {
			return $permalink;
		}
		if ( 'publish' !== $post->post_status ) {
			return $permalink;
		}

		// The editor asks for the link with the slug left as a placeholder.
		return home_url( user_trailingslashit( self::$custom_prefix . '/' . ( $leavename ? '%postname%' : $post->post_name ) ) );
	}

	/**
	 * /{category}/{post-name}/. The category is the one core's %category% tag would
	 * use; a post with no usable category keeps its Settings → Permalinks link.
	 *
	 * @param string         $permalink Default permalink.
	 * @param \WP_Post|null  $post        Post object.
	 * @param bool           $leavename Whether to leave the post name.
	 * @return string
	 */
	public static function post_link_first_category_prefix( $permalink, $post, $leavename ) {
		if ( self::$post_link_depth > 2 ) {
			return $permalink;
		}
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
			return $permalink;
		}
		if ( 'publish' !== $post->post_status ) {
			return $permalink;
		}
		// Pretty permalinks required; otherwise leave core ?p= links untouched.
		if ( ! (string) get_option( 'permalink_structure' ) ) {
			return $permalink;
		}

		self::$post_link_depth++;
		try {
			$category = self::url_category( $post );
			$cat_slug = $category ? $category->slug : self::get_default_category_slug_for_urls();

			// No rule exists for this slug, so the link would be a 404.
			if ( ! isset( self::routable_category_slugs()[ sanitize_title( $cat_slug ) ] ) ) {
				return $permalink;
			}

			return home_url( user_trailingslashit( $cat_slug . '/' . ( $leavename ? '%postname%' : $post->post_name ) ) );
		} finally {
			self::$post_link_depth--;
		}
	}

	/**
	 * The category a post's URL and breadcrumb use: the assigned category with the
	 * lowest ID, as core picks for %category%. WordPress does not store the order
	 * categories were ticked in. A site or plugin with a "primary category" can
	 * choose another through core's `post_link_category` filter.
	 *
	 * @param \WP_Post $post Post.
	 * @return \WP_Term|null
	 */
	private static function url_category( \WP_Post $post ): ?\WP_Term {
		$terms = get_the_terms( $post, 'category' );
		if ( ! is_array( $terms ) || empty( $terms ) ) {
			return null;
		}
		$terms = wp_list_sort( $terms, 'term_id' );
		$first = apply_filters( 'post_link_category', $terms[0], $terms, $post );
		return $first instanceof \WP_Term ? $first : $terms[0];
	}

	/**
	 * Slug for posts with no category (matches default category term when possible).
	 *
	 * @return string
	 */
	private static function get_default_category_slug_for_urls(): string {
		$default_id = (int) get_option( 'default_category' );
		if ( $default_id > 0 ) {
			$t = get_term( $default_id, 'category' );
			if ( $t instanceof \WP_Term && ! is_wp_error( $t ) && $t->slug !== '' ) {
				return $t->slug;
			}
		}
		return 'uncategorized';
	}

	/**
	 * Insert prefix or category crumb before the current item on single posts.
	 *
	 * @param array $items Breadcrumb rows from brighter-core.
	 * @return array
	 */
	public static function filter_breadcrumb_items( $items ) {
		if ( ! is_array( $items ) || ! is_singular( 'post' ) ) {
			return $items;
		}

		$opts = self::get_cpt_opts_merged();
		$mode = isset( $opts['post_link_mode'] ) ? sanitize_key( (string) $opts['post_link_mode'] ) : 'default';
		if ( 'default' === $mode ) {
			return $items;
		}

		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return $items;
		}

		$extras = [];

		if ( 'custom_prefix' === $mode ) {
			$prefix = isset( $opts['general_post_slug_prefix'] ) ? sanitize_title( (string) $opts['general_post_slug_prefix'] ) : '';
			if ( $prefix !== '' ) {
				$extras[] = [
					'name'    => self::human_slug_label( $prefix ),
					'url'     => home_url( user_trailingslashit( $prefix ) ),
					'current' => false,
				];
			}
		} elseif ( 'category_prefix' === $mode ) {
			$post = get_post( $post_id );
			$t    = $post instanceof \WP_Post ? self::url_category( $post ) : null;
			if ( $t ) {
				$link = get_term_link( $t );
				if ( ! is_wp_error( $link ) ) {
					$extras[] = [
						'name'    => $t->name,
						'url'     => $link,
						'current' => false,
					];
				}
			}
		}

		// The core trail already holds the posts page crumb. When the prefix or
		// category points at the same URL, adding it again doubles the crumb.
		$seen   = array_map(
			static function ( $item ) {
				return untrailingslashit( (string) ( $item['url'] ?? '' ) );
			},
			$items
		);
		$extras = array_values(
			array_filter(
				$extras,
				static function ( $extra ) use ( $seen ) {
					return ! in_array( untrailingslashit( (string) $extra['url'] ), $seen, true );
				}
			)
		);

		if ( empty( $extras ) || count( $items ) < 2 ) {
			return $items;
		}

		$current = array_pop( $items );
		return array_merge( $items, $extras, [ $current ] );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function get_cpt_opts_merged(): array {
		$defaults = [
			'post_link_mode'           => 'default',
			'general_post_slug_prefix' => '',
		];
		if ( ! class_exists( Settings_Manager::class ) ) {
			return $defaults;
		}
		$raw = Settings_Manager::instance()->get_module_setting( 'cpt', null, [] );
		if ( ! is_array( $raw ) ) {
			return $defaults;
		}
		return wp_parse_args( $raw, $defaults );
	}

	private static function human_slug_label( string $slug ): string {
		$slug = str_replace( [ '-', '_' ], ' ', $slug );
		return ucwords( $slug );
	}
}
