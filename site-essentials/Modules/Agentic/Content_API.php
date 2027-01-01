<?php
/**
 * Agentic — Content REST API
 *
 * v1.8 | 2027-01-01
 *
 * v1.8 | 2027-01-01 — Password-protected posts are not part of agent content: /search, /list
 *                      and /content/{slug} leave them out.
 * v1.7 | 2026-12-17 — Topics (Content_Topics): results and /content/{slug}
 *                      carry `topics`, /search and /list take a `topic`
 *                      filter, and site-info lists the topics that have
 *                      readable items as `content_topics`.
 * v1.6 | 2026-12-10 — /content/{slug} renders a builder page's Markdown on
 *                      the first request when none is stored (Page_Markdown),
 *                      so it no longer depends on Content Architecture being
 *                      on. A failed render sets content_available: false.
 * v1.5 | 2026-12-03 — Search goes through Content_Search (#335): relevance
 *                      order instead of newest first, SEO fields searched,
 *                      noindex pages left out, plain-text titles, a snippet
 *                      per result and an optional `limit`.
 * v1.4 | 2026-11-30 — Every post type the site's own search shows (products,
 *                      projects, CPTs), not only posts and pages. Optional
 *                      `type` filter; results carry `type`.
 * v1.5 | 2026-12-27 — /content/{slug} returns the page's TLDR as `tldr` (#381).
 * v1.4 | 2026-12-27 — /list leaves noindex posts out, as /search does; /content/{slug}
 *                      still returns them (#384).
 * v1.3 | 2026-11-30 — v2 intent/purpose (#170): results carry v2 keys; filters
 *                      accept old or new keys and match either in the database.
 * v1.2 | 2026-10-25 — /content/{slug} returns the rendered Markdown that
 *                      Content Architecture stores (scos_ca_content_md) for
 *                      builder pages, instead of an empty body and a note.
 * v1.1 | 2026-10-21 — site-info describes the site's own business from the
 *                     Business Info fields (Business_Profile). The default was
 *                     a hardcoded agency description, so every site without a
 *                     stored override told agents it was that agency.
 *
 * Public, read-only content endpoints under the scos/v1 namespace. Designed
 * for consumption by WebMCP tools, AI agents, and the WP-CLI/MCP layer.
 *
 * Routes:
 *   GET /wp-json/scos/v1/search          keyword + optional purpose/intent/topic filters
 *   GET /wp-json/scos/v1/list            full list, optional purpose/intent/topic filters
 *   GET /wp-json/scos/v1/content/{slug}  full body for one item by slug
 *   GET /wp-json/scos/v1/site-info       the business, from Business Info (Business_Profile)
 *
 * All routes are unauthenticated GET — no write endpoints, no nonce required.
 *
 * Post types: whatever the site's own search shows visitors (public, not
 * excluded from search, viewable), so agents see nothing a visitor can't.
 * Filter: scos_agentic_content_post_types.
 * Filter params map to the real SCOS CA meta fields (scos_ca_purpose, scos_ca_intent).
 *
 * site-info comes from the Business Info fields (Business_Profile::get()).
 * A stored scos_webmcp_site_info option still overrides it completely, for a
 * site that needs hand-written framing:
 *   wp option update scos_webmcp_site_info '{"name":"..."}' --format=json
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

defined( 'ABSPATH' ) || exit;

class Content_API {

	const NAMESPACE = 'scos/v1';

	// ── Boot ─────────────────────────────────────────────────────────────────

	public static function init(): void {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
	}

	// ── Route registration ────────────────────────────────────────────────────

	public static function register_routes(): void {
		register_rest_route( self::NAMESPACE, '/search', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ __CLASS__, 'handle_search' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'query' => [
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'description'       => 'Keyword to search for in post title and content.',
				],
				'purpose' => [
					'required'          => false,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'description'       => 'Filter by scos_ca_purpose (e.g. service, product, social-proof, guide).',
				],
				'intent' => [
					'required'          => false,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'description'       => 'Filter by scos_ca_intent: informational, commercial, transactional or navigational.',
				],
				'type'   => self::type_arg(),
				'topic'  => self::topic_arg(),
				'limit'  => [
					'required'    => false,
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => Content_Search::MAX_LIMIT,
					'default'     => Content_Search::DEFAULT_LIMIT,
					'description' => 'Most results to return (1-50, default 20).',
				],
			],
		] );

		register_rest_route( self::NAMESPACE, '/list', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ __CLASS__, 'handle_list' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'purpose' => [
					'required'          => false,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'description'       => 'Filter by scos_ca_purpose.',
				],
				'intent' => [
					'required'          => false,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'description'       => 'Filter by scos_ca_intent.',
				],
				'type'   => self::type_arg(),
				'topic'  => self::topic_arg(),
			],
		] );

		register_rest_route( self::NAMESPACE, '/content/(?P<slug>[a-zA-Z0-9-_]+)', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ __CLASS__, 'handle_content' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'slug' => [
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_title',
					'description'       => 'Post slug.',
				],
				'type' => self::type_arg(),
			],
		] );

		register_rest_route( self::NAMESPACE, '/site-info', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ __CLASS__, 'handle_site_info' ],
			'permission_callback' => '__return_true',
		] );
	}

	// ── Handlers ──────────────────────────────────────────────────────────────

	/**
	 * Search content by keyword with optional purpose/intent filters, best match first.
	 */
	public static function handle_search( \WP_REST_Request $request ): \WP_REST_Response {
		$query = (string) $request->get_param( 'query' );

		$types = self::requested_types( $request );
		if ( $types instanceof \WP_REST_Response ) {
			return $types;
		}

		$topic = self::requested_topic( $request );
		if ( $topic instanceof \WP_REST_Response ) {
			return $topic;
		}

		$posts = Content_Search::search( $query, [
			'types'   => $types,
			'topic'   => $topic,
			'purpose' => (string) $request->get_param( 'purpose' ),
			'intent'  => (string) $request->get_param( 'intent' ),
			'limit'   => (int) $request->get_param( 'limit' ),
		] );

		return new \WP_REST_Response( array_map( static function ( \WP_Post $post ) use ( $query ) {
			return Content_Search::format( $post, $query );
		}, $posts ), 200 );
	}

	/**
	 * List all published content with optional purpose/intent filters.
	 */
	public static function handle_list( \WP_REST_Request $request ): \WP_REST_Response {
		$purpose = (string) $request->get_param( 'purpose' );
		$intent  = (string) $request->get_param( 'intent' );

		$types = self::requested_types( $request );
		if ( $types instanceof \WP_REST_Response ) {
			return $types;
		}

		$args = [
			'post_type'      => $types,
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => 100,
			'no_found_rows'  => true,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];

		$args = Content_Search::apply_meta_filters( $args, $purpose, $intent );

		$topic = self::requested_topic( $request );
		if ( $topic instanceof \WP_REST_Response ) {
			return $topic;
		}
		if ( $topic > 0 ) {
			$args['tax_query'] = Content_Topics::tax_query( $topic ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		$posts = get_posts( $args );
		update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );

		// noindex controls discovery: the list leaves those posts out, as search does.
		// /content/{slug} still returns one when asked for by slug (#384).
		$listed = [];
		foreach ( $posts as $post ) {
			if ( ! Content_Search::is_noindex( (int) $post->ID ) ) {
				$listed[] = $post;
			}
		}

		return new \WP_REST_Response( array_map( [ __CLASS__, 'format_lightweight' ], $listed ), 200 );
	}

	/**
	 * Return full content for one item by slug.
	 */
	public static function handle_content( \WP_REST_Request $request ): \WP_REST_Response {
		$slug  = (string) $request->get_param( 'slug' );
		$types = self::requested_types( $request );
		if ( $types instanceof \WP_REST_Response ) {
			return $types;
		}

		$posts = get_posts( [
			'post_type'      => $types,
			'post_status'    => 'publish',
			'has_password'   => false,
			'name'           => $slug,
			'posts_per_page' => 1,
			'no_found_rows'  => true,
		] );

		if ( empty( $posts ) ) {
			return new \WP_REST_Response( [ 'error' => 'Not found.' ], 404 );
		}

		$post    = $posts[0];
		$content = self::strip_to_readable( $post->post_content );
		$format  = 'text';

		// Builder pages keep their body out of post_content. Use the Markdown
		// rendered from the live page. When none is stored yet, Page_Markdown
		// renders it once and keeps it (one attempt per post every 10 minutes).
		if ( '' === $content ) {
			$content = \SiteEssentials\Core\Page_Markdown::get( (int) $post->ID, true );
			$format  = '' !== $content ? 'markdown' : 'text';
		}

		$response = [
			'title'          => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'slug'           => $post->post_name,
			'type'           => $post->post_type,
			'url'            => get_permalink( $post ),
			'published_date' => get_the_date( 'Y-m-d', $post ),
			'modified_date'  => get_the_modified_date( 'Y-m-d', $post ),
			'purpose'        => self::ca_value( $post, 'purpose' ),
			'intent'         => self::ca_value( $post, 'intent' ),
			'content'        => $content,
			'format'         => $format,
		];

		// The page's approved short answer. Read from the meta, so it does not depend
		// on the page template printing it (#381).
		$tldr = self::tldr( (int) $post->ID );
		if ( '' !== $tldr ) {
			$response['tldr'] = $tldr;
		}

		if ( Content_Topics::available() ) {
			$response['topics'] = Content_Topics::for_post( $post );
		}

		// The render failed: say so plainly, and point at the Markdown version of the page.
		if ( '' === $content ) {
			$response['content_available'] = false;
			$response['_note']             = 'This page has text, but it could not be read just now. Request the page URL with the Accept: text/markdown header, or add ?format=md, for its full readable text, or try again in a few minutes.';
		}

		return new \WP_REST_Response( $response, 200 );
	}

	/**
	 * Return the business profile, or the scos_webmcp_site_info override.
	 */
	public static function handle_site_info( \WP_REST_Request $request ): \WP_REST_Response {
		$stored = get_option( 'scos_webmcp_site_info', [] );

		if ( empty( $stored ) || ! is_array( $stored ) ) {
			$stored = self::get_site_info_default();
		}

		// Topics agents can filter search and list by. `topics` is the business's
		// own list (Business Info), so these go under their own key.
		$topics = Content_Topics::all();
		if ( $topics && ! isset( $stored['content_topics'] ) ) {
			$stored['content_topics'] = $topics;
		}

		return new \WP_REST_Response( $stored, 200 );
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Post types agents can read: what the site's own search shows visitors.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$types = array_diff( get_post_types( [ 'public' => true, 'exclude_from_search' => false ] ), [ 'attachment' ] );

		/**
		 * Filter: scos_agentic_content_post_types
		 *
		 * @param string[] $types Post type slugs agents can search, list and read.
		 */
		$types = (array) apply_filters( 'scos_agentic_content_post_types', array_values( $types ) );

		return array_values( array_filter( $types, static function ( $type ) {
			return is_string( $type ) && is_post_type_viewable( $type );
		} ) );
	}

	/**
	 * Post types with their plural labels, e.g. [ 'product' => 'Products' ].
	 *
	 * @return array<string,string>
	 */
	public static function post_type_labels(): array {
		$labels = [];
		foreach ( self::post_types() as $type ) {
			$object          = get_post_type_object( $type );
			$labels[ $type ] = $object ? wp_specialchars_decode( (string) $object->labels->name, ENT_QUOTES ) : $type;
		}
		return $labels;
	}

	/** REST arg for the optional `type` filter. */
	private static function type_arg(): array {
		return [
			'required'          => false,
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_key',
			'description'       => 'Optional post type, e.g. page, post, product.',
		];
	}

	/**
	 * The request's `type`, as a list of post types to query; every readable
	 * type when absent. A 400 response for a type agents can't read.
	 *
	 * @return string[]|\WP_REST_Response
	 */
	private static function requested_types( \WP_REST_Request $request ) {
		$all  = self::post_types();
		$type = sanitize_key( (string) $request->get_param( 'type' ) );
		if ( '' === $type ) {
			return $all;
		}
		if ( in_array( $type, $all, true ) ) {
			return [ $type ];
		}
		return new \WP_REST_Response( [
			'error' => sprintf( 'Unknown type "%s". Use one of: %s.', $type, implode( ', ', $all ) ),
			'types' => $all,
		], 400 );
	}

	/** REST arg for the optional `topic` filter. */
	private static function topic_arg(): array {
		return [
			'required'          => false,
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'description'       => 'Optional topic slug (or name). Topics are listed as content_topics in /site-info.',
		];
	}

	/**
	 * The request's `topic` as a term ID; 0 when absent. A 400 response, with
	 * the topics that can be used, for one the site doesn't have.
	 *
	 * @return int|\WP_REST_Response
	 */
	private static function requested_topic( \WP_REST_Request $request ) {
		$value = trim( (string) $request->get_param( 'topic' ) );
		if ( '' === $value ) {
			return 0;
		}

		$term = Content_Topics::resolve( $value );
		if ( $term ) {
			return (int) $term->term_id;
		}

		$slugs = array_column( Content_Topics::all(), 'slug' );
		return new \WP_REST_Response( [
			'error'  => $slugs
				? sprintf( 'Unknown topic "%s". Use one of: %s.', $value, implode( ', ', $slugs ) )
				: sprintf( 'Unknown topic "%s". This site has no topics to filter by.', $value ),
			'topics' => $slugs,
		], 400 );
	}

	/**
	 * Lightweight post shape for search/list endpoints.
	 *
	 * @param  \WP_Post $post
	 * @return array
	 */
	private static function format_lightweight( \WP_Post $post ): array {
		$item = Content_Search::format( $post );
		unset( $item['snippet'] );
		return $item;
	}

	/**
	 * A post's intent or purpose as a v2 key (#170). Empty when unset.
	 *
	 * @param \WP_Post $post  Post.
	 * @param string   $field 'intent' or 'purpose'.
	 * @return string
	 */
	private static function ca_value( \WP_Post $post, string $field ): string {
		return Content_Search::ca_value( $post, $field );
	}

	/**
	 * A post's TLDR (scos_seo_tldr) as one line of plain text, or '' when it has none.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function tldr( int $post_id ): string {
		$raw = (string) get_post_meta( $post_id, 'scos_seo_tldr', true );
		if ( '' === trim( $raw ) ) {
			return '';
		}
		// Block tags become spaces first, so list items and paragraphs don't run together.
		$text = wp_strip_all_tags( (string) preg_replace( '#<(/?(p|li|ul|ol|div|h[1-6])\b[^>]*|br\s*/?)>#i', ' ', $raw ) );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Strip shortcodes and HTML from post content for clean agent consumption.
	 *
	 * Builder pages (Breakdance) come back empty here. handle_content() then
	 * uses the page's rendered Markdown (Page_Markdown) instead.
	 *
	 * @param  string $content Raw post_content.
	 * @return string
	 */
	private static function strip_to_readable( string $content ): string {
		$content = do_shortcode( $content );
		$content = wp_strip_all_tags( $content );
		$content = html_entity_decode( $content, ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\n{3,}/', "\n\n", $content ) );
	}

	/**
	 * Site-info used when no scos_webmcp_site_info override is stored.
	 *
	 * @return array
	 */
	public static function get_site_info_default(): array {
		return \SiteEssentials\Modules\BusinessInfo\Business_Profile::get();
	}
}
