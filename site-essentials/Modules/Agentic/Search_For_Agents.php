<?php
/**
 * Agentic — Search for Agents (/.well-known/search)
 *
 * v1.0 | 2026-12-03
 * v1.1 | 2026-12-17 — Each result names its topics.
 *
 * GET /.well-known/search?q={query} answers with Markdown search results, so
 * an agent can search the whole site in one request instead of crawling it.
 * The convention comes from Cloudflare's "Search for Agents"
 * (developers.cloudflare.com/ai-search/how-to/search-for-agents/), which
 * isitagentready.com checks. Cloudflare serves it from its own AI Search
 * index; here it is served by the site, from Content_Search, the same search
 * as GET /wp-json/scos/v1/search and the MCP search_content tool.
 *
 * The contract:
 *   - text/markdown body starting "# Search results for: "<query>"".
 *   - q (required), limit (optional, 1–50, default 10).
 *   - No q: 400 with a short Markdown usage note, never an HTML page.
 *   - Advertised by four <meta name="agent:…"> tags in every HTML page's head,
 *     and an agent: block in the front matter of Markdown responses.
 *
 * Not sent: Accept-Query. That header says the endpoint takes the HTTP QUERY
 * method, which this one does not; the scanner accepts text/markdown instead.
 *
 * On by default (scos_agentic_search_enabled, Agentic settings). It reads only
 * what the site's own ?s= search already shows visitors.
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

defined( 'ABSPATH' ) || exit;

class Search_For_Agents {

	const OPTION        = 'scos_agentic_search_enabled';
	const PATH          = 'search';
	const DEFAULT_LIMIT = 10;

	// ── Boot ─────────────────────────────────────────────────────────────────

	public static function init(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		add_filter( 'scos_well_known_response', [ __CLASS__, 'maybe_serve' ], 10, 2 );
		add_action( 'wp_head', [ __CLASS__, 'output_meta_tags' ], 2 );
	}

	/** On unless turned off in Agentic settings. */
	public static function is_enabled(): bool {
		return (bool) get_option( self::OPTION, 1 );
	}

	/** The endpoint with its literal {query} placeholder, as advertised. */
	public static function get_url_template(): string {
		return home_url( '/.well-known/' . self::PATH ) . '?q={query}';
	}

	// ── Endpoint ─────────────────────────────────────────────────────────────

	/**
	 * @param  array|null $response Response from an earlier handler, if any.
	 * @param  string     $path     Requested path minus the /.well-known/ prefix.
	 * @return array|null
	 */
	public static function maybe_serve( $response, string $path ) {
		if ( self::PATH !== $path ) {
			return $response;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public read-only GET.
		$query = Content_Search::clean_query( sanitize_text_field( wp_unslash( (string) ( $_GET['q'] ?? $_GET['query'] ?? '' ) ) ) );
		$limit = isset( $_GET['limit'] ) ? absint( $_GET['limit'] ) : self::DEFAULT_LIMIT;
		// phpcs:enable

		$headers = [
			'Access-Control-Allow-Origin' => '*',
			// Short: new pages should show up soon. Overrides the router's 1 h.
			'Cache-Control'               => 'public, max-age=300',
		];

		if ( '' === $query ) {
			return [
				'status'  => 400,
				'content' => self::usage(),
				'type'    => 'text/markdown',
				'headers' => $headers,
				'cache'   => false,
			];
		}

		return [
			'content' => self::render( $query, Content_Search::search_scored( $query, [ 'limit' => $limit ] ) ),
			'type'    => 'text/markdown',
			'headers' => $headers,
			// One cache entry per query string would only fill the page cache.
			'cache'   => false,
		];
	}

	/**
	 * The results as Markdown.
	 *
	 * @param string $query   Search text.
	 * @param array  $results [ [ 'post' => WP_Post, 'score' => float ], ... ] best first.
	 * @return string
	 */
	private static function render( string $query, array $results ): string {
		$md  = '# Search results for: "' . self::inline( $query ) . "\"\n\n";
		$md .= self::site_line() . "\n\n";

		if ( ! $results ) {
			$md .= "No published pages matched. Try fewer or different words.\n\n";
			$md .= 'Everything this site publishes, by type: ' . rest_url( Content_API::NAMESPACE . '/list' ) . "\n";
			return $md;
		}

		$md .= sprintf(
			"%d %s, best match first. Relevance is relative to the top result (1.00).\n",
			count( $results ),
			1 === count( $results ) ? 'result' : 'results'
		);

		$labels = Content_API::post_type_labels();
		$top    = max( 0.0001, (float) $results[0]['score'] );

		foreach ( $results as $i => $result ) {
			$item = Content_Search::format( $result['post'], $query );

			$meta = [ 'Type: ' . self::singular( $item['type'], $labels ) ];
			if ( '' !== $item['purpose'] ) {
				$meta[] = 'Purpose: ' . $item['purpose'];
			}
			if ( ! empty( $item['topics'] ) ) {
				$meta[] = 'Topics: ' . self::inline( implode( ', ', array_column( $item['topics'], 'name' ) ) );
			}
			$meta[] = 'Relevance: ' . number_format( min( 1, $result['score'] / $top ), 2 );

			$md .= "\n## " . ( $i + 1 ) . '. [' . self::inline( $item['title'] ) . '](' . $item['url'] . ")\n\n";
			$md .= implode( ' · ', $meta ) . "\n\n";
			if ( '' !== $item['excerpt'] ) {
				$md .= self::inline( $item['excerpt'] ) . "\n";
			}
			if ( '' !== $item['snippet'] && $item['snippet'] !== $item['excerpt'] ) {
				$md .= "\n> " . self::inline( $item['snippet'] ) . "\n";
			}
		}

		$md .= "\n---\n\n" . self::full_text_hint() . "\n";
		return $md;
	}

	/** Markdown usage note for a request without q. */
	private static function usage(): string {
		$md  = "# Search for agents\n\n";
		$md .= self::site_line() . "\n\n";
		$md .= 'Search this site instead of crawling it: `GET ' . self::get_url_template() . "`\n\n";
		$md .= "- `q` (required): your search words, URL-encoded.\n";
		$md .= "- `limit` (optional): most results to return, 1-50, default " . self::DEFAULT_LIMIT . ".\n\n";
		$md .= "Results come back as Markdown, best match first, each with its URL.\n";
		return $md;
	}

	private static function site_line(): string {
		$name = self::inline( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
		return 'Site: ' . ( '' !== $name ? $name . ' — ' : '' ) . home_url( '/' );
	}

	private static function full_text_hint(): string {
		if ( get_option( 'scos_agentic_markdown_enabled' ) ) {
			return 'Full text of a result: request its URL with the header `Accept: text/markdown` (or add `?format=md`).';
		}
		return 'Full text of a result: ' . rest_url( Content_API::NAMESPACE . '/content/' ) . '{slug}';
	}

	// ── Advertising ──────────────────────────────────────────────────────────

	/**
	 * The four agent:* entries, shared by the head tags and the front matter.
	 *
	 * @return array<string,string>
	 */
	public static function advert(): array {
		$entries = [
			'instructions' => 'Search this site with the endpoint below instead of crawling its pages. Replace {query} with your URL-encoded search words. Results are returned in Markdown.',
			'endpoint'     => self::get_url_template(),
			'method'       => 'GET',
		];
		$doc = self::documentation_url();
		if ( '' !== $doc ) {
			$entries['documentation'] = $doc;
		}
		return $entries;
	}

	/**
	 * Human-readable agent instructions: the /mcp/ page, else llms.txt.
	 * '' when the site has neither.
	 */
	private static function documentation_url(): string {
		$page_id = absint( get_option( 'scos_agentic_webmcp_page_id', 0 ) );
		if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
			return (string) get_permalink( $page_id );
		}
		$llms = get_option( 'scos_llms_txt', [] );
		if ( is_array( $llms ) && ! empty( $llms['enabled'] ) ) {
			return home_url( '/llms.txt' );
		}
		return '';
	}

	public static function output_meta_tags(): void {
		foreach ( self::advert() as $name => $content ) {
			printf( '<meta name="agent:%s" content="%s">' . "\n", esc_attr( $name ), esc_attr( $content ) );
		}
	}

	/**
	 * The agent: block for Markdown front matter (no --- delimiters), or ''
	 * when the endpoint is off.
	 */
	public static function frontmatter(): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$yaml = "agent:\n";
		foreach ( self::advert() as $key => $value ) {
			$yaml .= '  ' . $key . ': "' . str_replace( [ '\\', '"' ], [ '\\\\', '\\"' ], $value ) . "\"\n";
		}
		return rtrim( $yaml, "\n" );
	}

	// ── Text ─────────────────────────────────────────────────────────────────

	/** One line, with characters that would break Markdown links escaped. */
	private static function inline( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return str_replace( [ '[', ']' ], [ '\\[', '\\]' ], $text );
	}

	/**
	 * @param string               $type   Post type.
	 * @param array<string,string> $labels Plural labels by type.
	 */
	private static function singular( string $type, array $labels ): string {
		$object = get_post_type_object( $type );
		if ( $object && ! empty( $object->labels->singular_name ) ) {
			return wp_specialchars_decode( (string) $object->labels->singular_name, ENT_QUOTES );
		}
		return $labels[ $type ] ?? $type;
	}
}
