<?php
/**
 * Agentic Module
 *
 * v1.4 | 2026-10-22
 * v1.5 | 2026-10-25 — Agent_Notices shortcodes (privacy note, enquiry hint).
 * v1.6 | 2026-11-24 — Lead table and pull feed for CRMs (Lead_Store, Leads_API,
 *                      scos/list-leads, wp scos leads) (#269).
 * v1.7 | 2026-11-25 — Agent_Guide shortcodes: the rest of the /mcp/ page from
 *                      live settings, so one page works on any site (#272).
 * v1.8 | 2026-11-30 — Public MCP call log + wp scos agent-calls (#322).
 * v1.10 | 2026-12-04 — ARD catalog by capability (content, contact, plugin
 *                       entries); every MCP tool has a title and hints in the card.
 *
 * Handles AI agent discovery and content accessibility for client sites.
 *
 * Content access:
 *   - Markdown content negotiation (Accept: text/markdown), plus the
 *     .htaccess rule that keeps LiteSpeed from answering it with cached HTML
 *   - scos/v1 REST content API (search, list, content/{slug}, site-info, health)
 *   - WebMCP widget (conditionally loaded on the /mcp/ page)
 *   - Native WebMCP: the same tools via document.modelContext on every page
 *   - Enquiry handoff: an agent builds a link that opens the site's own
 *     form pre-filled, for the person to check and send (opt-in, #200 D17)
 *   - Leads: one row per lead from the forms, links and agents, which a CRM
 *     pulls (GET /scos/v1/leads). The site never pushes to a CRM (#269)
 *
 * Discovery layer — how an agent finds the above without being told:
 *   - RFC 8288 Link headers (llms.txt, /mcp/, api-catalog)
 *   - OpenAPI 3.1 description of scos/v1
 *   - RFC 9727 API Catalog at /.well-known/api-catalog
 *   - Agent Skills index at /.well-known/agent-skills/index.json
 *   - MCP Server Card at /.well-known/mcp/server-card.json
 *   - Search for Agents at /.well-known/search?q= (on unless turned off)
 *   - Experimental, opt-in: ARD catalog (ard.json + ai-catalog.json) and
 *     Personal Agent Protocol manifest (poppy.json)
 *
 * The discovery chain is deliberately layered: Link headers point at the
 * catalog, the catalog points at the OpenAPI document, and the skills index
 * carries the procedural knowledge that neither of those can express.
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 * @since      1.0.0
 */

namespace SiteEssentials\Modules\Agentic;

use SiteEssentials\Core\Module_Interface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Agentic_Module implements Module_Interface {

	// ── Module_Interface metadata ─────────────────────────────────────────────

	public static function get_id(): string {
		return 'agentic';
	}

	public static function get_name(): string {
		return __( 'Agentic', 'site-essentials' );
	}

	public static function get_description(): string {
		return __( 'AI agent discovery and content accessibility — plain-text rendering, discovery signals, and capability exposure.', 'site-essentials' );
	}

	public static function get_tier(): string {
		return 'basic';
	}

	public static function get_dependencies(): array {
		return [];
	}

	public static function get_version(): string {
		return '1.10';
	}

	// ── Lifecycle ─────────────────────────────────────────────────────────────

	public function init(): void {
		if ( ! defined( 'SCOS_AGENTIC_ACTIVE' ) ) {
			define( 'SCOS_AGENTIC_ACTIVE', true );
		}

		Markdown_Renderer::init();
		Markdown_Cache_Rule::init();
		Content_API::init();
		Content_Topics::init();
		OpenAPI_Spec::init();
		WebMCP_Widget::init();
		WebMCP_Native::init();
		Enquiry_Form::init();
		Enquiry_Send::init();
		Enquiry_API::init();
		Mcp_Server::init();
		Enquiry_Prefill::init();
		Agent_Notices::init();
		Agent_Guide::init();
		Lead_Store::init();
		Leads_API::init();

		add_action( 'wp_abilities_api_categories_init', [ __CLASS__, 'register_ability_category' ] );
		if ( \SiteEssentials\Core\Abilities\Ability_Support::is_abilities_api_available() ) {
			require_once __DIR__ . '/Abilities/List_Leads/List_Leads.php';
		}

		// Discovery layer — the router must init before its consumers register.
		Well_Known_Router::init();
		Api_Catalog::init();
		Agent_Skills::init();
		Mcp_Server_Card::init();
		Search_For_Agents::init();

		// Experimental draft specs — each is off unless its own option is on.
		Ard_Catalog::init();
		Poppy_Manifest::init();

		add_action( 'send_headers', [ __CLASS__, 'send_link_headers' ] );

		self::register_cli_commands();
	}

	public static function register_ability_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category( 'scos-agentic', [
			'label'       => __( 'SCOS: Agentic', 'site-essentials' ),
			'description' => __( 'Leads and enquiries the site has received from its forms and from AI agents.', 'site-essentials' ),
		] );
	}

	private static function register_cli_commands(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		\WP_CLI::add_command(
			'scos markdown-cache-rule',
			CLI\Markdown_Cache_Rule_Command::class,
			[
				'shortdesc' => 'Check or sync the .htaccess rule that lets Markdown requests skip the page cache.',
			]
		);

		\WP_CLI::add_command(
			'scos agent-calls',
			CLI\Agent_Calls_Command::class,
			[
				'shortdesc' => 'What assistants did on the public MCP server, and which sessions ended in an enquiry.',
			]
		);

		\WP_CLI::add_command(
			'scos leads',
			CLI\Leads_Command::class,
			[
				'shortdesc' => 'List, export or prune the leads a CRM collects from this site.',
			]
		);
	}

	/**
	 * Emit RFC 8288 Link headers advertising the discovery resources.
	 *
	 * These are the entry point to the whole discovery chain — an agent that
	 * fetches any page gets pointed at everything else without having to guess
	 * at well-known paths.
	 *
	 * Relations used:
	 *   describedby  llms.txt          machine-readable site description
	 *   api-catalog  api-catalog       RFC 9727 catalog, leads to the OpenAPI doc
	 *   service-doc  /mcp/             human-readable connection instructions
	 *
	 * Each is only advertised when the resource actually exists. Linking to a
	 * 404 is worse than omitting the relation, because it costs the agent a
	 * request to discover the link was wrong.
	 */
	public static function send_link_headers(): void {
		$links = [];

		$llms = get_option( 'scos_llms_txt', [] );
		if ( ! empty( $llms['enabled'] ) ) {
			$links[] = '<' . esc_url( home_url( '/llms.txt' ) ) . '>; rel="describedby"';
		}

		// Always present — the catalog is served unconditionally by Api_Catalog.
		$links[] = '<' . esc_url( Api_Catalog::get_url() ) . '>; rel="api-catalog"';

		$mcp_page_id = absint( get_option( 'scos_agentic_webmcp_page_id', 0 ) );
		if ( $mcp_page_id > 0 ) {
			$mcp_url = get_permalink( $mcp_page_id );
			if ( $mcp_url ) {
				$links[] = '<' . esc_url( $mcp_url ) . '>; rel="service-doc"';
			}
		}

		foreach ( $links as $link ) {
			header( 'Link: ' . $link, false );
		}
	}

	// ── Admin ─────────────────────────────────────────────────────────────────

	public function render_settings(): void {
		$enabled        = (bool) get_option( 'scos_agentic_markdown_enabled', false );
		$webmcp_enabled = (bool) get_option( 'scos_agentic_webmcp_enabled', false );
		$webmcp_page_id = absint( get_option( 'scos_agentic_webmcp_page_id', 0 ) );
		include __DIR__ . '/views/settings.php';
	}
}
