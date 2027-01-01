<?php
/**
 * Agentic — Content Topics
 *
 * v1.0 | 2026-12-17
 * v1.1 | 2026-12-27 — Counts leave out posts that are noindex by their post type's default (#384).
 * v1.2 | 2027-01-01 — Counts leave out password-protected posts.
 *
 * The site's topics (Content Architecture's scos_topic taxonomy) as agents see
 * them: on each search, list and content result, as a `topic` filter on search
 * and list, and as a list of the topics worth filtering by.
 *
 * WHY NOT THE TERM'S OWN COUNT
 * ----------------------------
 * WordPress counts every published post attached to a term, whatever its post
 * type. Agents only read Content_API::post_types(), and pages marked noindex
 * are not for finding. A topic whose only posts are outside that set would be
 * offered and return nothing. So topics are counted against what agents can
 * read, and one with nothing readable is left out.
 *
 * A parent topic counts its child topics' posts too, because filtering by a
 * parent returns them (WordPress's include_children).
 *
 * The counts are cached for an hour and dropped when a post is saved or
 * deleted, a post's topics change, or a topic is edited or deleted.
 *
 * Content Architecture off means no taxonomy: available() is false and every
 * caller leaves topics out.
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

use SiteEssentials\Core\Cache_Helper;
use SiteEssentials\Modules\SeoMeta\Archive_Settings;

defined( 'ABSPATH' ) || exit;

class Content_Topics {

	const TAXONOMY    = 'scos_topic';
	const CACHE_GROUP = 'agentic_topics';
	const CACHE_TTL   = HOUR_IN_SECONDS;

	/** Posts read per query when counting. */
	const CHUNK = 500;

	public static function init(): void {
		add_action( 'save_post', [ __CLASS__, 'flush' ], 10, 0 );
		add_action( 'deleted_post', [ __CLASS__, 'flush' ], 10, 0 );
		add_action( 'set_object_terms', [ __CLASS__, 'on_set_object_terms' ], 10, 4 );
		add_action( 'edited_' . self::TAXONOMY, [ __CLASS__, 'flush' ], 10, 0 );
		add_action( 'delete_' . self::TAXONOMY, [ __CLASS__, 'flush' ], 10, 0 );
	}

	public static function flush(): void {
		Cache_Helper::flush( self::CACHE_GROUP );
	}

	/**
	 * A post's terms changed: only a topic change matters here.
	 *
	 * @param int    $object_id Post ID.
	 * @param array  $terms     Terms set.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 */
	public static function on_set_object_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( self::TAXONOMY === $taxonomy ) {
			self::flush();
		}
	}

	/** Whether the site has the topic taxonomy (Content Architecture on). */
	public static function available(): bool {
		return taxonomy_exists( self::TAXONOMY );
	}

	/**
	 * Topics with at least one item agents can read, most items first.
	 *
	 * @return array<int,array{slug:string,name:string,count:int,parent?:string}>
	 */
	public static function all(): array {
		if ( ! self::available() ) {
			return [];
		}

		$types = Content_API::post_types();
		if ( ! $types ) {
			return [];
		}

		return (array) Cache_Helper::remember(
			'counts_' . md5( implode( ',', $types ) ),
			static function () use ( $types ) {
				return self::build( $types );
			},
			self::CACHE_TTL,
			self::CACHE_GROUP
		);
	}

	/**
	 * A post's topics. Uses the term cache get_posts() already filled.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<int,array{slug:string,name:string}>
	 */
	public static function for_post( \WP_Post $post ): array {
		if ( ! self::available() ) {
			return [];
		}

		$terms = get_the_terms( $post, self::TAXONOMY );
		if ( ! is_array( $terms ) ) {
			return [];
		}

		return array_values( array_map( static function ( \WP_Term $term ) {
			return [ 'slug' => $term->slug, 'name' => self::plain( $term->name ) ];
		}, $terms ) );
	}

	/**
	 * The topic an agent asked for, by slug or by name.
	 *
	 * @param string $value Slug or name.
	 * @return \WP_Term|null
	 */
	public static function resolve( string $value ): ?\WP_Term {
		$value = trim( $value );
		if ( '' === $value || ! self::available() ) {
			return null;
		}

		$term = get_term_by( 'slug', sanitize_title( $value ), self::TAXONOMY );
		if ( ! $term instanceof \WP_Term ) {
			$term = get_term_by( 'name', $value, self::TAXONOMY );
		}

		return $term instanceof \WP_Term ? $term : null;
	}

	/**
	 * WP_Query tax_query limiting results to one topic (and its child topics).
	 *
	 * @param int $term_id Topic term ID.
	 * @return array
	 */
	public static function tax_query( int $term_id ): array {
		return [
			[
				'taxonomy' => self::TAXONOMY,
				'field'    => 'term_id',
				'terms'    => [ $term_id ],
			],
		];
	}

	// ── Counting ─────────────────────────────────────────────────────────────

	/**
	 * Count each topic's readable items: published, of a type agents read, not
	 * noindex. Runs on a cache miss only.
	 *
	 * @param string[] $types Post types agents read.
	 * @return array
	 */
	private static function build( array $types ): array {
		$ids = get_posts( [
			'post_type'              => $types,
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'tax_query'              => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				[ 'taxonomy' => self::TAXONOMY, 'operator' => 'EXISTS' ],
			],
			// scos_seo_robots is a list of directives: leave out any holding noindex.
			'meta_query'             => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				[ 'key' => 'scos_seo_robots', 'compare' => 'NOT EXISTS' ],
				[ 'key' => 'scos_seo_robots', 'value' => 'noindex', 'compare' => 'NOT LIKE' ],
			],
		] );

		// term ID => [ post ID => true ], so a post under a parent and its child counts once.
		$posts = [];
		// The meta query above covers a post's own robots. A post type whose default is
		// noindex needs the full rule, so those sites pay for one meta load per chunk (#384).
		$type_default_noindex = false;
		if ( class_exists( Archive_Settings::class ) ) {
			foreach ( $types as $type ) {
				if ( in_array( 'noindex', Archive_Settings::single_robots( (string) $type ), true ) ) {
					$type_default_noindex = true;
					break;
				}
			}
		}

		foreach ( array_chunk( array_map( 'intval', (array) $ids ), self::CHUNK ) as $chunk ) {
			if ( $type_default_noindex ) {
				update_meta_cache( 'post', $chunk );
				$kept = [];
				foreach ( $chunk as $id ) {
					if ( ! Content_Search::is_noindex( $id ) ) {
						$kept[] = $id;
					}
				}
				$chunk = $kept;
				if ( empty( $chunk ) ) {
					continue;
				}
			}
			$rows = wp_get_object_terms( $chunk, self::TAXONOMY, [ 'fields' => 'all_with_object_id' ] );
			if ( ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $row ) {
				$term_ids = array_merge( [ (int) $row->term_id ], get_ancestors( (int) $row->term_id, self::TAXONOMY, 'taxonomy' ) );
				foreach ( $term_ids as $term_id ) {
					$posts[ (int) $term_id ][ (int) $row->object_id ] = true;
				}
			}
		}

		$topics = [];
		foreach ( $posts as $term_id => $post_ids ) {
			$term = get_term( $term_id, self::TAXONOMY );
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$topic = [
				'slug'  => $term->slug,
				'name'  => self::plain( $term->name ),
				'count' => count( $post_ids ),
			];
			if ( $term->parent ) {
				$parent = get_term( (int) $term->parent, self::TAXONOMY );
				if ( $parent instanceof \WP_Term ) {
					$topic['parent'] = $parent->slug;
				}
			}
			$topics[] = $topic;
		}

		usort( $topics, static function ( array $a, array $b ) {
			return [ $b['count'], $a['name'] ] <=> [ $a['count'], $b['name'] ];
		} );

		return $topics;
	}

	/** Term name as plain text (&amp; → &). */
	private static function plain( string $text ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
