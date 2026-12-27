<?php
/**
 * Agentic — WebMCP tool definitions
 *
 * v1.0 | 2026-10-21
 * v1.1 | 2026-11-30 — purpose / intent values in the tool descriptions are the v2 keys (#170).
 * v1.2 | 2026-11-30 — Optional `type` filter (post type) on search, list and get_content;
 *                      tools cover every post type the site's search shows.
 * v1.4 | 2026-12-17 — Optional `topic` filter on search and list, offered only when the
 *                      site has topics with readable items (Content_Topics).
 * v1.3 | 2026-12-04 — Every tool has a title (MCP clients and the Claude
 *                      directory list tools by it). The JS executors ignore it.
 *
 * One source of truth for the tools exposed to browser agents. Both the
 * /mcp/ widget (WebMCP_Widget) and the native document.modelContext
 * registration (WebMCP_Native) read from here, so a tool's name, wording
 * and schema can't drift between the two.
 *
 * Every tool is a read-only wrapper over a public REST endpoint. A tool
 * exposes nothing a visitor couldn't already fetch (see #200, D8).
 *
 * Definition shape (consumed by the JS executors):
 *   name         string  1–128 chars, [A-Za-z0-9_.-]
 *   title        string  short human label, e.g. "Search the site"
 *   description  string  what the tool does and when to call it
 *   inputSchema  array   JSON Schema (type: object)
 *   base         string  REST namespace root, e.g. rest_url( 'scos/v1' )
 *   path         string  route under base; {param} is filled from input
 *   query        array   input keys passed as query-string params
 *   annotations  array   WebMCP hints, e.g. [ 'readOnlyHint' => true ]
 *
 * Other modules add tools through the scos_webmcp_tools filter.
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

defined( 'ABSPATH' ) || exit;

class WebMCP_Tools {

	/**
	 * All tool definitions, after the scos_webmcp_tools filter.
	 *
	 * @return array[]
	 */
	public static function definitions(): array {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$base = esc_url_raw( rest_url( 'scos/v1' ) );
		$ro   = [ 'readOnlyHint' => true ];

		$purpose = [
			'type'        => 'string',
			'description' => 'Optional. Filter by content type. Values: service, product, social-proof, about-brand, collection, conversion-tool, guide, answer, insight, policy, functional.',
		];
		$intent  = [
			'type'        => 'string',
			'description' => 'Optional. Filter by search intent. Values: informational, commercial, transactional, navigational.',
		];
		$labels = Content_API::post_type_labels();
		$kinds  = [];
		foreach ( $labels as $slug => $label ) {
			$kinds[] = $slug . ' (' . $label . ')';
		}
		$type = [
			'type'        => 'string',
			'enum'        => array_keys( $labels ),
			'description' => 'Optional. Limit to one kind of item: ' . implode( ', ', $kinds ) . '.',
		];

		// Topics, when the site has any with items agents can read.
		$topics = array_slice( Content_Topics::all(), 0, 40 );
		$topic  = $topics ? [
			'topic' => [
				'type'        => 'string',
				'description' => 'Optional. Limit to one topic, by its slug. Topics: ' . implode( ', ', array_column( $topics, 'slug' ) ) . '.',
			],
		] : [];
		$by     = $topics
			? 'kind of item (type), content type (purpose), search intent or topic'
			: 'kind of item (type), content type (purpose) or search intent';
		$fields = $topics ? 'purpose, intent and topics' : 'purpose and intent';

		$tools = [
			[
				'name'        => 'search_content',
				'title'       => 'Search the site',
				'description' => sprintf( "Search %s's pages, articles and other published items (%s) by keyword, optionally filtered by %s. Returns title, slug, type, excerpt, url, %s for each match.", $site, implode( ', ', $labels ), $by, $fields ),
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'query'   => [ 'type' => 'string', 'description' => 'Keyword to search for.' ],
						'type'    => $type,
						'purpose' => $purpose,
						'intent'  => $intent,
					] + $topic,
					'required'   => [ 'query' ],
				],
				'base'        => $base,
				'path'        => '/search',
				'query'       => [ 'query', 'type', 'purpose', 'intent', 'topic' ],
				'annotations' => $ro,
			],
			[
				'name'        => 'list_content',
				'title'       => 'List published content',
				'description' => sprintf( 'List published content on %s (newest first, up to 100), optionally filtered by %s. Use this to see what exists before drilling into one item.', $site, $by ),
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'type'    => $type,
						'purpose' => $purpose,
						'intent'  => $intent,
					] + $topic,
				],
				'base'        => $base,
				'path'        => '/list',
				'query'       => [ 'type', 'purpose', 'intent', 'topic' ],
				'annotations' => $ro,
			],
			[
				'name'        => 'get_content',
				'title'       => 'Read one page or article',
				'description' => sprintf( 'Get the full text of one %s item (page, article, product, …) by its slug. Use search_content or list_content first to find the slug, and pass its type too when you have it. The record carries the page\'s short answer as tldr when it has one.', $site ),
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'slug' => [ 'type' => 'string', 'description' => 'The URL slug of the item.' ],
						'type' => $type,
					],
					'required'   => [ 'slug' ],
				],
				'base'        => $base,
				'path'        => '/content/{slug}',
				'query'       => [ 'type' ],
				'annotations' => $ro,
			],
			[
				'name'        => 'get_site_info',
				'title'       => 'Get business details',
				'description' => sprintf( 'Get context about %s: what the business does, where it is, how to contact it and its services, with links. Call this first to understand the site.', $site ),
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'base'        => $base,
				'path'        => '/site-info',
				'query'       => [],
				'annotations' => $ro,
			],
		];

		/**
		 * Filter: scos_webmcp_tools
		 *
		 * @param array[] $tools Tool definitions (shape in the file header).
		 */
		return (array) apply_filters( 'scos_webmcp_tools', $tools );
	}
}
