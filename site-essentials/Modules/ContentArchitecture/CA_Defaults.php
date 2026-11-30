<?php
/**
 * Content Architecture — CPT Default Intent & Purpose Assignment
 *
 * When a post of a mapped type is saved and its intent or purpose is empty,
 * sets the default so the post appears correctly in the CA admin columns and
 * reporting without the editor filling it in.
 *
 * Defaults (v2 taxonomy, #170):
 *   faq        → informational + answer
 *   projects   → commercial    + social-proof
 *   bw_reviews → commercial    + social-proof
 *   bw_product → transactional + product
 *   news       → informational + insight
 *
 * Sites add their own post types with the `scos_ca_defaults` filter.
 *
 * Logic: intent and purpose are checked separately, and each is written only
 * when empty, never over a value the editor has set. Runs after the Meta_Box
 * save (10) and Content_Analysis (25).
 *
 * v1.0 | 2026-05-19
 * v2.0 | 2026-11-30 — v2 values (#170); intent and purpose filled separately;
 *                      bw_product and news added; `scos_ca_defaults` filter.
 *
 * @package    SiteEssentials
 * @subpackage Modules\ContentArchitecture
 */

namespace SiteEssentials\Modules\ContentArchitecture;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CA_Defaults {

	/**
	 * Default intent + purpose per post type. Values are v2 keys from
	 * Meta_Fields::intent_options() / purpose_options().
	 *
	 * @var array<string, array{intent: string, purpose: string}>
	 */
	const DEFAULTS = [
		'faq'        => [ 'intent' => 'informational', 'purpose' => 'answer' ],
		'projects'   => [ 'intent' => 'commercial',    'purpose' => 'social-proof' ],
		'bw_reviews' => [ 'intent' => 'commercial',    'purpose' => 'social-proof' ],
		'bw_product' => [ 'intent' => 'transactional', 'purpose' => 'product' ],
		'news'       => [ 'intent' => 'informational', 'purpose' => 'insight' ],
	];

	/**
	 * Register hooks.
	 *
	 * Priority 30 — after Meta_Box::save (10) and Content_Analysis::analyze (25).
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'save_post', [ self::class, 'maybe_set_defaults' ], 30, 3 );
	}

	/**
	 * Defaults per post type, after the `scos_ca_defaults` filter.
	 *
	 * @return array<string, array{intent: string, purpose: string}>
	 */
	public static function get_defaults(): array {
		$defaults = apply_filters( 'scos_ca_defaults', self::DEFAULTS );
		return is_array( $defaults ) ? $defaults : self::DEFAULTS;
	}

	/**
	 * Default intent + purpose for one post type, or null when it has none.
	 *
	 * @param string $post_type Post type.
	 * @return array{intent: string, purpose: string}|null
	 */
	public static function for_post_type( string $post_type ): ?array {
		$defaults = self::get_defaults();
		if ( empty( $defaults[ $post_type ] ) || ! is_array( $defaults[ $post_type ] ) ) {
			return null;
		}
		return [
			'intent'  => Meta_Fields::normalise( 'intent', (string) ( $defaults[ $post_type ]['intent'] ?? '' ), $post_type ),
			'purpose' => Meta_Fields::normalise( 'purpose', (string) ( $defaults[ $post_type ]['purpose'] ?? '' ), $post_type ),
		];
	}

	/**
	 * Fill intent and purpose from the defaults when either is empty.
	 *
	 * No capability check: posts created by WP-CLI, MCP or REST imports get
	 * the defaults too. Meta_Box::save() checks capability for the UI.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @param bool     $update  True when updating an existing post.
	 * @return void
	 */
	public static function maybe_set_defaults( int $post_id, \WP_Post $post, bool $update ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}

		$defaults = self::for_post_type( $post->post_type );
		if ( null === $defaults ) {
			return;
		}

		foreach ( [ 'intent', 'purpose' ] as $field ) {
			$key = 'scos_ca_' . $field;
			if ( '' === (string) get_post_meta( $post_id, $key, true ) && '' !== $defaults[ $field ] ) {
				update_post_meta( $post_id, $key, $defaults[ $field ] );
			}
		}
	}
}
