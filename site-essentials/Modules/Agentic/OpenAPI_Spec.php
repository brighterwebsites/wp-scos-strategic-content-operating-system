<?php
/**
 * Agentic — OpenAPI 3.1 Description + Health Endpoint
 *
 * v1.11 | 2026-12-27
 *
 * v1.11 | 2026-12-27 — tldr on the full content record (#381).
 * v1.10 | 2026-12-19 — info.description matches the operations listed: it no longer says nothing sends
 *                      on a site where POST /enquiry/send is on (#373).
 * v1.9 | 2026-12-17 — topic parameter on search and list; topics on results; content_topics in site-info.
 * v1.8 | 2026-12-03 — /search: best match first, limit parameter, snippet field (#335).
 * v1.7 | 2026-11-30 — type parameter (post type) on search, list and content; summaries carry type.
 * v1.6 | 2026-11-30 — purpose / intent enums and fallbacks are the v2 keys (#170).
 * v1.5 | 2026-11-25 — /enquiry/send is described for the site's delivery mode (#267).
 * v1.4 | 2026-10-25 — /content/{slug} returns stored Markdown for builder pages (format field).
 * v1.3 | 2026-10-25 — POST /enquiry/send, when agent-sent enquiries are on (#225).
 * v1.2 | 2026-10-25 — GET /enquiry documents the `link` format (build the link without POST).
 * v1.1 | 2026-10-22 — enquiry handoff paths (/enquiry, /enquiry/link), listed
 *                     only when an enquiry page is set. (#200 D17)
 *
 * WHAT THIS IS FOR
 * ----------------
 * An OpenAPI document is a machine-readable contract for an HTTP API: paths,
 * parameters, response shapes, types. Agents and tooling read it to work out
 * how to call an API without a human reading docs first.
 *
 * This is the piece that makes /.well-known/api-catalog worth publishing. A
 * catalog whose service-desc link points at nothing is just an announcement
 * that an API exists. Pointing it at a real OpenAPI document means an agent
 * can go from "this site has an API" to "here is exactly how to query it"
 * in two requests.
 *
 * Routes added:
 *   GET /wp-json/scos/v1/openapi.json  — the OpenAPI 3.1 document
 *   GET /wp-json/scos/v1/health        — liveness probe (the catalog's status rel)
 *
 * WHY HAND-AUTHORED RATHER THAN GENERATED
 * ---------------------------------------
 * WordPress can partially self-describe: rest_get_server()->get_routes()
 * exposes registered args, and an OPTIONS request returns a schema. But that
 * output describes *parameters* well and *response bodies* not at all, and
 * it carries none of the prose that makes a spec useful to an agent deciding
 * whether to call something.
 *
 * So the document is authored here as a PHP array. The trade-off is real: it
 * can drift from Content_API if routes change and this file doesn't. The
 * mitigation is that both live in the same module, and the namespace is read
 * from Content_API::NAMESPACE rather than repeated as a literal.
 *
 * NOTE ON VERSIONS
 * ----------------
 * OpenAPI 3.1 is used because it aligns with JSON Schema 2020-12, so the
 * schema objects here are valid JSON Schema. 3.0 used a divergent subset and
 * would need "nullable" instead of type arrays. If a consumer rejects this
 * document, check whether it only speaks 3.0.
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

defined( 'ABSPATH' ) || exit;

class OpenAPI_Spec {

	// ── Boot ─────────────────────────────────────────────────────────────────

	public static function init(): void {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
	}

	public static function register_routes(): void {
		register_rest_route( Content_API::NAMESPACE, '/openapi.json', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ __CLASS__, 'handle_spec' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( Content_API::NAMESPACE, '/health', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ __CLASS__, 'handle_health' ],
			'permission_callback' => '__return_true',
		] );
	}

	// ── Handlers ──────────────────────────────────────────────────────────────

	public static function handle_spec( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( self::build_spec(), 200 );
	}

	/**
	 * Liveness probe. Deliberately minimal — it must not touch the database,
	 * or it stops being a useful signal about whether the API layer is up.
	 */
	public static function handle_health( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( [
			'status'  => 'ok',
			'version' => Agentic_Module::get_version(),
			'time'    => gmdate( 'c' ),
		], 200 );
	}

	// ── Document ──────────────────────────────────────────────────────────────

	/**
	 * Public so the API Catalog can read the served URL without duplicating it.
	 */
	public static function get_spec_url(): string {
		return rest_url( Content_API::NAMESPACE . '/openapi.json' );
	}

	public static function get_health_url(): string {
		return rest_url( Content_API::NAMESPACE . '/health' );
	}

	/**
	 * Build the OpenAPI 3.1 document.
	 *
	 * @return array
	 */
	public static function build_spec(): array {
		$site_name = get_bloginfo( 'name' );

		return [
			'openapi' => '3.1.0',
			'info'    => [
				'title'       => $site_name . ' — SCOS Content API',
				'version'     => Agentic_Module::get_version(),
				'description' => self::info_description(),
				'contact'     => [
					'url' => home_url(),
				],
			],
			'servers' => [
				[
					'url'         => rest_url( Content_API::NAMESPACE ),
					'description' => 'Production',
				],
			],
			'paths'   => [
				'/search'         => self::path_search(),
				'/list'           => self::path_list(),
				'/content/{slug}' => self::path_content(),
				'/site-info'      => self::path_site_info(),
				'/health'         => self::path_health(),
			] + self::enquiry_paths(),
			'components' => [
				'schemas'    => [
					'ContentSummary' => self::schema_content_summary(),
					'ContentFull'    => self::schema_content_full(),
					'SiteInfo'       => self::schema_site_info(),
				],
				'parameters' => [
					'purpose' => self::param_purpose(),
					'intent'  => self::param_intent(),
					'type'    => self::param_type(),
					'topic'   => self::param_topic(),
				],
			],
		];
	}

	// ── Paths ─────────────────────────────────────────────────────────────────

	private static function path_search(): array {
		return [
			'get' => [
				'operationId' => 'searchContent',
				'summary'     => 'Search content by keyword',
				'description' => 'Search across published content (every post type the site search shows), best match first: words in the title, SEO title or target query count most. Noindex pages are left out. Optionally narrowed by type, content purpose or search intent. Returns summaries with a snippet showing where the words appear, without body content. Call /content/{slug} for a full record. The same search is served as Markdown at /.well-known/search?q=.',
				'parameters'  => [
					[
						'name'        => 'query',
						'in'          => 'query',
						'required'    => true,
						'description' => 'Keyword to search for.',
						'schema'      => [ 'type' => 'string' ],
					],
					[ '$ref' => '#/components/parameters/type' ],
					[ '$ref' => '#/components/parameters/purpose' ],
					[ '$ref' => '#/components/parameters/intent' ],
					[ '$ref' => '#/components/parameters/topic' ],
					[
						'name'        => 'limit',
						'in'          => 'query',
						'required'    => false,
						'description' => 'Most results to return.',
						'schema'      => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20 ],
					],
				],
				'responses'   => [
					'200' => [
						'description' => 'Matching content, best match first.',
						'content'     => [
							'application/json' => [
								'schema' => [
									'type'  => 'array',
									'items' => [ '$ref' => '#/components/schemas/ContentSummary' ],
								],
							],
						],
					],
				],
			],
		];
	}

	private static function path_list(): array {
		return [
			'get' => [
				'operationId' => 'listContent',
				'summary'     => 'List published content',
				'description' => 'Published content of every post type the site search shows, newest first, optionally filtered by type, purpose or intent. Useful for surveying what exists before searching.',
				'parameters'  => [
					[ '$ref' => '#/components/parameters/type' ],
					[ '$ref' => '#/components/parameters/purpose' ],
					[ '$ref' => '#/components/parameters/intent' ],
					[ '$ref' => '#/components/parameters/topic' ],
				],
				'responses'   => [
					'200' => [
						'description' => 'Content list, up to 100 results.',
						'content'     => [
							'application/json' => [
								'schema' => [
									'type'  => 'array',
									'items' => [ '$ref' => '#/components/schemas/ContentSummary' ],
								],
							],
						],
					],
				],
			],
		];
	}

	private static function path_content(): array {
		return [
			'get' => [
				'operationId' => 'getContent',
				'summary'     => 'Get one item by slug',
				'description' => 'Full record for a single post or page, including its readable text. For pages built with a page builder the text is the rendered page as Markdown (format: markdown). If a page has not been analysed yet, content is empty and _note says to request the page URL with an Accept: text/markdown header instead.',
				'parameters'  => [
					[
						'name'        => 'slug',
						'in'          => 'path',
						'required'    => true,
						'description' => 'URL slug of the post or page.',
						'schema'      => [ 'type' => 'string' ],
					],
					[ '$ref' => '#/components/parameters/type' ],
				],
				'responses'   => [
					'200' => [
						'description' => 'The content record.',
						'content'     => [
							'application/json' => [
								'schema' => [ '$ref' => '#/components/schemas/ContentFull' ],
							],
						],
					],
					'404' => [
						'description' => 'No published item matches that slug.',
					],
				],
			],
		];
	}

	private static function path_site_info(): array {
		return [
			'get' => [
				'operationId' => 'getSiteInfo',
				'summary'     => 'Get site context',
				'description' => 'Who this business is, what it does, who it serves, and which topics it covers. Worth calling first — it frames how to interpret the rest of the content.',
				'responses'   => [
					'200' => [
						'description' => 'Site context.',
						'content'     => [
							'application/json' => [
								'schema' => [ '$ref' => '#/components/schemas/SiteInfo' ],
							],
						],
					],
				],
			],
		];
	}

	/**
	 * Only listed when the site has an enquiry page, so the spec never
	 * describes a route that 404s.
	 */
	private static function enquiry_paths(): array {
		if ( ! Enquiry_Form::is_enabled() ) {
			return [];
		}

		return [
			'/enquiry'      => [
				'get' => [
					'operationId' => 'getEnquiryForm',
					'summary'     => 'Get the enquiry form\'s fields',
					'description' => 'The fields of the site\'s enquiry or quote form: name, type, whether required, and the allowed options for multiple-choice fields. Read this before building a link. `link` gives the link format (base, rules, example), so an agent that can\'t POST can build the pre-filled link itself without calling /enquiry/link.',
					'responses'   => [
						'200' => [ 'description' => 'The form: form, description, url, fields[], link {base, rules, example}, how.' ],
						'503' => [ 'description' => 'The enquiry page has no annotated form.' ],
					],
				],
			],
			'/enquiry/link' => [
				'post' => [
					'operationId' => 'buildEnquiryLink',
					'summary'     => 'Build a pre-filled enquiry link',
					'description' => 'Returns a link that opens the site\'s form filled in with these values. Nothing is sent: give the link to the person, who checks the form and presses send. Unknown fields and values that are not one of a field\'s options come back in ignored.',
					'requestBody' => [
						'required' => true,
						'content'  => [
							'application/json' => [
								'schema' => [
									'type'       => 'object',
									'required'   => [ 'fields' ],
									'properties' => [
										'fields' => [
											'type'                 => 'object',
											'description'          => 'Field name => value, or a list of values for multiple-choice fields.',
											'additionalProperties' => [
												'oneOf' => [
													[ 'type' => 'string' ],
													[ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
												],
											],
										],
									],
								],
							],
						],
					],
					'responses'   => [
						'200' => [
							'description' => 'The link.',
							'content'     => [
								'application/json' => [
									'schema' => [
										'type'       => 'object',
										'properties' => [
											'url'              => [ 'type' => 'string', 'format' => 'uri' ],
											'filled'           => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
											'missing_required' => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
											'ignored'          => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
											'next'             => [ 'type' => 'string' ],
										],
									],
								],
							],
						],
						'503' => [ 'description' => 'The enquiry page has no annotated form.' ],
					],
				],
			],
		] + self::enquiry_send_path();
	}

	/**
	 * The document's opening description.
	 *
	 * Agents read this before the paths, so it has to agree with them: the
	 * enquiry routes are listed only when an enquiry form is set, and the send
	 * route only when agent-sent enquiries are on.
	 *
	 * @return string
	 */
	private static function info_description(): string {
		$content = 'Access to published content, filterable by the SCOS content architecture fields (purpose, search intent and topic). Intended for AI agents and automated consumers. No authentication required.';

		if ( ! Enquiry_Form::is_enabled() ) {
			return $content . ' Every operation is read-only: nothing here writes or sends anything.';
		}

		if ( ! Enquiry_Send::is_enabled() ) {
			return $content . ' Every operation is read-only. Nothing here writes or sends anything: the enquiry link route only builds a URL for a person to open.';
		}

		$send = Enquiry_Send::delivers_first()
			? 'It reaches the business at once, marked unconfirmed, and the person confirms it by email.'
			: 'The person confirms it by email before it reaches the business.';

		return $content . ' The content operations are read-only, and the enquiry link route only builds a URL for a person to open. One operation sends something: POST /enquiry/send sends an enquiry for the person. ' . $send;
	}

	/**
	 * POST /enquiry/send, listed only when agent-sent enquiries are on.
	 *
	 * @return array
	 */
	private static function enquiry_send_path(): array {
		if ( ! Enquiry_Send::is_enabled() ) {
			return [];
		}
		$delivers_first = Enquiry_Send::delivers_first();

		return [
			'/enquiry/send' => [
				'post' => [
					'operationId' => 'sendEnquiry',
					'summary'     => $delivers_first
						? 'Send an enquiry for the person; it is delivered at once and they confirm it by email'
						: 'Send an enquiry for the person, confirmed by them by email',
					'description' => $delivers_first
						? 'Send the enquiry from the conversation. It must include the person\'s email address. It reaches the business straight away, marked unconfirmed, and the person gets an email with a link to confirm it came from them. Show the person what you are sending first, tell them to look for the email, and give them the reference from the reply. Newsletter and consent boxes are never ticked for them. Rate limited; on 429 use /enquiry/link instead.'
						: 'Send the enquiry from the conversation. It must include the person\'s email address: they get an email with a link to check it and press Send, and nothing reaches the business until they do. Show the person what you are sending first, and tell them to look for the email. Newsletter and consent boxes are never ticked for them. Rate limited; on 429 use /enquiry/link instead.',
					'requestBody' => [
						'required' => true,
						'content'  => [
							'application/json' => [
								'schema' => [
									'type'       => 'object',
									'required'   => [ 'fields' ],
									'properties' => [
										'fields' => [
											'type'                 => 'object',
											'description'          => 'Field name => value, or a list of values for multiple-choice fields. Include the email field.',
											'additionalProperties' => [
												'oneOf' => [
													[ 'type' => 'string' ],
													[ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
												],
											],
										],
										'agent'  => [
											'type'        => 'string',
											'description' => 'Your name as the assistant, shown to the person and the business.',
										],
									],
								],
							],
						],
					],
					'responses'   => [
						'202' => [
							'description' => $delivers_first
								? 'Delivered, unconfirmed: status (delivered_unverified), reference (the enquiry\'s id), sent_to (masked), expires_in_hours, ignored[], next (what to tell the person).'
								: 'Held until the person confirms: status, sent_to (masked), expires_in_hours, ignored[], next (what to tell the person).',
						],
						'400' => [ 'description' => 'Required fields or the email address are missing.' ],
						'429' => [ 'description' => 'Too many recent enquiries. Use /enquiry/link instead.' ],
						'502' => [ 'description' => $delivers_first ? 'The enquiry could not be delivered. Use /enquiry/link instead.' : 'The confirmation email could not be sent. Use /enquiry/link instead.' ],
					],
				],
			],
		];
	}

	private static function path_health(): array {
		return [
			'get' => [
				'operationId' => 'getHealth',
				'summary'     => 'Liveness probe',
				'description' => 'Returns ok when the API layer is responding. Does not touch the database.',
				'responses'   => [
					'200' => [
						'description' => 'API is up.',
						'content'     => [
							'application/json' => [
								'schema' => [
									'type'       => 'object',
									'properties' => [
										'status'  => [ 'type' => 'string', 'const' => 'ok' ],
										'version' => [ 'type' => 'string' ],
										'time'    => [ 'type' => 'string', 'format' => 'date-time' ],
									],
								],
							],
						],
					],
				],
			],
		];
	}

	// ── Reusable parameters ───────────────────────────────────────────────────

	/**
	 * Enum values are pulled from Meta_Fields so the spec cannot drift from the
	 * options the admin UI actually offers.
	 */
	private static function param_purpose(): array {
		return [
			'name'        => 'purpose',
			'in'          => 'query',
			'required'    => false,
			'description' => 'Filter by content purpose (scos_ca_purpose) — the role a page plays in the content architecture.',
			'schema'      => [
				'type' => 'string',
				'enum' => self::purpose_values(),
			],
		];
	}

	private static function param_type(): array {
		return [
			'name'        => 'type',
			'in'          => 'query',
			'required'    => false,
			'description' => 'Limit to one post type. Omit for all.',
			'schema'      => [
				'type' => 'string',
				'enum' => Content_API::post_types(),
			],
		];
	}

	private static function param_topic(): array {
		return [
			'name'        => 'topic',
			'in'          => 'query',
			'required'    => false,
			'description' => 'Limit to one topic, by slug (a name works too). The topics that have readable items are listed as content_topics in /site-info; a parent topic includes its child topics. An unknown topic is a 400 that lists the ones available.',
			'schema'      => [ 'type' => 'string' ],
		];
	}

	private static function param_intent(): array {
		return [
			'name'        => 'intent',
			'in'          => 'query',
			'required'    => false,
			'description' => 'Filter by search intent (scos_ca_intent) — what a visitor is trying to accomplish.',
			'schema'      => [
				'type' => 'string',
				'enum' => self::intent_values(),
			],
		];
	}

	/**
	 * Read purpose slugs from the Content Architecture module when available,
	 * so this stays in sync with the dropdown in the editor. Falls back to a
	 * static list if that module is not loaded.
	 *
	 * @return string[]
	 */
	private static function purpose_values(): array {
		$class = '\SiteEssentials\Modules\ContentArchitecture\Meta_Fields';

		if ( class_exists( $class ) && method_exists( $class, 'purpose_options' ) ) {
			$keys = array_keys( $class::purpose_options() );
			return array_values( array_filter( $keys, static fn( $k ) => '' !== $k ) );
		}

		return [ 'service', 'product', 'social-proof', 'about-brand', 'collection', 'conversion-tool', 'guide', 'answer', 'insight', 'policy', 'functional' ];
	}

	/**
	 * @return string[]
	 */
	private static function intent_values(): array {
		$class = '\SiteEssentials\Modules\ContentArchitecture\Meta_Fields';

		if ( class_exists( $class ) && method_exists( $class, 'intent_options' ) ) {
			$keys = array_keys( $class::intent_options() );
			return array_values( array_filter( $keys, static fn( $k ) => '' !== $k ) );
		}

		return [ 'informational', 'commercial', 'transactional', 'navigational' ];
	}

	// ── Schemas ───────────────────────────────────────────────────────────────

	private static function schema_content_summary(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'title'   => [ 'type' => 'string' ],
				'slug'    => [ 'type' => 'string', 'description' => 'Pass to /content/{slug}.' ],
				'type'    => [ 'type' => 'string', 'description' => 'Post type, e.g. page, post, product. Pass to /content/{slug}?type= when slugs could clash.' ],
				'url'     => [ 'type' => 'string', 'format' => 'uri' ],
				'excerpt' => [ 'type' => 'string', 'description' => 'SEO description, else excerpt, trimmed to roughly 30 words.' ],
				'snippet' => [ 'type' => 'string', 'description' => '/search only: up to ~240 characters of the body around the first matching word. Empty when the words are only in the title or SEO fields.' ],
				'purpose' => [ 'type' => 'string', 'description' => 'Empty when unset on the post.' ],
				'intent'  => [ 'type' => 'string', 'description' => 'Empty when unset on the post.' ],
				'topics'  => self::schema_topics(),
			],
		];
	}

	private static function schema_content_full(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'title'          => [ 'type' => 'string' ],
				'slug'           => [ 'type' => 'string' ],
				'type'           => [ 'type' => 'string' ],
				'url'            => [ 'type' => 'string', 'format' => 'uri' ],
				'published_date' => [ 'type' => 'string', 'format' => 'date' ],
				'modified_date'  => [ 'type' => 'string', 'format' => 'date', 'description' => 'When the item was last changed. Use this, not published_date, to judge how current it is.' ],
				'purpose'        => [ 'type' => 'string' ],
				'intent'         => [ 'type' => 'string' ],
				'tldr'           => [ 'type' => 'string', 'description' => 'The page\'s short answer, written and approved by the site owner. Left out when the page has none.' ],
				'topics'         => self::schema_topics(),
				'content'        => [
					'type'        => 'string',
					'description' => 'The page text: plain text from post content, or Markdown rendered from the live page for builder pages (see format).',
				],
				'format'         => [
					'type'        => 'string',
					'enum'        => [ 'text', 'markdown' ],
					'description' => 'How content is written.',
				],
				'_note'          => [
					'type'        => 'string',
					'description' => 'Present only when content is empty, explaining why and what to request instead.',
				],
			],
		];
	}

	private static function schema_site_info(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'name'        => [ 'type' => 'string' ],
				'tagline'     => [ 'type' => 'string' ],
				'description' => [ 'type' => 'string' ],
				'author'      => [ 'type' => 'string' ],
				'location'    => [ 'type' => 'string' ],
				'services'    => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
				'topics'      => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
				'content_topics' => [
					'type'        => 'array',
					'description' => 'Topics that have at least one readable item, most items first. Pass a slug as `topic` to /search or /list. Absent on sites without topics.',
					'items'       => [
						'type'       => 'object',
						'properties' => [
							'slug'   => [ 'type' => 'string' ],
							'name'   => [ 'type' => 'string' ],
							'count'  => [ 'type' => 'integer', 'description' => 'Published, readable items in the topic and its child topics.' ],
							'parent' => [ 'type' => 'string', 'description' => 'Slug of the parent topic, when there is one.' ],
						],
					],
				],
				'url'         => [ 'type' => 'string', 'format' => 'uri' ],
			],
		];
	}

	/** The topics on one item. Absent on sites without topics. */
	private static function schema_topics(): array {
		return [
			'type'        => 'array',
			'description' => 'The item\'s topics. Empty when it has none; absent on sites without topics.',
			'items'       => [
				'type'       => 'object',
				'properties' => [
					'slug' => [ 'type' => 'string', 'description' => 'Pass as `topic` to /search or /list.' ],
					'name' => [ 'type' => 'string' ],
				],
			],
		];
	}
}
