<?php
/**
 * Content Architecture — Post Meta Registration & Option Helpers
 *
 * All scos_ca_* post meta fields with sanitise callbacks.
 * Option arrays are defined here as single source of truth used by the
 * meta box view, admin columns, and (eventually) the REST / Airtable layers.
 *
 * Intent and purpose use the v2 taxonomy (#170): intent is one of the four
 * search intents, purpose is the page's role on the site. Old values (v1 and
 * the legacy bw_intent / bw_purpose slugs) are mapped by legacy_map(); every
 * reader passes stored values through normalise(), so a site reads correctly
 * before and after `wp scos ca migrate-taxonomy`.
 *
 * @package    SiteEssentials
 * @subpackage Modules\ContentArchitecture
 * @since      1.0.0
 *
 * v1.1 | 2026-05-22 — Added scos_ca_intent_goal_faq_id integer meta key.
 * v1.2 | 2026-06-10 — Added "review" to next_step_options(); triggers Revision Viewer.
 * v1.3 | 2026-06-30 — Added "ai-updated" to next_step_options().
 * v1.4 | 2026-10-20 — Mark scos_ca_pillar_page_id @deprecated (#171).
 * v2.0 | 2026-11-30 — Intent & purpose taxonomy v2 (#170): new option sets,
 *                      legacy_map(), normalise(), get_for_post(),
 *                      resolve_for_request(); intent and purpose whitelisted on save.
 */

namespace SiteEssentials\Modules\ContentArchitecture;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meta_Fields {

	/**
	 * When true, intent / purpose writes skip the v2 whitelist. Only the
	 * taxonomy migration's rollback sets it, to restore the old values.
	 *
	 * @var bool
	 */
	public static $raw_writes = false;

	public static function init() {
		self::register();
	}

	/**
	 * Register all scos_ca_* post meta with WordPress.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function register() {
		$string = [
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'sanitize_text_field',
			'show_in_rest'      => false,
			'auth_callback'     => function () {
				return current_user_can( 'edit_posts' );
			},
		];

		$textarea = array_merge( $string, [ 'sanitize_callback' => 'sanitize_textarea_field' ] );

		$int = [
			'type'              => 'integer',
			'single'            => true,
			'sanitize_callback' => 'absint',
			'show_in_rest'      => false,
			'auth_callback'     => function () {
				return current_user_can( 'edit_posts' );
			},
		];

		// ---- Strategy fields ----
		// @deprecated #171 — hidden from all UI; kept registered so stored values still read.
		register_post_meta( '', 'scos_ca_pillar_page_id',        $int );
		register_post_meta( '', 'scos_ca_service_pathway_id',    $int );
		register_post_meta( '', 'scos_ca_intent_goal_faq_id',    $int );
		register_post_meta( '', 'scos_ca_intent',                array_merge( $string, [ 'sanitize_callback' => [ self::class, 'sanitize_intent' ] ] ) );
		register_post_meta( '', 'scos_ca_purpose',               array_merge( $string, [ 'sanitize_callback' => [ self::class, 'sanitize_purpose' ] ] ) );
		register_post_meta( '', 'scos_ca_maturity',              $string );
		register_post_meta( '', 'scos_ca_intent_goal',           $textarea );

		// ---- Workflow fields ----
		register_post_meta( '', 'scos_ca_index_status',            $string );
		register_post_meta( '', 'scos_ca_next_step',               $string );
		register_post_meta(
			'',
			'scos_ca_optimization_progress',
			[
				'type'         => 'array',
				'single'       => true,
				'show_in_rest' => false,
				'auth_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			]
		);

		// ---- Analysis fields (written by Content_Analysis, read-only in UI) ----
		register_post_meta( '', 'scos_ca_word_count',             $int );
		register_post_meta( '', 'scos_ca_h2_count',               $int );
		register_post_meta( '', 'scos_ca_image_count',            $int );
		register_post_meta( '', 'scos_ca_reading_time',           $int );
		register_post_meta( '', 'scos_ca_reading_time_iso',       $string );
		register_post_meta( '', 'scos_ca_links_to_internal',      $int );
		register_post_meta( '', 'scos_ca_links_to_external',      $int );
		register_post_meta( '', 'scos_ca_last_analyzed',          $string );

		// ---- Schema tracking (written by Content_Analysis, read-only in UI) ----
		// Stores a sorted, deduplicated array of schema @type strings detected on
		// the post — e.g. ['FAQPage', 'HowTo']. Updated every time Content_Analysis
		// runs. Consumers: admin columns, MCP tools, schema audit reports.
		register_post_meta(
			'',
			'scos_ca_schema_track',
			[
				'type'         => 'array',
				'single'       => true,
				'show_in_rest' => false,
				'auth_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			]
		);

		// Link detail lists (serialised arrays)
		register_post_meta(
			'',
			'scos_ca_links_to_internal_list',
			[
				'type'         => 'array',
				'single'       => true,
				'show_in_rest' => false,
				'auth_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			]
		);
		register_post_meta(
			'',
			'scos_ca_links_to_external_list',
			[
				'type'         => 'array',
				'single'       => true,
				'show_in_rest' => false,
				'auth_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			]
		);
	}

	// ============================================================
	// Option helpers — single source of truth for all dropdowns
	// ============================================================

	/**
	 * Intent options: the four standard search intents (what the searcher wants).
	 *
	 * @return array<string, string>
	 */
	public static function intent_options() {
		return [
			''              => '— Not Set —',
			'informational' => 'Informational',
			'commercial'    => 'Commercial',
			'transactional' => 'Transactional',
			'navigational'  => 'Navigational',
		];
	}

	/**
	 * Purpose options: what the page is for on the site.
	 *
	 * @return array<string, string>
	 */
	public static function purpose_options() {
		return [
			''                => '— Not Set —',
			'service'         => 'Service',
			'product'         => 'Product',
			'social-proof'    => 'Social Proof',
			'about-brand'     => 'About / Brand',
			'collection'      => 'Collection',
			'conversion-tool' => 'Conversion Tool',
			'guide'           => 'Guide',
			'answer'          => 'Answer',
			'insight'         => 'Insight',
			'policy'          => 'Policy',
			'functional'      => 'Functional',
		];
	}

	/**
	 * One-line description of each intent: help text for editors and agents.
	 *
	 * @return array<string, string>
	 */
	public static function intent_descriptions() {
		return [
			'informational' => 'The searcher wants to learn or understand something.',
			'commercial'    => 'The searcher is comparing options before choosing who or what to buy.',
			'transactional' => 'The searcher is ready to act: buy, book, get a quote or enquire.',
			'navigational'  => 'The searcher wants a specific page, brand or section of the site.',
		];
	}

	/**
	 * One-line description of each purpose: help text for editors and agents.
	 *
	 * @return array<string, string>
	 */
	public static function purpose_descriptions() {
		return [
			'service'         => 'Sells one service. CTA: request a quote or book.',
			'product'         => 'Sells one product. CTA: buy online or shop.',
			'social-proof'    => 'Proof the work is good: a project, case study or review. CTA: see the results.',
			'about-brand'     => 'Who the business is and why to trust it: about, team, process. CTA: meet us.',
			'collection'      => 'Lists other pages: services, products, posts or a topic hub. CTA: browse or find yours.',
			'conversion-tool' => 'Where the conversion happens: quote form, calculator, quiz, lead magnet. CTA: get your quote or start.',
			'guide'           => 'Teaches how to do or understand something in depth. CTA: learn how.',
			'answer'          => 'Answers one question directly, e.g. an FAQ. CTA: get the answer.',
			'insight'         => 'Opinion, news or commentary from the business. CTA: read the take.',
			'policy'          => 'Legal or policy page: privacy, terms, warranty, returns.',
			'functional'      => 'A utility page with no content role: thank-you, account, login, search, 404.',
		];
	}

	/**
	 * Old intent / purpose values → v2 keys (#170).
	 *
	 * Purpose `supporting` maps to `guide` here; normalise() turns it into
	 * `answer` on FAQ posts. Keep this map permanently: old values still arrive
	 * from agents, imports and unmigrated sites.
	 *
	 * @return array{intent: array<string, string>, purpose: array<string, string>}
	 */
	public static function legacy_map() {
		return [
			'intent'  => [
				'informational_p' => 'informational',
				'informational_s' => 'informational',
				'commercial_ds'   => 'commercial',
				'trust'           => 'commercial',
				'transact_lead'   => 'transactional',
				'functional'      => 'navigational',
			],
			'purpose' => [
				'service-page'        => 'service',
				'product-page'        => 'product',
				'case-study'          => 'social-proof',
				'authority-page'      => 'about-brand',
				'content-collection'  => 'collection',
				'conversion-hub'      => 'collection',
				'conversion-event'    => 'conversion-tool',
				'conversion-endpoint' => 'functional',
				'terms'               => 'policy',
				'resource-guide'      => 'guide',
				'pillar'              => 'guide',
				'supporting'          => 'guide',
			],
		];
	}

	/**
	 * Normalise a stored or submitted intent / purpose value to a v2 key.
	 *
	 * @param string $field     'intent' or 'purpose'.
	 * @param string $value     Raw value (any case, old or new key).
	 * @param string $post_type Post type, for the FAQ `supporting` → `answer` case.
	 * @return string A key from intent_options() / purpose_options(), or '' when not valid.
	 */
	public static function normalise( $field, $value, $post_type = '' ) {
		$value = strtolower( trim( (string) $value ) );
		if ( '' === $value ) {
			return '';
		}
		$field = ( 'purpose' === $field ) ? 'purpose' : 'intent';

		if ( 'purpose' === $field && 'supporting' === $value && 'faq' === $post_type ) {
			return 'answer';
		}
		$map = self::legacy_map()[ $field ];
		if ( isset( $map[ $value ] ) ) {
			$value = $map[ $value ];
		}

		$valid = ( 'purpose' === $field ) ? self::purpose_options() : self::intent_options();
		return isset( $valid[ $value ] ) ? $value : '';
	}

	/**
	 * Intent and purpose of a post, normalised to v2 keys.
	 *
	 * @param int $post_id Post ID.
	 * @return array{intent: string, purpose: string}
	 */
	public static function get_for_post( $post_id ) {
		$post_type = (string) get_post_type( $post_id );
		return [
			'intent'  => self::normalise( 'intent', (string) get_post_meta( $post_id, 'scos_ca_intent', true ), $post_type ),
			'purpose' => self::normalise( 'purpose', (string) get_post_meta( $post_id, 'scos_ca_purpose', true ), $post_type ),
		];
	}

	/**
	 * Intent and purpose of the current front-end request.
	 *
	 * Singular views read the post's meta. Views with no post meta resolve at
	 * runtime: archives, terms and the posts index are navigational collections;
	 * search and 404 are navigational functional pages.
	 *
	 * @return array{intent: string, purpose: string}
	 */
	public static function resolve_for_request() {
		if ( is_404() || is_search() ) {
			return [ 'intent' => 'navigational', 'purpose' => 'functional' ];
		}
		if ( is_singular() ) {
			$id = (int) get_queried_object_id();
			return $id ? self::get_for_post( $id ) : [ 'intent' => '', 'purpose' => '' ];
		}
		if ( is_home() || is_archive() ) {
			return [ 'intent' => 'navigational', 'purpose' => 'collection' ];
		}
		return [ 'intent' => '', 'purpose' => '' ];
	}

	/**
	 * Sanitize callback for scos_ca_intent: only v2 keys (old keys are mapped).
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_intent( $value ) {
		if ( self::$raw_writes ) {
			return sanitize_text_field( (string) $value );
		}
		return self::normalise( 'intent', sanitize_text_field( (string) $value ) );
	}

	/**
	 * Sanitize callback for scos_ca_purpose: only v2 keys (old keys are mapped).
	 *
	 * The post type isn't known here, so a submitted `supporting` becomes
	 * `guide`; FAQ posts get `answer` from CA_Defaults or the migration.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_purpose( $value ) {
		if ( self::$raw_writes ) {
			return sanitize_text_field( (string) $value );
		}
		return self::normalise( 'purpose', sanitize_text_field( (string) $value ) );
	}

	/**
	 * Stored values that mean a v2 key: the key plus every old value mapped to it.
	 *
	 * For meta queries during the rollout, so a site that hasn't run the
	 * migration yet still matches. E.g. purpose `guide` →
	 * [guide, resource-guide, pillar, supporting].
	 *
	 * @param string $field 'intent' or 'purpose'.
	 * @param string $key   v2 key.
	 * @return string[]
	 */
	public static function stored_values( $field, $key ) {
		$field  = ( 'purpose' === $field ) ? 'purpose' : 'intent';
		$values = [ $key ];
		foreach ( self::legacy_map()[ $field ] as $old => $new ) {
			if ( $new === $key ) {
				$values[] = $old;
			}
		}
		return $values;
	}

	/**
	 * Posts a page can name as its Service Pathway, grouped by purpose.
	 *
	 * Services, products and conversion tools, plus commercial collections
	 * (and v1 `conversion-hub` pages, which were the commercial hubs).
	 *
	 * @param string[] $post_types Post types to search.
	 * @return array<string, \WP_Post[]> purpose key => posts, in purpose_options() order.
	 */
	public static function service_pathway_posts( array $post_types ) {
		$keys   = [ 'service', 'product', 'conversion-tool', 'collection' ];
		$stored = [];
		foreach ( $keys as $key ) {
			$stored = array_merge( $stored, self::stored_values( 'purpose', $key ) );
		}

		$posts = get_posts( [
			'post_type'      => $post_types,
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
			'meta_query'     => [
				[ 'key' => 'scos_ca_purpose', 'value' => array_values( array_unique( $stored ) ), 'compare' => 'IN' ],
			],
		] );
		update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );

		$groups = array_fill_keys( $keys, [] );
		foreach ( $posts as $post ) {
			$raw     = strtolower( (string) get_post_meta( $post->ID, 'scos_ca_purpose', true ) );
			$purpose = self::normalise( 'purpose', $raw, $post->post_type );
			if ( 'collection' === $purpose ) {
				$intent = self::normalise( 'intent', (string) get_post_meta( $post->ID, 'scos_ca_intent', true ) );
				if ( 'commercial' !== $intent && 'conversion-hub' !== $raw ) {
					continue;
				}
			}
			if ( isset( $groups[ $purpose ] ) ) {
				$groups[ $purpose ][] = $post;
			}
		}
		return array_filter( $groups );
	}

	/**
	 * Content maturity options.
	 *
	 * @return array<string, string>
	 */
	public static function maturity_options() {
		return [
			''                   => '— Not Set —',
			'entry'              => 'Entry',
			'professional'       => 'Professional',
			'expert'             => 'Expert',
			'thought_leader'     => 'Thought Leader',
			'industry_authority' => 'Industry Authority',
		];
	}

	/**
	 * Index status options.
	 *
	 * @return array<string, string>
	 */
	public static function index_status_options() {
		return [
			''           => 'Not Set',
			'crawled'    => 'Crawled',
			'discovered' => 'Discovered',
			'indexed'    => 'Indexed',
			'requested'  => 'Requested',
			'issue'      => 'Issue',
			'no_index'   => 'Do Not Index',
		];
	}

	/**
	 * Index status colour map for badges.
	 *
	 * @return array<string, array{color: string, bg: string}>
	 */
	public static function index_status_colors() {
		return [
			'indexed'    => [ 'color' => '#15803d', 'bg' => '#dcfce7' ],
			'crawled'    => [ 'color' => '#ca8a04', 'bg' => '#fef9c3' ],
			'discovered' => [ 'color' => '#2563eb', 'bg' => '#dbeafe' ],
			'requested'  => [ 'color' => '#0891b2', 'bg' => '#cffafe' ],
			'issue'      => [ 'color' => '#dc2626', 'bg' => '#fee2e2' ],
			'no_index'   => [ 'color' => '#dc2626', 'bg' => '#fee2e2' ],
		];
	}

	/**
	 * Optimization progress options (multi-select colour tags).
	 *
	 * @return array<string, array{label: string, color: string, bg: string}>
	 */
	public static function optimization_progress_options() {
		return [
			'idea'               => [ 'label' => 'Idea',                     'color' => '#7c3aed', 'bg' => '#ede9fe' ],
			'content'            => [ 'label' => 'Content',                  'color' => '#2563eb', 'bg' => '#dbeafe' ],
			'entities-semantics' => [ 'label' => 'Entity Semantic Coverage', 'color' => '#0891b2', 'bg' => '#cffafe' ],
			'conversion'         => [ 'label' => 'Conversion',               'color' => '#16a34a', 'bg' => '#dcfce7' ],
			'seo-basic'          => [ 'label' => 'Basic SEO',                'color' => '#ca8a04', 'bg' => '#fef9c3' ],
			'seo-advanced'       => [ 'label' => 'Advanced SEO',             'color' => '#ea580c', 'bg' => '#ffedd5' ],
			'authority-outreach' => [ 'label' => 'Authority Outreach',       'color' => '#be185d', 'bg' => '#fce7f3' ],
			'amplification'      => [ 'label' => 'Social Amplification',     'color' => '#4f46e5', 'bg' => '#e0e7ff' ],
		];
	}

	/**
	 * Content maturity colour map for admin column badges.
	 *
	 * @return array<string, array{color: string, bg: string}>
	 */
	public static function maturity_colors() {
		return [
			'entry'              => [ 'color' => '#92400e', 'bg' => '#fef3c7' ],
			'professional'       => [ 'color' => '#1e3a8a', 'bg' => '#bfdbfe' ],
			'expert'             => [ 'color' => '#5b21b6', 'bg' => '#ddd6fe' ],
			'thought_leader'     => [ 'color' => '#0f766e', 'bg' => '#ccfbf1' ],
			'industry_authority' => [ 'color' => '#065f46', 'bg' => '#d1fae5' ],
		];
	}

	/**
	 * Intent colour map for admin column badges.
	 *
	 * @return array<string, array{color: string, bg: string}>
	 */
	public static function intent_colors() {
		return [
			'informational' => [ 'color' => '#1d4ed8', 'bg' => '#dbeafe' ],
			'commercial'    => [ 'color' => '#b45309', 'bg' => '#fef3c7' ],
			'transactional' => [ 'color' => '#15803d', 'bg' => '#dcfce7' ],
			'navigational'  => [ 'color' => '#374151', 'bg' => '#f3f4f6' ],
		];
	}

	/**
	 * Purpose colour map for admin column badges.
	 *
	 * @return array<string, array{color: string, bg: string}>
	 */
	public static function purpose_colors() {
		return [
			'service'         => [ 'color' => '#15803d', 'bg' => '#dcfce7' ],
			'product'         => [ 'color' => '#166534', 'bg' => '#bbf7d0' ],
			'social-proof'    => [ 'color' => '#1d4ed8', 'bg' => '#dbeafe' ],
			'about-brand'     => [ 'color' => '#4f46e5', 'bg' => '#e0e7ff' ],
			'collection'      => [ 'color' => '#0f766e', 'bg' => '#ccfbf1' ],
			'conversion-tool' => [ 'color' => '#0e7490', 'bg' => '#cffafe' ],
			'guide'           => [ 'color' => '#6d28d9', 'bg' => '#f5f3ff' ],
			'answer'          => [ 'color' => '#0891b2', 'bg' => '#cffafe' ],
			'insight'         => [ 'color' => '#be185d', 'bg' => '#fce7f3' ],
			'policy'          => [ 'color' => '#4b5563', 'bg' => '#f3f4f6' ],
			'functional'      => [ 'color' => '#374151', 'bg' => '#f9fafb' ],
		];
	}

	/**
	 * Next step options (single-select colour badge).
	 *
	 * "revise" and "review" also activate the front-end Revision Viewer module.
	 *
	 * @return array<string, array{label: string, color: string, bg: string}>
	 */
	public static function next_step_options() {
		return [
			''           => [ 'label' => '— Not Set —', 'color' => '#6b7280', 'bg' => '#f3f4f6' ],
			'approve'    => [ 'label' => 'Approved',    'color' => '#15803d', 'bg' => '#dcfce7' ],
			'testing'    => [ 'label' => 'Testing',     'color' => '#ca8a04', 'bg' => '#fef9c3' ],
			'revise'     => [ 'label' => 'Revise',      'color' => '#2563eb', 'bg' => '#dbeafe' ],
			'review'     => [ 'label' => 'Review',      'color' => '#0d9488', 'bg' => '#ccfbf1' ],
			'ai-updated' => [ 'label' => 'AI Updated',  'color' => '#6d28d9', 'bg' => '#f5f3ff' ],
			'merge'      => [ 'label' => 'Merge',       'color' => '#7c3aed', 'bg' => '#ede9fe' ],
			'archive'    => [ 'label' => 'Archive',     'color' => '#dc2626', 'bg' => '#fee2e2' ],
		];
	}
}
