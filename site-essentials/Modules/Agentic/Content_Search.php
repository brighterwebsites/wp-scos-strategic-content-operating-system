<?php
/**
 * Agentic — Content Search
 *
 * v1.0 | 2026-12-03
 * v1.1 | 2026-12-10 — Body text is read through Page_Markdown.
 * v1.2 | 2026-12-17 — Results carry their topics; optional `topic` filter (Content_Topics).
 * v1.3 | 2026-12-27 — is_noindex() is public and follows the post type's default robots too (#384).
 * v1.4 | 2027-01-01 — Password-protected posts are left out.
 *
 * The one site search agents use. Called by GET /wp-json/scos/v1/search
 * (and so the MCP and WebMCP search_content tool, which call that route)
 * and by GET /.well-known/search (Search_For_Agents).
 *
 * WHY NOT PLAIN get_posts( [ 's' => ... ] )
 * ------------------------------------------
 * get_posts() defaults to orderby=date, so its results came back newest first:
 * a search for "web design" led with whatever article was published last and
 * left the Web Design service page out of the top eight. WordPress's own
 * relevance order is better, but it only reads the title, excerpt and
 * post_content, and never the SEO fields where a page says what it is for.
 *
 * So candidates come from two places:
 *   1. WordPress's search (every word in the title, excerpt or content).
 *   2. The SEO fields (scos_seo_title, scos_seo_target_query,
 *      scos_seo_description) containing the phrase or any one of its words.
 * Each candidate is then scored: the whole phrase or a word in the title or
 * target query counts most, the SEO description less, a body-only match least.
 *
 * Pages marked noindex (scos_seo_robots) are left out: the owner has said they
 * are not for finding. Post types are Content_API::post_types(), what the
 * site's own search shows visitors.
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

use SiteEssentials\Modules\SeoMeta\Url_Seo_State;

defined( 'ABSPATH' ) || exit;

class Content_Search {

	const DEFAULT_LIMIT = 20;
	const MAX_LIMIT     = 50;

	/** Longest query handled, in characters. */
	const MAX_QUERY = 100;

	/** Candidates read from each source before scoring. */
	const POOL = 60;

	/** SEO fields searched, with the weight of a phrase match and a word match. */
	const META_WEIGHTS = [
		'scos_seo_title'        => [ 8, 2 ],
		'scos_seo_target_query' => [ 10, 3 ],
		'scos_seo_description'  => [ 4, 1 ],
	];

	/** Words too common to count on their own. */
	const STOPWORDS = [
		'a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'can', 'do', 'does', 'for', 'from', 'how',
		'i', 'in', 'is', 'it', 'me', 'my', 'of', 'on', 'or', 'our', 'the', 'to', 'we', 'what',
		'who', 'why', 'with', 'you', 'your',
	];

	/**
	 * Published content matching $query, best match first.
	 *
	 * @param string $query Search text.
	 * @param array  $args {
	 *     @type string[] $types   Post types (default: Content_API::post_types()).
	 *     @type string   $purpose scos_ca_purpose filter (old or v2 key).
	 *     @type string   $intent  scos_ca_intent filter (old or v2 key).
	 *     @type int      $topic   scos_topic term ID to limit to (0 = any).
	 *     @type int      $limit   Results to return (1–50, default 20).
	 * }
	 * @return \WP_Post[]
	 */
	public static function search( string $query, array $args = [] ): array {
		return array_column( self::search_scored( $query, $args ), 'post' );
	}

	/**
	 * As search(), with each post's score (higher is better; only meaningful
	 * relative to the other results of the same search).
	 *
	 * @param string $query Search text.
	 * @param array  $args  See search().
	 * @return array<int,array{post:\WP_Post,score:float}>
	 */
	public static function search_scored( string $query, array $args = [] ): array {
		$query = self::clean_query( $query );
		if ( '' === $query ) {
			return [];
		}

		$types = ! empty( $args['types'] ) ? (array) $args['types'] : Content_API::post_types();
		$limit = max( 1, min( self::MAX_LIMIT, (int) ( $args['limit'] ?? self::DEFAULT_LIMIT ) ) );
		$terms = self::terms( $query );

		$base = self::apply_meta_filters(
			[
				'post_type'           => $types,
				'post_status'         => 'publish',
				'has_password'        => false,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			],
			(string) ( $args['purpose'] ?? '' ),
			(string) ( $args['intent'] ?? '' )
		);

		$topic = (int) ( $args['topic'] ?? 0 );
		if ( $topic > 0 && Content_Topics::available() ) {
			$base['tax_query'] = Content_Topics::tax_query( $topic ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		// 1. WordPress's own search, in its relevance order.
		$wp_ids = get_posts( $base + [
			's'              => $query,
			'orderby'        => 'relevance',
			'posts_per_page' => self::POOL,
			'fields'         => 'ids',
		] );
		$wp_rank = array_flip( array_map( 'intval', $wp_ids ) );

		// 2. SEO fields, then the same type, status and purpose/intent filters.
		$meta_ids = self::meta_matches( $query, $terms );
		if ( $meta_ids ) {
			$meta_ids = get_posts( $base + [
				'post__in'       => $meta_ids,
				'posts_per_page' => self::POOL,
				'fields'         => 'ids',
				'orderby'        => 'post__in',
			] );
		}

		$ids = array_values( array_unique( array_merge( array_map( 'intval', $wp_ids ), array_map( 'intval', $meta_ids ) ) ) );
		if ( ! $ids ) {
			return [];
		}

		$posts = get_posts( [
			'post_type'           => $types,
			'post_status'         => 'publish',
			'has_password'        => false,
			'post__in'            => $ids,
			'posts_per_page'      => count( $ids ),
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'orderby'             => 'post__in',
		] );
		update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );

		$scored = [];
		foreach ( $posts as $post ) {
			if ( self::is_noindex( $post->ID ) ) {
				continue;
			}
			$scored[] = [
				'post'  => $post,
				'score' => self::score( $post, $query, $terms, $wp_rank ),
				'rank'  => $wp_rank[ $post->ID ] ?? PHP_INT_MAX,
			];
		}

		usort( $scored, static function ( array $a, array $b ) {
			return [ $b['score'], $a['rank'], strtotime( $b['post']->post_date_gmt ) ]
				<=> [ $a['score'], $b['rank'], strtotime( $a['post']->post_date_gmt ) ];
		} );

		return array_map( static function ( array $row ) {
			return [ 'post' => $row['post'], 'score' => (float) $row['score'] ];
		}, array_slice( $scored, 0, $limit ) );
	}

	/**
	 * The agent-facing shape of one result. Titles are plain text (no HTML
	 * entities): consumers are agents and JSON, not a page.
	 *
	 * @param \WP_Post $post  Post.
	 * @param string   $query Search text, to pick a snippet that mentions it ('' = summary only).
	 * @return array
	 */
	public static function format( \WP_Post $post, string $query = '' ): array {
		$item = [
			'title'   => self::plain( get_the_title( $post ) ),
			'slug'    => $post->post_name,
			'type'    => $post->post_type,
			'url'     => get_permalink( $post ),
			'excerpt' => self::summary( $post ),
			'snippet' => '' !== $query ? self::snippet( $post, self::terms( self::clean_query( $query ) ) ) : '',
			'purpose' => self::ca_value( $post, 'purpose' ),
			'intent'  => self::ca_value( $post, 'intent' ),
		];

		// Only on sites that have topics (Content Architecture on).
		if ( Content_Topics::available() ) {
			$item['topics'] = Content_Topics::for_post( $post );
		}

		return $item;
	}

	/**
	 * Add scos_ca_purpose / scos_ca_intent filters to WP_Query args.
	 *
	 * Old keys from existing agent prompts are mapped to v2 (#170), and a v2 key
	 * also matches posts on sites still storing the old value.
	 *
	 * @param array  $args    WP_Query args.
	 * @param string $purpose Purpose to filter by ('' = none).
	 * @param string $intent  Intent to filter by ('' = none).
	 * @return array
	 */
	public static function apply_meta_filters( array $args, string $purpose, string $intent ): array {
		$clauses = [];
		$fields  = '\SiteEssentials\Modules\ContentArchitecture\Meta_Fields';
		$has_ca  = class_exists( $fields );

		foreach ( [ 'purpose' => $purpose, 'intent' => $intent ] as $field => $value ) {
			if ( '' === $value ) {
				continue;
			}
			$key       = $has_ca ? $fields::normalise( $field, $value ) : $value;
			$clauses[] = [
				'key'     => 'scos_ca_' . $field,
				'value'   => $has_ca && '' !== $key ? $fields::stored_values( $field, $key ) : [ $value ],
				'compare' => 'IN',
			];
		}

		if ( $clauses ) {
			$clauses['relation'] = 'AND';
			$args['meta_query']  = $clauses; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		return $args;
	}

	/**
	 * A post's intent or purpose as a v2 key (#170). Empty when unset.
	 *
	 * @param \WP_Post $post  Post.
	 * @param string   $field 'intent' or 'purpose'.
	 * @return string
	 */
	public static function ca_value( \WP_Post $post, string $field ): string {
		$raw    = (string) get_post_meta( $post->ID, 'scos_ca_' . $field, true );
		$fields = '\SiteEssentials\Modules\ContentArchitecture\Meta_Fields';
		return class_exists( $fields ) ? (string) $fields::normalise( $field, $raw, $post->post_type ) : $raw;
	}

	/**
	 * Trimmed, single-spaced search text, at most MAX_QUERY characters.
	 */
	public static function clean_query( string $query ): string {
		$query = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $query ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $query, 0, self::MAX_QUERY ) : substr( $query, 0, self::MAX_QUERY );
	}

	// ── Matching ─────────────────────────────────────────────────────────────

	/**
	 * Lower-case words of the query worth matching on their own (max 6).
	 *
	 * @return string[]
	 */
	private static function terms( string $query ): array {
		$words = preg_split( '/[^\p{L}\p{N}]+/u', self::lower( $query ), -1, PREG_SPLIT_NO_EMPTY );
		$words = array_filter( (array) $words, static function ( $w ) {
			return ( function_exists( 'mb_strlen' ) ? mb_strlen( $w ) : strlen( $w ) ) > 1 && ! in_array( $w, self::STOPWORDS, true );
		} );
		return array_slice( array_values( array_unique( $words ) ), 0, 6 );
	}

	/**
	 * Post IDs whose SEO title, target query or description contains the phrase
	 * or one of its words. One indexed pass over postmeta.
	 *
	 * @param string   $query Search text.
	 * @param string[] $terms Its words.
	 * @return int[]
	 */
	private static function meta_matches( string $query, array $terms ): array {
		global $wpdb;

		$likes = [];
		foreach ( array_unique( array_merge( [ self::lower( $query ) ], $terms ) ) as $needle ) {
			$likes[] = '%' . $wpdb->esc_like( $needle ) . '%';
		}

		$keys = array_keys( self::META_WEIGHTS );
		$sql  = "SELECT DISTINCT post_id FROM {$wpdb->postmeta}
			WHERE meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')
			AND (' . implode( ' OR ', array_fill( 0, count( $likes ), 'meta_value LIKE %s' ) ) . ')
			LIMIT ' . (int) ( self::POOL * 2 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, array_merge( $keys, $likes ) ) );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * How well a post matches. Phrase beats words; title and target query beat
	 * description; a match WordPress found only in the body scores lowest.
	 *
	 * @param \WP_Post         $post    Post.
	 * @param string           $query   Search text.
	 * @param string[]         $terms   Its words.
	 * @param array<int,int>   $wp_rank WordPress relevance position by post ID.
	 * @return float
	 */
	private static function score( \WP_Post $post, string $query, array $terms, array $wp_rank ): float {
		$phrase = self::lower( $query );
		$fields = [ 'title' => [ self::lower( self::plain( get_the_title( $post ) ) ), 12, 4 ] ];
		foreach ( self::META_WEIGHTS as $key => $weights ) {
			$fields[ $key ] = [ self::lower( (string) get_post_meta( $post->ID, $key, true ) ), $weights[0], $weights[1] ];
		}

		$score = 0.0;
		$found = [];
		foreach ( $fields as $field ) {
			list( $text, $phrase_weight, $term_weight ) = $field;
			if ( '' === $text ) {
				continue;
			}
			if ( false !== strpos( $text, $phrase ) ) {
				$score += $phrase_weight;
			}
			foreach ( $terms as $term ) {
				if ( false !== strpos( $text, $term ) ) {
					$score       += $term_weight;
					$found[ $term ] = true;
				}
			}
		}

		// Every word turned up in the title or SEO fields.
		if ( $terms && count( $found ) === count( $terms ) ) {
			$score += 5;
		}

		// WordPress matched every word in the body: a little, more near the top.
		if ( isset( $wp_rank[ $post->ID ] ) ) {
			$score += 2 + max( 0, 3 - $wp_rank[ $post->ID ] / 10 );
		}

		return $score;
	}

	/**
	 * Whether a post is noindex, by the rule the page itself prints: its own
	 * scos_seo_robots, else its post type's default.
	 *
	 * noindex controls discovery, not access: a noindex post is left out of
	 * search, the list and topic counts, and can still be read by slug (#384).
	 * Call update_meta_cache() for a batch of posts first.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_noindex( int $post_id ): bool {
		if ( class_exists( Url_Seo_State::class ) ) {
			return Url_Seo_State::post_is_noindex( $post_id );
		}
		return in_array( 'noindex', (array) get_post_meta( $post_id, 'scos_seo_robots', true ), true );
	}

	// ── Text ─────────────────────────────────────────────────────────────────

	/**
	 * One-line summary: SEO description, else excerpt, else the start of the body.
	 */
	private static function summary( \WP_Post $post ): string {
		$text = (string) get_post_meta( $post->ID, 'scos_seo_description', true );
		if ( '' === trim( $text ) && has_excerpt( $post ) ) {
			$text = $post->post_excerpt;
		}
		if ( '' === trim( $text ) ) {
			$text = self::body( $post );
		}
		return wp_trim_words( self::plain( $text ), 30, '...' );
	}

	/**
	 * Up to ~240 characters of the body around the first query word, so the
	 * agent can see why the page matched. '' when no word is in the body.
	 *
	 * @param \WP_Post $post  Post.
	 * @param string[] $terms Query words.
	 * @return string
	 */
	private static function snippet( \WP_Post $post, array $terms ): string {
		$body = self::body( $post );
		if ( '' === $body || ! $terms ) {
			return '';
		}

		$lower = self::lower( $body );
		$at    = false;
		foreach ( $terms as $term ) {
			$pos = function_exists( 'mb_stripos' ) ? mb_stripos( $lower, $term ) : stripos( $lower, $term );
			if ( false !== $pos && ( false === $at || $pos < $at ) ) {
				$at = $pos;
			}
		}
		if ( false === $at ) {
			return '';
		}

		$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $body ) : strlen( $body );
		$start = max( 0, $at - 80 );
		$cut   = function_exists( 'mb_substr' ) ? mb_substr( $body, $start, 240 ) : substr( $body, $start, 240 );

		// Start and end on whole words.
		if ( $start > 0 ) {
			$cut = '...' . ltrim( (string) preg_replace( '/^\S*\s/u', '', $cut ) );
		}
		if ( $start + 240 < $len ) {
			$cut = rtrim( (string) preg_replace( '/\s\S*$/u', '', $cut ) ) . '...';
		}
		return $cut;
	}

	/**
	 * Readable body text: the rendered Markdown Content Architecture stores for
	 * builder pages, else post_content without shortcodes or tags.
	 */
	private static function body( \WP_Post $post ): string {
		// Stored only: a search never renders pages.
		$md = \SiteEssentials\Core\Page_Markdown::get( (int) $post->ID );
		if ( '' !== $md ) {
			// Start after the H1: what comes before it is hero images and breadcrumbs.
			if ( preg_match( '/^# .*$/m', $md, $h1, PREG_OFFSET_CAPTURE ) ) {
				$md = substr( $md, $h1[0][1] + strlen( $h1[0][0] ) );
			}
			// Drop Markdown syntax that reads as noise in a one-line snippet.
			$md = (string) preg_replace( '/!\[[^\]]*\]\([^)]*\)/', '', $md );
			$md = (string) preg_replace( '/\[([^\]]*)\]\([^)]*\)/', '$1', $md );
			$md = (string) preg_replace( '/^[#>\-\*\s|]+/m', '', $md );
			$md = str_replace( [ '**', '__', '*', '`', '|' ], '', $md );
			return self::plain( $md );
		}
		return self::plain( strip_shortcodes( $post->post_content ) );
	}

	/** Tags stripped, entities decoded (&#8217; → ’), whitespace collapsed. */
	private static function plain( string $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\xC2\xA0", ' ', $text ); // &nbsp;
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	private static function lower( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}
}
