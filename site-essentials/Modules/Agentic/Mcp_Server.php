<?php
/**
 * Agentic — remote MCP server (Streamable HTTP, no login)
 *
 * v1.0 | 2026-10-25
 * v1.1 | 2026-11-25 — Instructions and send_enquiry match the delivery mode (#267).
 * v1.2 | 2026-11-30 — Every request is logged (Agent_Call_Log, #322). initialize
 *                      returns an Mcp-Session-Id; prepare_enquiry_link carries
 *                      the session so a submitted form is attributed to it.
 * v1.3 | 2026-11-30 — Site plugins can add tools (scos_public_mcp_tools) and
 *                      instructions (scos_public_mcp_instructions). A tool that
 *                      throws returns an error result, never a fatal.
 * v1.4 | 2026-12-04 — Every tool has a title (one from its name when a plugin
 *                      leaves it out). Added tools can carry a 'catalog' key,
 *                      read by Ard_Catalog (catalog_tools()).
 * v1.5 | 2026-12-10 — get_content: a page whose text couldn't be read is an
 *                      error result, not an empty success.
 * v1.6 | 2027-01-02 — A request on a protocol version we don't support gets a
 *                      400, so newer clients fall back to initialize (#417).
 *
 * WHAT THIS IS FOR
 * ----------------
 * A chat assistant can't call the REST API on its own: it only opens pages it
 * has seen, and can't POST. Added as a connector (Claude, ChatGPT developer
 * mode, Cursor, any MCP client), this endpoint gives it the site's tools
 * directly, including sending an enquiry from inside the conversation (#229).
 *
 *   POST /wp-json/scos/v1/mcp    JSON-RPC 2.0, one message or a batch
 *   GET                          405 (no server-initiated stream)
 *
 * No stream: every response is plain JSON, which the Streamable HTTP
 * transport allows. initialize returns an Mcp-Session-Id, used only to group
 * calls in the log: an unknown or missing one is never refused. An
 * MCP-Protocol-Version we don't support is refused with 400, except on
 * initialize, which negotiates the version. Methods: initialize, ping,
 * tools/list, tools/call, resources/list, prompts/list; notifications get 202.
 *
 * TOOLS
 * -----
 * The read tools are WebMCP_Tools' definitions, so their names, wording and
 * schemas match the browser tools; each runs its public REST route
 * internally. With the enquiry handoff on, three more: get_enquiry_form,
 * prepare_enquiry_link and, when Enquiry_Send is on, send_enquiry. That one
 * still needs the person to confirm by email (D19), so a connector can't send
 * in anyone's name. In deliver_first mode the business gets it first, marked
 * unverified until the person confirms.
 *
 * Nothing here exposes more than the public REST API already does.
 *
 * EXTENDING (from a site's own plugin, never in SCOS)
 * ---------------------------------------------------
 *   add_filter( 'scos_public_mcp_tools', function ( $tools, $core_names ) {
 *       $tools[] = [
 *           'name'        => 'check_service_area',             // [A-Za-z0-9_.-], not a core name
 *           'title'       => 'Check the service area',
 *           'description' => 'Whether we service a suburb or postcode.',
 *           'inputSchema' => [ 'type' => 'object', 'properties' => [ 'postcode' => [ 'type' => 'string' ] ], 'required' => [ 'postcode' ] ],
 *           'annotations' => [ 'readOnlyHint' => true ],             // false for anything that writes
 *           'run'         => function ( array $args ) { return [ 'serviced' => true ]; }, // array or WP_Error
 *           // Optional: list the tool in the ARD catalog (Ard_Catalog). Tools with
 *           // the same 'entry' share one catalog entry; it needs 2-5 queries in all.
 *           'catalog'     => [
 *               'entry'       => 'service-area',                   // [a-z0-9-], not content/contact/api
 *               'label'       => 'Check the service area',         // entry display name
 *               'description' => '',                               // optional; write tools are named for you
 *               'queries'     => [ 'does a mobile car detailer come to my suburb in Brisbane', '...' ],
 *           ],
 *       ];
 *       return $tools;
 *   }, 10, 2 );
 *
 *   add_filter( 'scos_public_mcp_instructions', function ( $text ) {
 *       return $text . ' Call check_service_area before drafting an enquiry.';
 *   } );
 *
 * Added tools can't replace or remove core ones. Anything a tool returns is
 * public: same rule as the REST API. Extra enquiry questions are a separate
 * hook (scos_enquiry_extra_fields, Enquiry_Form).
 *
 * Settings:
 *   scos_agentic_mcp_enabled  on/off (off by default)
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

defined( 'ABSPATH' ) || exit;

class Mcp_Server {

	const OPTION_ENABLED = 'scos_agentic_mcp_enabled';
	const ROUTE          = '/mcp';
	const VERSIONS       = [ '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' ];

	/** JSON-RPC error codes. */
	const PARSE_ERROR      = -32700;
	const INVALID_REQUEST  = -32600;
	const METHOD_NOT_FOUND = -32601;
	const INVALID_PARAMS   = -32602;

	// ── Boot ─────────────────────────────────────────────────────────────────

	public static function init(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
		add_filter( 'rest_pre_serve_request', [ __CLASS__, 'serve_empty' ], 10, 4 );
		Agent_Call_Log::init();
	}

	public static function is_enabled(): bool {
		return (bool) get_option( self::OPTION_ENABLED, false );
	}

	public static function get_url(): string {
		return rest_url( Content_API::NAMESPACE . self::ROUTE );
	}

	public static function register_routes(): void {
		register_rest_route( Content_API::NAMESPACE, self::ROUTE, [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ __CLASS__, 'handle_post' ],
				'permission_callback' => '__return_true', // Public, like the REST routes it wraps.
			],
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ __CLASS__, 'handle_get' ],
				'permission_callback' => '__return_true',
			],
		] );
	}

	/** No server-initiated stream: GET is not allowed (Streamable HTTP). */
	public static function handle_get(): \WP_REST_Response {
		$response = new \WP_REST_Response( [ 'error' => 'Use POST with JSON-RPC. This server does not open an event stream.' ], 405 );
		$response->header( 'Allow', 'POST' );
		return $response;
	}

	// ── Transport ────────────────────────────────────────────────────────────

	public static function handle_post( \WP_REST_Request $request ): \WP_REST_Response {
		// Browsers on other sites can't drive this server (DNS rebinding guard).
		$origin = (string) $request->get_header( 'origin' );
		if ( '' !== $origin && wp_parse_url( $origin, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return self::json( self::error( null, self::INVALID_REQUEST, 'Origin not allowed.' ), 403 );
		}

		$body = json_decode( (string) $request->get_body(), true );
		if ( null === $body ) {
			return self::json( self::error( null, self::PARSE_ERROR, 'Parse error: the body must be JSON-RPC 2.0.' ), 400 );
		}

		$batch    = is_array( $body ) && array_is_list( $body );
		$messages = $batch ? $body : [ $body ];
		$replies  = [];
		$session  = Agent_Call_Log::open_session( (string) $request->get_header( 'mcp-session-id' ), $messages );

		$refusal = self::version_refusal( (string) $request->get_header( 'mcp-protocol-version' ), $messages );
		if ( null !== $refusal ) {
			foreach ( $messages as $message ) {
				if ( is_array( $message ) && isset( $message['method'], $message['id'] ) ) {
					Agent_Call_Log::record( $message, $refusal ); // Shows which clients try a newer version.
				}
			}
			return self::json( $refusal, 400 );
		}

		foreach ( $messages as $message ) {
			$reply = self::dispatch( $message );
			if ( is_array( $message ) && isset( $message['method'] ) ) {
				Agent_Call_Log::record( $message, $reply );
			}
			if ( null !== $reply ) {
				$replies[] = $reply;
			}
		}

		if ( ! $replies ) {
			return self::empty_response(); // Notifications and responses only.
		}

		$response = self::json( $batch ? $replies : $replies[0] );
		if ( $session['issued'] ) {
			$response->header( 'Mcp-Session-Id', $session['id'] );
		}
		return $response;
	}

	/**
	 * The error for a request on a protocol version we don't support, or null.
	 *
	 * A newer client falls back to initialize on a 400 whose body isn't one of
	 * its own protocol's errors, so this stays a plain INVALID_REQUEST: don't
	 * change it to UnsupportedProtocolVersionError until we support a version
	 * that has it. No header means an older client, which is accepted.
	 *
	 * @param string $version  The MCP-Protocol-Version header, or ''.
	 * @param array  $messages Decoded JSON-RPC messages.
	 * @return array|null
	 */
	private static function version_refusal( string $version, array $messages ): ?array {
		$version = trim( $version );
		if ( '' === $version || in_array( $version, self::VERSIONS, true ) ) {
			return null;
		}
		foreach ( $messages as $message ) {
			if ( is_array( $message ) && 'initialize' === ( $message['method'] ?? '' ) ) {
				return null; // initialize() negotiates the version.
			}
		}
		return self::error( null, self::INVALID_REQUEST, 'This MCP-Protocol-Version is not supported. Start with initialize. Supported: ' . implode( ', ', self::VERSIONS ) . '.' );
	}

	/**
	 * Answer one JSON-RPC message, or null for a notification.
	 *
	 * @param mixed $message Decoded message.
	 * @return array|null
	 */
	private static function dispatch( $message ): ?array {
		if ( ! is_array( $message ) || ( $message['jsonrpc'] ?? '' ) !== '2.0' || ! isset( $message['method'] ) ) {
			// A client's response to us (we never send requests) or junk.
			return isset( $message['id'] ) && ! isset( $message['result'] ) && ! isset( $message['error'] )
				? self::error( $message['id'], self::INVALID_REQUEST, 'Invalid JSON-RPC request.' )
				: null;
		}

		$id     = $message['id'] ?? null;
		$params = is_array( $message['params'] ?? null ) ? $message['params'] : [];

		if ( ! array_key_exists( 'id', $message ) ) {
			return null; // Notification, e.g. notifications/initialized.
		}

		switch ( (string) $message['method'] ) {
			case 'initialize':
				return self::result( $id, self::initialize( $params ) );
			case 'ping':
				return self::result( $id, new \stdClass() );
			case 'tools/list':
				return self::result( $id, [ 'tools' => self::tool_list() ] );
			case 'tools/call':
				return self::call_tool( $id, $params );
			case 'resources/list':
				return self::result( $id, [ 'resources' => [] ] );
			case 'resources/templates/list':
				return self::result( $id, [ 'resourceTemplates' => [] ] );
			case 'prompts/list':
				return self::result( $id, [ 'prompts' => [] ] );
			default:
				return self::error( $id, self::METHOD_NOT_FOUND, 'Method not found: ' . sanitize_text_field( (string) $message['method'] ) );
		}
	}

	// ── Methods ──────────────────────────────────────────────────────────────

	private static function initialize( array $params ): array {
		$asked   = (string) ( $params['protocolVersion'] ?? '' );
		$version = in_array( $asked, self::VERSIONS, true ) ? $asked : self::VERSIONS[0];
		$site    = self::site_name();

		return [
			'protocolVersion' => $version,
			'capabilities'    => [ 'tools' => [ 'listChanged' => false ] ],
			'serverInfo'      => [
				'name'    => sanitize_title( $site ) . '-website',
				'title'   => $site,
				'version' => Agentic_Module::get_version(),
			],
			'instructions'    => self::instructions(),
		];
	}

	private static function instructions(): string {
		$site  = self::site_name();
		$lines = [
			sprintf( 'Tools for the %s website. Call get_site_info first to learn who the business is and what it offers. All tools return published content only.', $site ),
		];
		if ( Enquiry_Send::delivers_first() ) {
			$lines[] = 'To contact the business for the person you are helping: read the form with get_enquiry_form, draft the enquiry with them, show them exactly what you will send, and only after they agree call send_enquiry. Their email address is required. It reaches the business straight away, marked unconfirmed, and we email the person a link to confirm it came from them, so tell them to check their inbox and give them the reference. Never tick newsletter or consent boxes for them.';
		} elseif ( Enquiry_Send::is_enabled() ) {
			$lines[] = 'To contact the business for the person you are helping: read the form with get_enquiry_form, draft the enquiry with them, show them exactly what you will send, and only after they agree call send_enquiry. Their email address is required. Nothing reaches the business until they confirm from the email we send them, so tell them to check their inbox. Never tick newsletter or consent boxes for them.';
		} elseif ( Enquiry_Form::is_enabled() ) {
			$lines[] = 'To contact the business: read the form with get_enquiry_form, draft the enquiry with the person, then call prepare_enquiry_link and give them the link. It opens the business\'s form filled in, and they press Send.';
		}
		/**
		 * Filter: scos_public_mcp_instructions — what the server tells a client on initialize.
		 *
		 * @param string   $text  The instructions.
		 * @param string[] $lines The sentences they were built from.
		 */
		return (string) apply_filters( 'scos_public_mcp_instructions', implode( ' ', $lines ), $lines );
	}

	/**
	 * Every tool this server offers, as MCP tool definitions.
	 *
	 * @return array[]
	 */
	public static function tool_list(): array {
		$tools = [];
		foreach ( self::tools() as $tool ) {
			$tools[] = array_filter( [
				'name'        => $tool['name'],
				'title'       => $tool['title'] ?? null,
				'description' => $tool['description'],
				'inputSchema' => $tool['inputSchema'],
				'annotations' => $tool['annotations'] ?? null,
			], static function ( $value ) {
				return null !== $value;
			} );
		}
		return $tools;
	}

	/**
	 * Core tools plus any a site plugin adds (scos_public_mcp_tools).
	 *
	 * @return array[] name, description, inputSchema, annotations, run (callable taking args).
	 */
	private static function tools(): array {
		$tools = self::core_tools();
		$names = array_flip( array_column( $tools, 'name' ) );

		/**
		 * Filter: scos_public_mcp_tools — tools a site adds to its public MCP server.
		 *
		 * @param array[]  $tools      Tools to add (shape in the file header). Start empty.
		 * @param string[] $core_names Names already taken.
		 */
		$extra = apply_filters( 'scos_public_mcp_tools', [], array_keys( $names ) );

		foreach ( (array) $extra as $tool ) {
			if ( ! is_array( $tool ) ) {
				continue;
			}
			$name   = (string) ( $tool['name'] ?? '' );
			$schema = $tool['inputSchema'] ?? [ 'type' => 'object', 'properties' => new \stdClass() ];
			if ( ! preg_match( '/^[A-Za-z0-9_.-]{1,64}$/', $name ) || isset( $names[ $name ] )
				|| ! is_callable( $tool['run'] ?? null ) || '' === trim( (string) ( $tool['description'] ?? '' ) )
				|| ! is_array( $schema ) || 'object' !== ( $schema['type'] ?? '' ) ) {
				_doing_it_wrong( 'scos_public_mcp_tools', esc_html( sprintf( 'MCP tool "%s" skipped: it needs a unique name, a description, an object inputSchema and a callable run.', $name ) ), '1.8' );
				continue;
			}
			if ( isset( $schema['properties'] ) && [] === $schema['properties'] ) {
				$schema['properties'] = new \stdClass(); // {} in JSON, not [].
			}
			$tools[]        = [
				'name'        => $name,
				'title'       => isset( $tool['title'] ) ? sanitize_text_field( (string) $tool['title'] ) : ucfirst( str_replace( [ '_', '-', '.' ], ' ', $name ) ),
				'description' => (string) $tool['description'],
				'inputSchema' => $schema,
				'annotations' => array_merge( [ 'openWorldHint' => false ], (array) ( $tool['annotations'] ?? [] ) ),
				'run'         => $tool['run'],
				'catalog'     => self::catalog_key( $name, $tool['catalog'] ?? null ),
			];
			$names[ $name ] = true;
		}

		return $tools;
	}

	/** Catalog entry keys SCOS uses itself. */
	const RESERVED_ENTRIES = [ 'content', 'contact', 'api', 'catalog' ];

	/**
	 * A plugin tool's 'catalog' key, cleaned, or null.
	 *
	 * @param string $name    Tool name, for the notice.
	 * @param mixed  $catalog As given.
	 * @return array|null entry, label, description, queries.
	 */
	private static function catalog_key( string $name, $catalog ): ?array {
		if ( ! is_array( $catalog ) ) {
			return null;
		}
		$entry = sanitize_title( (string) ( $catalog['entry'] ?? '' ) );
		if ( '' === $entry || in_array( $entry, self::RESERVED_ENTRIES, true ) ) {
			_doing_it_wrong( 'scos_public_mcp_tools', esc_html( sprintf( 'MCP tool "%s": catalog entry must be set and not one of %s.', $name, implode( ', ', self::RESERVED_ENTRIES ) ) ), '1.7.0' );
			return null;
		}
		return [
			'entry'       => $entry,
			'label'       => sanitize_text_field( (string) ( $catalog['label'] ?? '' ) ),
			'description' => sanitize_text_field( (string) ( $catalog['description'] ?? '' ) ),
			'queries'     => Ard_Catalog::parse_queries( implode( "\n", array_map( 'strval', (array) ( $catalog['queries'] ?? [] ) ) ) ),
		];
	}

	/**
	 * Tools a site plugin added with a 'catalog' key, for Ard_Catalog.
	 *
	 * @return array[] name, annotations, catalog.
	 */
	public static function catalog_tools(): array {
		$out = [];
		foreach ( self::tools() as $tool ) {
			if ( ! empty( $tool['catalog'] ) ) {
				$out[] = [
					'name'        => $tool['name'],
					'annotations' => (array) ( $tool['annotations'] ?? [] ),
					'catalog'     => $tool['catalog'],
				];
			}
		}
		return $out;
	}

	/**
	 * The tools SCOS itself offers.
	 *
	 * @return array[]
	 */
	private static function core_tools(): array {
		$tools = [];

		foreach ( WebMCP_Tools::definitions() as $def ) {
			$def['annotations'] = array_merge( [ 'openWorldHint' => false ], (array) ( $def['annotations'] ?? [] ) );
			$def['run']         = static function ( array $args ) use ( $def ) {
				$path = $def['path'];
				foreach ( $args as $key => $value ) {
					if ( is_scalar( $value ) ) {
						$path = str_replace( '{' . $key . '}', rawurlencode( (string) $value ), $path );
					}
				}
				if ( preg_match( '/\{[a-z_]+\}/', $path ) ) {
					return new \WP_Error( 'missing_argument', 'A required argument is missing.' );
				}
				$query = array_intersect_key( $args, array_flip( (array) $def['query'] ) );
				$data = self::rest( 'GET', '/' . Content_API::NAMESPACE . $path, $query );

				// A page whose text couldn't be read is a failed call, not an empty page.
				if ( is_array( $data ) && false === ( $data['content_available'] ?? null ) ) {
					return new \WP_Error(
						'content_unavailable',
						sprintf(
							'%1$s has text, but it could not be read just now. Fetch %2$s for it, or call this again in a few minutes. Do not treat the page as empty.',
							(string) ( $data['title'] ?? 'This page' ),
							add_query_arg( 'format', 'md', (string) ( $data['url'] ?? home_url( '/' ) ) )
						)
					);
				}
				return $data;
			};
			$tools[] = $def;
		}

		if ( ! Enquiry_Form::is_enabled() ) {
			return $tools;
		}

		$site   = self::site_name();
		$fields = [
			'type'                 => 'object',
			'description'          => 'Field name => value, using the names from get_enquiry_form. A list of values for multiple-choice fields, matching the listed options.',
			'additionalProperties' => [
				'oneOf' => [
					[ 'type' => 'string' ],
					[ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
				],
			],
		];

		$tools[] = [
			'name'        => 'get_enquiry_form',
			'title'       => 'Read the enquiry form',
			'description' => sprintf( 'The fields of the %s enquiry form: name, type, whether required, and the options for multiple-choice fields. Read this before drafting an enquiry.', $site ),
			'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass() ],
			'annotations' => [ 'readOnlyHint' => true, 'openWorldHint' => false ],
			'run'         => static function () {
				return self::rest( 'GET', '/' . Content_API::NAMESPACE . '/enquiry' );
			},
		];

		$tools[] = [
			'name'        => 'prepare_enquiry_link',
			'title'       => 'Prepare a pre-filled enquiry link',
			'description' => sprintf( 'Returns a link that opens the %s form already filled in with these values. Nothing is sent: give the link to the person, who checks the form and presses Send.', $site ),
			'inputSchema' => [ 'type' => 'object', 'properties' => [ 'fields' => $fields ], 'required' => [ 'fields' ] ],
			'annotations' => [ 'readOnlyHint' => true, 'openWorldHint' => false ],
			'run'         => static function ( array $args ) {
				return Enquiry_Form::build_link( (array) ( $args['fields'] ?? [] ), Agent_Call_Log::current_session() );
			},
		];

		if ( Enquiry_Send::is_enabled() ) {
			$tools[] = [
				'name'        => 'send_enquiry',
				'title'       => sprintf( 'Send an enquiry to %s', $site ),
				'description' => Enquiry_Send::delivers_first()
					? sprintf( 'Send an enquiry to %s for the person you are helping. Only call this after they have asked you to make contact and agreed to the exact details. Their email address is required. It goes to the business straight away, marked unconfirmed, and we email the person a link to confirm it came from them, so tell them to look for that email. The reply has a reference to give them. Never tick newsletter or consent boxes for them.', $site )
					: sprintf( 'Send an enquiry to %s for the person you are helping. Only call this after they have asked you to make contact and agreed to the exact details. Their email address is required. We email them a link to check and send it, and nothing reaches the business until they do, so tell them to look for that email. Never tick newsletter or consent boxes for them.', $site ),
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'fields' => $fields,
						'agent'  => [ 'type' => 'string', 'description' => 'Your name as the assistant, e.g. "Claude". Shown to the person and the business.' ],
					],
					'required'   => [ 'fields' ],
				],
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true ],
				'run'         => static function ( array $args ) {
					$agent = trim( (string) ( $args['agent'] ?? '' ) );
					return Enquiry_Send::submit( (array) ( $args['fields'] ?? [] ), '' !== $agent ? $agent : 'An AI assistant (MCP connector)', Enquiry_Send::CHANNEL_MCP );
				},
			];
		}

		return $tools;
	}

	private static function call_tool( $id, array $params ): array {
		$name = (string) ( $params['name'] ?? '' );
		$args = is_array( $params['arguments'] ?? null ) ? $params['arguments'] : [];

		foreach ( self::tools() as $tool ) {
			if ( $tool['name'] !== $name ) {
				continue;
			}

			try {
				$result = call_user_func( $tool['run'], $args );
			} catch ( \Throwable $e ) {
				error_log( 'SCOS MCP: tool ' . $name . ' failed: ' . $e->getMessage() );
				$result = new \WP_Error( 'tool_failed', 'The tool failed. Try again later, or contact the business directly.' );
			}

			if ( is_wp_error( $result ) ) {
				$data = $result->get_error_data();
				return self::result( $id, [
					'content' => [ [ 'type' => 'text', 'text' => wp_json_encode( array_filter( [
						'error'            => $result->get_error_code(),
						'message'          => $result->get_error_message(),
						'missing_required' => is_array( $data ) ? ( $data['missing_required'] ?? null ) : null,
						'ignored'          => is_array( $data ) ? ( $data['ignored'] ?? null ) : null,
						'invalid'          => is_array( $data ) ? ( $data['invalid'] ?? null ) : null,
						'expected'         => is_array( $data ) ? ( $data['expected'] ?? null ) : null,
						'retry_after'      => is_array( $data ) ? ( $data['retry_after'] ?? null ) : null,
					] ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ] ],
					'isError' => true,
				] );
			}

			return self::result( $id, [
				'content' => [ [ 'type' => 'text', 'text' => wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ] ],
				'isError' => false,
			] );
		}

		return self::error( $id, self::INVALID_PARAMS, 'Unknown tool: ' . sanitize_text_field( $name ) );
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * Run a public REST route internally and return its data, or a WP_Error.
	 *
	 * @return mixed|\WP_Error
	 */
	private static function rest( string $method, string $route, array $params = [] ) {
		$request = new \WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				$request->set_param( $key, (string) $value );
			}
		}

		$response = rest_do_request( $request );
		$data     = rest_get_server()->response_to_data( $response, false );

		if ( $response->is_error() || $response->get_status() >= 400 ) {
			return new \WP_Error(
				is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : 'request_failed',
				is_array( $data ) ? (string) ( $data['message'] ?? $data['error'] ?? 'The request failed.' ) : 'The request failed.'
			);
		}
		return $data;
	}

	private static function result( $id, $result ): array {
		return [ 'jsonrpc' => '2.0', 'id' => $id, 'result' => $result ];
	}

	private static function error( $id, int $code, string $message ): array {
		return [ 'jsonrpc' => '2.0', 'id' => $id, 'error' => [ 'code' => $code, 'message' => $message ] ];
	}

	private static function json( $data, int $status = 200 ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/** 202 with no body, for a POST carrying only notifications. */
	private static function empty_response(): \WP_REST_Response {
		$response = new \WP_REST_Response( null, 202 );
		$response->header( 'X-SCOS-MCP-Empty', '1' );
		return $response;
	}

	/**
	 * rest_pre_serve_request: send nothing for an empty 202 (WP would print "null").
	 *
	 * @param bool              $served  Whether the request was served.
	 * @param \WP_HTTP_Response $result  The response.
	 * @return bool
	 */
	public static function serve_empty( $served, $result, $request = null, $server = null ) {
		if ( $result instanceof \WP_HTTP_Response && '1' === ( $result->get_headers()['X-SCOS-MCP-Empty'] ?? '' ) ) {
			return true;
		}
		return $served;
	}

	private static function site_name(): string {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}
}
