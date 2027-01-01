<?php
// v1.0 | 2027-01-01

/**
 * Related service schema token.
 *
 * Registers a token via the `bw_schema_resolve_variable` filter exposed by
 * brighter-core/includes/scos-schema-output.php.
 *
 * %%_scos_related_service_json%%
 *   Reads the page picked in the current post's Related Service field and
 *   returns that page's own Product or Service node, built from the same
 *   site-wide template and carrying the same @id, name, description and price
 *   the service page prints for itself. Usage, in the Success Stories template:
 *     { "@type": "CreativeWork", "about": "%%_scos_related_service_json%%" }
 *
 *   - Product node when the related page outputs the Product template,
 *     Service node when it outputs the Service template.
 *   - `aggregateRating` is left out: the site-wide rating is not a rating of
 *     this one service.
 *   - `review` holds the current post's own reviews (_scos_review_cards_json
 *     resolved for the current post), not the service page's.
 *   - Resolves to '' (property dropped) when nothing is picked, the page is
 *     gone or unpublished, or the page outputs neither template.
 *
 * Logic is public/static so WP-CLI / MCP / REST can call the same methods.
 *
 * @package    SiteEssentials
 * @subpackage Modules\SiteSchema
 */

namespace SiteEssentials\Modules\SiteSchema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Related_Service_Token {

	const TOKEN = '_scos_related_service_json';

	/**
	 * Post meta key holding the picked page (ACF relationship / post object).
	 * Existing ACF field name; change per site with `scos_schema_related_service_meta_key`.
	 */
	const META_KEY = 'bw__prj_related_service';

	/**
	 * Template properties that describe reviews, replaced by the current post's own.
	 */
	const REVIEW_KEYS = [ 'aggregateRating', 'review', 'reviews' ];

	/**
	 * Register the token resolver filter.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'bw_schema_resolve_variable', [ self::class, 'resolve_token' ], 10, 3 );
	}

	/**
	 * Resolve the related service token.
	 *
	 * @param mixed  $value   Current resolved value (pass-through for other tokens).
	 * @param string $name    Token name without %% delimiters.
	 * @param int    $post_id Current page post ID.
	 * @return mixed
	 */
	public static function resolve_token( $value, string $name, int $post_id ) {
		if ( self::TOKEN !== $name ) {
			return $value;
		}
		$node = self::get_node( $post_id );
		return empty( $node ) ? '' : $node;
	}

	/**
	 * Build the related service node for a post.
	 *
	 * @param int $post_id Post whose Related Service field is read.
	 * @return array schema.org Product or Service. Empty when there is none.
	 */
	public static function get_node( int $post_id ): array {
		$service_id = self::get_related_service_id( $post_id );
		if ( ! $service_id || $service_id === $post_id ) {
			return [];
		}

		$type = self::get_page_schema_type( $service_id );
		if ( '' === $type ) {
			return [];
		}

		$node = self::get_template_node( $type );
		if ( empty( $node ) ) {
			return [];
		}

		$node = array_diff_key( $node, array_flip( self::REVIEW_KEYS ) );
		$node = self::prune_empty( bw_schema_replace_variables( $node, $service_id ) );

		// An Offer without a price is invalid, so a page with no price has no offer.
		if ( isset( $node['offers'] ) && ! isset( $node['offers']['price'] ) ) {
			unset( $node['offers'] );
		}

		$reviews = bw_schema_resolve_variable( '_scos_review_cards_json', $post_id );
		if ( ! empty( $reviews ) && is_array( $reviews ) ) {
			$node['review'] = $reviews;
		}

		return $node;
	}

	/**
	 * First published page picked in the Related Service field.
	 *
	 * @param int $post_id
	 * @return int 0 when nothing usable is picked.
	 */
	public static function get_related_service_id( int $post_id ): int {
		if ( $post_id <= 0 ) {
			return 0;
		}
		$meta_key = (string) apply_filters( 'scos_schema_related_service_meta_key', self::META_KEY, $post_id );
		foreach ( (array) get_post_meta( $post_id, $meta_key, true ) as $id ) {
			$id = is_numeric( $id ) ? (int) $id : 0;
			if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Which site-wide template the page outputs for itself.
	 *
	 * Same rules as the Product and Service blocks in scos-schema-output.php:
	 * listed by ID, or matched by Content Architecture purpose when that is on.
	 *
	 * @param int $page_id
	 * @return string 'Product', 'Service' or ''.
	 */
	private static function get_page_schema_type( int $page_id ): string {
		foreach ( [ 'product' => 'Product', 'service' => 'Service' ] as $slug => $type ) {
			$ids = bw_schema_parse_post_id_list( get_option( "scos_site_schema_{$slug}_ids", '' ) );
			if ( in_array( $page_id, $ids, true ) ) {
				return $type;
			}
			if ( get_option( "scos_site_schema_{$slug}_purpose_auto" ) && bw_schema_ca_purpose( $page_id ) === $slug ) {
				return $type;
			}
		}
		return '';
	}

	/**
	 * The node of the given type from its site-wide template, placeholders intact.
	 *
	 * @param string $type 'Product' or 'Service'.
	 * @return array Empty when the template is missing, invalid or has no such node.
	 */
	private static function get_template_node( string $type ): array {
		$template = (string) get_option( 'scos_site_schema_' . strtolower( $type ), '' );
		if ( '' === $template ) {
			return [];
		}
		$decoded = json_decode( bw_schema_normalize_json_placeholders( $template ), true );
		if ( ! is_array( $decoded ) ) {
			return [];
		}
		$nodes = isset( $decoded[0] ) ? $decoded : [ $decoded ];
		foreach ( $nodes as $node ) {
			if ( is_array( $node ) && in_array( $type, (array) ( $node['@type'] ?? '' ), true ) ) {
				return $node;
			}
		}
		return [];
	}

	/**
	 * Remove empty strings, nulls and empty arrays at every level.
	 *
	 * The graph output only strips empty values at the top level of a block.
	 *
	 * @param array $data
	 * @return array
	 */
	private static function prune_empty( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$value        = self::prune_empty( $value );
				$data[ $key ] = $value;
			}
			if ( '' === $value || null === $value || [] === $value ) {
				unset( $data[ $key ] );
			}
		}
		return $data;
	}
}
