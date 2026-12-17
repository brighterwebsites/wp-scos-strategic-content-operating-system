<?php
/**
 * Agentic — ARD catalog (Agentic Resource Discovery) — EXPERIMENTAL
 *
 * v2.1 | 2026-12-16 — ard.json is served as application/ard+json (the type the IETF
 *                      drafts register); OpenAPI entries use application/openapi+json.
 * v2.0 | 2026-12-04 — One entry per job an agent can do (search and read; contact),
 *                      not per file. Queries come from Business Info (category,
 *                      offering, city) instead of the business name, with a
 *                      per-site override. Entries carry description and
 *                      capabilities, and say which tools write (POST). Tools a
 *                      site plugin adds with a 'catalog' key get their own entry.
 * v1.2 | 2026-11-26 — No Agentmap line when the site discourages search engines (#243).
 * v1.1 | 2026-10-30 — Link headers, <head> links and a robots.txt Agentmap line point at the catalog
 * v1.0 | 2026-10-21
 *
 * WHAT THIS IS FOR
 * ----------------
 * An ARD catalog lists what an agent can do on a site, so a discovery agent
 * or registry can find it in one fetch. Registries index each entry by its
 * representativeQueries and rank the entry, not the file it points at. So
 * the entries here are jobs, each pointing at the document that says how:
 *
 *   content   search and read the site            read-only
 *   contact   enquiry form, link, send_enquiry    send_enquiry is a write (POST)
 *   api       the same over REST (MCP on only)    OpenAPI
 *   <plugin>  tools a site plugin adds with a 'catalog' key (Mcp_Server header)
 *
 * With the MCP connector on, content and contact point at the MCP server card;
 * off, at the OpenAPI file. Plugin entries need the connector (the tools only
 * exist there).
 *
 * QUERIES
 * -------
 * Phrased the way a person asks their agent ("find a website design business
 * in Ballarat and send them an enquiry"), from scos_biz_business_category,
 * _offering and _city. A query that only works with the business name only
 * finds people who already know it. A business that serves a region, not one
 * city, sets its own in scos_agentic_ard_content_queries and
 * scos_agentic_ard_contact_queries (one per line, 2-5; fewer than 2 = generated).
 * ARD has no method field, so a write tool is named in description and listed
 * in capabilities; the MCP card carries its readOnlyHint.
 *
 * WHY IT IS BEHIND AN OPT-IN (scos_agentic_ard_enabled, default off)
 * -----------------------------------------------------------------
 * - ARD is a proposal (v0.91, Aug 2026) and has already moved its path once.
 * - Released Lighthouse (13.5) validates an older schema: specVersion "1.0",
 *   and ONLY specVersion / host / entries at the top level. Without a file the
 *   audit is Not Applicable; with one, any mismatch scores 0. So this must
 *   never reach a client site by accident.
 *
 * SHAPE
 * -----
 * The same document is served at two paths:
 *   /.well-known/ard.json         current spec path (Lighthouse main reads it)
 *   /.well-known/ai-catalog.json  legacy path (isitagentready, Lighthouse 13.5)
 * with Access-Control-Allow-Origin: * as the checkers expect. ard.json is
 * application/ard+json: draft-bu-dawn-ard-discovery registers it and a client
 * following the draft treats any other type as no manifest (v0.91 clients and
 * Lighthouse don't check). The legacy path stays application/json, which is
 * what its checkers were written against.
 *
 * An OpenAPI entry's type is application/openapi+json. Registries match type
 * as a literal filter key. That is the type draft-ietf-httpapi-rest-api-mediatypes
 * registers; application/vnd.oai.openapi+json is its deprecated, unregistered
 * alias, and the ardregistry.net validator flags it as unknown. No version
 * parameter: the same validator rejects ";version=3.1". Top-level keys
 * are limited to the three Lighthouse 13.5 accepts. Entries add description
 * and capabilities (in the v0.91 entry schema): check a site in PageSpeed
 * Insights before turning this on across the fleet, in case 13.5 rejects them.
 * Every entry url points at a document this module serves, so none can
 * dangle. Nothing authenticated is listed (no WordPress MCP endpoint).
 *
 * Filter: scos_ard_catalog (array $catalog) — add or adjust entries.
 *
 * Decision log: issue #200, D14.
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

defined( 'ABSPATH' ) || exit;

class Ard_Catalog {

	const OPTION = 'scos_agentic_ard_enabled';
	const PATHS  = [ 'ard.json', 'ai-catalog.json' ];

	// ── Boot ─────────────────────────────────────────────────────────────────

	public static function init(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		add_filter( 'scos_well_known_response', [ __CLASS__, 'maybe_serve' ], 10, 2 );
		add_action( 'send_headers', [ __CLASS__, 'send_link_headers' ] );
		add_action( 'wp_head', [ __CLASS__, 'output_head_links' ] );
		// After Virtual_Files (99), which replaces the whole file with the site's own content.
		add_filter( 'robots_txt', [ __CLASS__, 'add_robots_line' ], 100, 2 );
	}

	public static function is_enabled(): bool {
		return (bool) get_option( self::OPTION, false );
	}

	/**
	 * @param  array|null $response Response from an earlier handler, if any.
	 * @param  string     $path     Requested path minus the /.well-known/ prefix.
	 * @return array|null
	 */
	public static function maybe_serve( $response, string $path ) {
		if ( ! in_array( $path, self::PATHS, true ) ) {
			return $response;
		}

		return [
			'content' => wp_json_encode( self::build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
			'type'    => 'ard.json' === $path ? 'application/ard+json' : 'application/json',
			'headers' => [ 'Access-Control-Allow-Origin' => '*' ],
		];
	}

	public static function get_url(): string {
		return home_url( '/.well-known/ard.json' );
	}

	public static function get_legacy_url(): string {
		return home_url( '/.well-known/ai-catalog.json' );
	}

	// ── Pointers to the catalog ───────────────────────────────────────────────

	/**
	 * Link headers on every response: rel="ard" (spec) and rel="ai-catalog" (checkers).
	 */
	public static function send_link_headers(): void {
		header( 'Link: <' . esc_url_raw( self::get_url() ) . '>; rel="ard"', false );
		header( 'Link: <' . esc_url_raw( self::get_legacy_url() ) . '>; rel="ai-catalog"', false );
	}

	public static function output_head_links(): void {
		printf( '<link rel="ard" href="%s">' . "\n", esc_url( self::get_url() ) );
		printf( '<link rel="ai-catalog" href="%s">' . "\n", esc_url( self::get_legacy_url() ) );
	}

	/**
	 * Append an Agentmap line to robots.txt unless the site's own content already has one.
	 * Agentmap is not a robots.txt standard; crawlers ignore lines they don't know.
	 * Skipped when the site discourages search engines, so a hidden site isn't advertised.
	 *
	 * @param string          $output Robots.txt content.
	 * @param bool|int|string $public Whether the site allows indexing (blog_public).
	 */
	public static function add_robots_line( string $output, $public ): string {
		if ( ! $public || false !== stripos( $output, 'agentmap:' ) ) {
			return $output;
		}
		return rtrim( $output ) . "\n\nAgentmap: " . self::get_legacy_url() . "\n";
	}


	// ── Document ──────────────────────────────────────────────────────────────

	/**
	 * The catalog: one entry per job an agent can do here, each pointing at the
	 * document that describes how (the MCP server card, else the OpenAPI file).
	 *
	 * @return array
	 */
	public static function build(): array {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$name = self::site_name();
		$mcp  = Mcp_Server::is_enabled();
		$ns   = $mcp ? 'mcp' : 'api';

		$entries = [];

		$content_tools = [ 'search_content', 'list_content', 'get_content', 'get_site_info' ];
		$entries[]     = self::entry(
			"urn:air:{$host}:{$ns}:content",
			/* translators: %s: business name */
			sprintf( __( 'Search and read %s', 'site-essentials' ), $name ),
			$mcp,
			self::content_description( $name, $mcp ),
			$content_tools,
			self::queries( self::OPTION_CONTENT_QUERIES, self::default_content_queries() )
		);

		if ( Enquiry_Form::is_enabled() ) {
			$contact_tools = [ 'get_enquiry_form', 'prepare_enquiry_link' ];
			if ( Enquiry_Send::is_enabled() ) {
				$contact_tools[] = 'send_enquiry';
			}
			$entries[] = self::entry(
				"urn:air:{$host}:{$ns}:contact",
				/* translators: %s: business name */
				sprintf( __( 'Contact %s', 'site-essentials' ), $name ),
				$mcp,
				self::contact_description( $name, $mcp ),
				$contact_tools,
				self::queries( self::OPTION_CONTACT_QUERIES, self::default_contact_queries() )
			);
		}

		if ( $mcp ) {
			// The same jobs over plain HTTP, for clients that don't speak MCP.
			$entries[] = self::entry(
				"urn:air:{$host}:api:content",
				/* translators: %s: business name */
				sprintf( __( '%s REST API (OpenAPI)', 'site-essentials' ), $name ),
				false,
				self::api_description( $name ),
				[],
				self::default_api_queries()
			);

			foreach ( self::plugin_entries( $host, $name ) as $entry ) {
				$entries[] = $entry;
			}
		}

		$catalog = [
			'specVersion' => '1.0',
			'host'        => [
				'displayName' => $name,
				'identifier'  => 'did:web:' . $host,
			],
			'entries'     => $entries,
		];

		/**
		 * Filter: scos_ard_catalog — the whole document, last say.
		 *
		 * @param array $catalog specVersion, host, entries.
		 */
		return apply_filters( 'scos_ard_catalog', $catalog );
	}

	/**
	 * @param string   $id           urn:air: identifier.
	 * @param string   $display      Display name.
	 * @param bool     $mcp          Point at the MCP server card (else OpenAPI).
	 * @param string   $description  What it does, read or write.
	 * @param string[] $capabilities Tool names.
	 * @param string[] $queries      2–5 natural-language requests it answers.
	 */
	private static function entry( string $id, string $display, bool $mcp, string $description, array $capabilities, array $queries ): array {
		return array_filter( [
			'identifier'            => $id,
			'displayName'           => $display,
			'type'                  => $mcp ? 'application/mcp-server-card+json' : 'application/openapi+json',
			'url'                   => $mcp ? Mcp_Server_Card::get_url() : OpenAPI_Spec::get_spec_url(),
			'description'           => $description,
			'capabilities'          => array_values( $capabilities ),
			'representativeQueries' => array_values( $queries ),
		], static function ( $value ) {
			return [] !== $value && '' !== $value;
		} );
	}

	// ── Descriptions ─────────────────────────────────────────────────────────

	private static function content_description( string $name, bool $mcp ): string {
		$text = sprintf( 'Search and read the published pages, services and articles of %s. Read-only, no login.', $name );
		if ( Search_For_Agents::is_enabled() ) {
			$text .= ' Also searchable as Markdown: GET ' . Search_For_Agents::get_url_template();
		}
		return $text;
	}

	private static function contact_description( string $name, bool $mcp ): string {
		$read = $mcp ? 'get_enquiry_form and prepare_enquiry_link are read-only.' : 'GET /enquiry and /enquiry/link are read-only.';
		$send = $mcp ? 'send_enquiry' : 'POST /enquiry/send';

		if ( ! Enquiry_Send::is_enabled() ) {
			return sprintf( 'Read the %s enquiry form and prepare a link that opens it filled in. The person checks it and presses Send themselves: the agent sends nothing. Read-only, no login.', $name );
		}

		$confirm = Enquiry_Send::delivers_first()
			? 'It reaches the business straight away, marked unconfirmed, and the person confirms it from an email.'
			: 'Nothing reaches the business until the person confirms it from an email.';

		return sprintf( 'Send an enquiry to %1$s for the person you are helping. %2$s is a write action (POST): it sends a message to the business, so call it only with the person\'s agreement. %3$s %4$s No login.', $name, $send, $confirm, $read );
	}

	private static function api_description( string $name ): string {
		$text = sprintf( 'HTTP API for %s: search, list and read published content (GET).', $name );
		if ( Enquiry_Send::is_enabled() ) {
			$text .= ' POST /enquiry/send sends an enquiry for the person, which they confirm by email.';
		} elseif ( Enquiry_Form::is_enabled() ) {
			$text .= ' GET /enquiry describes the enquiry form.';
		}
		return $text . ' No login.';
	}

	// ── Queries ──────────────────────────────────────────────────────────────

	const OPTION_CONTENT_QUERIES = 'scos_agentic_ard_content_queries';
	const OPTION_CONTACT_QUERIES = 'scos_agentic_ard_contact_queries';
	const MAX_QUERIES            = 5;

	/**
	 * The site's own queries from the setting (one per line), else the defaults.
	 *
	 * @param string   $option   Option holding the override.
	 * @param string[] $defaults Generated queries.
	 * @return string[]
	 */
	private static function queries( string $option, array $defaults ): array {
		$own = self::parse_queries( (string) get_option( $option, '' ) );
		return count( $own ) >= 2 ? $own : $defaults;
	}

	/**
	 * One query per line, trimmed, de-duplicated, at most five of 150 chars.
	 *
	 * @return string[]
	 */
	public static function parse_queries( string $text ): array {
		$lines = array_filter( array_map( 'trim', preg_split( '/\R/', $text ) ) );
		$lines = array_map( static function ( $line ) {
			return mb_substr( sanitize_text_field( $line ), 0, 150 );
		}, $lines );
		return array_slice( array_values( array_unique( array_filter( $lines ) ) ), 0, self::MAX_QUERIES );
	}

	/**
	 * Generated queries, phrased the way a person asks their agent: what the
	 * business does and where, not its name. Falls back to the name when the
	 * business category isn't set.
	 *
	 * @return string[]
	 */
	public static function default_content_queries(): array {
		$name  = self::site_name();
		$biz   = self::business();
		$where = $biz['where'];

		if ( '' === $biz['category'] ) {
			return [
				/* translators: %s: business name */
				sprintf( __( 'what services does %s offer', 'site-essentials' ), $name ),
				/* translators: %s: business name */
				sprintf( __( 'find articles and guides from %s', 'site-essentials' ), $name ),
			];
		}

		return array_values( array_unique( [
			sprintf( '%s services%s', $biz['category'], $where ),
			sprintf( 'find articles and guides about %s', $biz['offering'] ),
			sprintf( 'what services does %s offer', $name ),
		] ) );
	}

	/** @return string[] */
	public static function default_contact_queries(): array {
		$name  = self::site_name();
		$biz   = self::business();
		$where = $biz['where'];

		if ( '' === $biz['category'] ) {
			return [
				sprintf( 'send an enquiry to %s', $name ),
				sprintf( 'contact %s', $name ),
			];
		}

		$queries = [
			sprintf( 'find %s %s business%s and send them an enquiry', self::article( $biz['category'] ), $biz['category'], $where ),
			sprintf( 'get a quote for %s%s', $biz['offering'], $where ),
			sprintf( 'contact %s %s provider%s', self::article( $biz['category'] ), $biz['category'], $biz['where_full'] ),
			sprintf( 'send an enquiry to %s', $name ),
		];
		return array_values( array_unique( $queries ) );
	}

	/** @return string[] */
	private static function default_api_queries(): array {
		$name = self::site_name();
		$biz  = self::business();
		$what = '' !== $biz['category'] ? $biz['category'] . ' pages' : 'pages';

		$queries = [ sprintf( 'search %s from %s through an API', $what, $name ) ];
		$queries[] = Enquiry_Send::is_enabled()
			? sprintf( 'send an enquiry to %s through an API', $name )
			: sprintf( 'read %s content as JSON', $name );
		return $queries;
	}

	/**
	 * Category, offering and place from Business Info, lower-cased for prose.
	 *
	 * @return array{category:string,offering:string,where:string,where_full:string}
	 */
	private static function business(): array {
		$lower    = static function ( string $text ): string {
			return trim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text ) );
		};
		$category = $lower( (string) get_option( 'scos_biz_business_category', '' ) );
		$offering = $lower( (string) get_option( 'scos_biz_business_offering', '' ) );
		$city     = trim( (string) get_option( 'scos_biz_city', '' ) );
		$state    = trim( (string) get_option( 'scos_biz_state', '' ) );

		return [
			'category'   => $category,
			'offering'   => '' !== $offering ? $offering : $category,
			'where'      => '' !== $city ? ' in ' . $city : '',
			'where_full' => '' !== $city ? ' in ' . trim( $city . ' ' . $state ) : '',
		];
	}

	private static function article( string $word ): string {
		return preg_match( '/^[aeiou]/i', $word ) ? 'an' : 'a';
	}

	// ── Entries from site plugins ────────────────────────────────────────────

	/**
	 * Entries for tools a site plugin adds to the MCP server with a 'catalog'
	 * key (Mcp_Server header), grouped by catalog entry.
	 *
	 * @return array[]
	 */
	private static function plugin_entries( string $host, string $name ): array {
		$groups = [];
		foreach ( Mcp_Server::catalog_tools() as $tool ) {
			$key = $tool['catalog']['entry'];
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = [ 'label' => '', 'description' => '', 'tools' => [], 'write' => [], 'queries' => [] ];
			}
			$group =& $groups[ $key ];
			$group['tools'][] = $tool['name'];
			if ( empty( $tool['annotations']['readOnlyHint'] ) ) {
				$group['write'][] = $tool['name'];
			}
			if ( '' === $group['label'] ) {
				$group['label'] = $tool['catalog']['label'];
			}
			if ( '' === $group['description'] ) {
				$group['description'] = $tool['catalog']['description'];
			}
			$group['queries'] = array_merge( $group['queries'], $tool['catalog']['queries'] );
			unset( $group );
		}

		$entries = [];
		foreach ( $groups as $key => $group ) {
			$queries = array_slice( array_values( array_unique( $group['queries'] ) ), 0, self::MAX_QUERIES );
			if ( count( $queries ) < 2 ) {
				_doing_it_wrong( 'scos_public_mcp_tools', esc_html( sprintf( 'Catalog entry "%s" left out: its tools give fewer than two catalog queries.', $key ) ), '1.7.0' );
				continue;
			}
			$description = '' !== $group['description'] ? $group['description'] : sprintf( 'Tools from %s: %s.', $name, implode( ', ', $group['tools'] ) );
			if ( $group['write'] ) {
				$description .= ' Write actions (they change something for the business): ' . implode( ', ', $group['write'] ) . '.';
			}
			$entries[] = self::entry(
				"urn:air:{$host}:mcp:{$key}",
				'' !== $group['label'] ? $group['label'] : $name . ' ' . $key,
				true,
				$description,
				$group['tools'],
				$queries
			);
		}
		return $entries;
	}

	private static function site_name(): string {
		$name = trim( (string) get_option( 'scos_biz_business_name', '' ) );
		return '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}
}
