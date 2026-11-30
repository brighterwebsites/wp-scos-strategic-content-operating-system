<?php
/**
 * Agentic — log of public MCP calls, and which sessions ended in an enquiry
 *
 * v1.0 | 2026-11-30 — #322
 *
 * WHAT THIS IS FOR
 * ----------------
 * Access logs show that /wp-json/scos/v1/mcp was POSTed to, not what was
 * asked. Mcp_Server writes one row here per JSON-RPC request (notifications
 * aren't logged), so we can see which assistants connect, which tools they
 * call, and whether a session ended in an enquiry.
 *
 * SESSIONS
 * --------
 * initialize returns an Mcp-Session-Id (Streamable HTTP). A client that
 * sends it back is grouped by it; its clientInfo is remembered for the
 * session. A client that ignores it is grouped by a fingerprint of hashed
 * IP + user agent, kept for 30 minutes after its last call.
 *
 * ATTRIBUTION
 * -----------
 *   send_enquiry          The session goes in the lead's context
 *                         (mcp_session); the call row gets lead_ref, at once
 *                         in deliver_first, when the person confirms in
 *                         confirm_first.
 *   prepare_enquiry_link  The link carries the session (#scos-enquiry&
 *                         scos_session=…). If the person sends the form, the
 *                         lead's context has mcp_session and the call row gets
 *                         lead_ref.
 *
 * WHAT IS NOT STORED
 * ------------------
 * No tool arguments, no enquiry values, no raw IPs (a salted hash only).
 * Rows go after scos_agentic_lead_retention_days, on the leads prune cron.
 *
 * OUR OWN TRAFFIC
 * ---------------
 * scos_agentic_mcp_internal: one user-agent fragment or IP per line (uptime
 * checks, Hermes). Matching calls are kept but flagged internal, and the
 * summary counts them apart.
 *
 * Read: summary() — wp scos agent-calls summary.
 *
 * Table: {prefix}se_agent_calls. Schema version: site_essentials_agent_calls_db_version.
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

defined( 'ABSPATH' ) || exit;

class Agent_Call_Log {

	const DB_VERSION        = '1';
	const OPTION_DB_VERSION = 'site_essentials_agent_calls_db_version';
	const OPTION_INTERNAL   = 'scos_agentic_mcp_internal';
	const SESSION_TRANSIENT = 'se_mcp_sess_';
	const PRINT_TRANSIENT   = 'se_mcp_fp_';
	const SESSION_TTL       = DAY_IN_SECONDS;
	const FINGERPRINT_TTL   = 30 * MINUTE_IN_SECONDS;
	const SESSION_PATTERN   = '/^[a-f0-9]{32}$/';

	/** Tools whose calls can end in an enquiry. */
	const ENQUIRY_TOOLS = [ 'send_enquiry', 'prepare_enquiry_link' ];

	/** Session of the request being served, so the enquiry code can pick it up. */
	private static $current = [];

	// ── Boot ─────────────────────────────────────────────────────────────────

	/** Called from Mcp_Server::init(), only when the public MCP server is on. */
	public static function init(): void {
		if ( self::DB_VERSION !== get_option( self::OPTION_DB_VERSION ) ) {
			self::install();
		}
		add_action( Lead_Store::PRUNE_HOOK, [ __CLASS__, 'prune' ] );
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'se_agent_calls';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// dbDelta's format: two spaces after PRIMARY KEY, one column per line.
		dbDelta( "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime(6) NOT NULL,
  session_id varchar(32) NOT NULL DEFAULT '',
  session_kind varchar(12) NOT NULL DEFAULT '',
  method varchar(60) NOT NULL DEFAULT '',
  tool varchar(128) NOT NULL DEFAULT '',
  client_name varchar(100) NOT NULL DEFAULT '',
  client_version varchar(40) NOT NULL DEFAULT '',
  user_agent varchar(200) NOT NULL DEFAULT '',
  ip_hash varchar(32) NOT NULL DEFAULT '',
  ok tinyint(1) NOT NULL DEFAULT 1,
  error_code varchar(60) NOT NULL DEFAULT '',
  lead_ref varchar(32) NOT NULL DEFAULT '',
  internal tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY session (session_id,id),
  KEY lead_ref (lead_ref)
) {$charset};" );

		update_option( self::OPTION_DB_VERSION, self::DB_VERSION );
	}

	// ── Sessions ─────────────────────────────────────────────────────────────

	/**
	 * Work out the session for this HTTP request. Call once, before dispatch.
	 *
	 * @param string $header  The Mcp-Session-Id header, if any.
	 * @param array  $messages Decoded JSON-RPC messages (to spot initialize).
	 * @return array { id, kind: header|new|fingerprint, client_name, client_version, issued: bool }
	 */
	public static function open_session( string $header, array $messages ): array {
		$ua      = self::user_agent();
		$ip_hash = self::ip_hash();
		$init    = null;
		foreach ( $messages as $message ) {
			if ( is_array( $message ) && 'initialize' === ( $message['method'] ?? '' ) ) {
				$init = $message;
				break;
			}
		}

		$header  = strtolower( trim( $header ) );
		$session = [ 'id' => '', 'kind' => '', 'client_name' => '', 'client_version' => '', 'issued' => false ];

		if ( preg_match( self::SESSION_PATTERN, $header ) ) {
			$stored  = get_transient( self::SESSION_TRANSIENT . $header );
			$session = array_merge( $session, is_array( $stored ) ? $stored : [], [ 'id' => $header, 'kind' => 'header' ] );
		} elseif ( null !== $init ) {
			$session = array_merge( $session, [ 'id' => self::new_id(), 'kind' => 'new', 'issued' => true ] );
		} else {
			// No header and not an initialize: a client that ignores session IDs.
			$print   = self::PRINT_TRANSIENT . md5( $ip_hash . '|' . $ua );
			$stored  = get_transient( $print );
			$session = array_merge( $session, is_array( $stored ) ? $stored : [ 'id' => self::new_id() ], [ 'kind' => 'fingerprint' ] );
			set_transient( $print, array_intersect_key( $session, array_flip( [ 'id', 'client_name', 'client_version' ] ) ), self::FINGERPRINT_TTL );
		}

		if ( null !== $init ) {
			$info                      = is_array( $init['params']['clientInfo'] ?? null ) ? $init['params']['clientInfo'] : [];
			$session['client_name']    = mb_substr( sanitize_text_field( (string) ( $info['name'] ?? '' ) ), 0, 100 );
			$session['client_version'] = mb_substr( sanitize_text_field( (string) ( $info['version'] ?? '' ) ), 0, 40 );
			$keep                      = array_intersect_key( $session, array_flip( [ 'client_name', 'client_version' ] ) );
			set_transient( self::SESSION_TRANSIENT . $session['id'], $keep, self::SESSION_TTL );
			// A client that then ignores the header is still matched to this clientInfo.
			set_transient( self::PRINT_TRANSIENT . md5( $ip_hash . '|' . $ua ), $keep + [ 'id' => $session['id'] ], self::FINGERPRINT_TTL );
		}

		self::$current = $session;
		return $session;
	}

	/** The session ID of the MCP request being served, or ''. */
	public static function current_session(): string {
		return (string) ( self::$current['id'] ?? '' );
	}

	/** A session ID taken from a link or a lead, or '' when it isn't one. */
	public static function clean_session( $value ): string {
		$value = strtolower( trim( (string) $value ) );
		return preg_match( self::SESSION_PATTERN, $value ) ? $value : '';
	}

	// ── Write ────────────────────────────────────────────────────────────────

	/**
	 * Log one JSON-RPC request and its outcome. Never throws, never fails the RPC.
	 *
	 * @param array      $message The request.
	 * @param array|null $reply   The JSON-RPC reply (null for a notification: not logged).
	 */
	public static function record( array $message, ?array $reply ): void {
		if ( null === $reply || empty( self::$current['id'] ) ) {
			return;
		}
		try {
			global $wpdb;
			$method = mb_substr( (string) ( $message['method'] ?? '' ), 0, 60 );
			$tool   = 'tools/call' === $method ? mb_substr( sanitize_text_field( (string) ( $message['params']['name'] ?? '' ) ), 0, 128 ) : '';
			[ $ok, $error, $ref ] = self::outcome( $reply );
			$ua     = self::user_agent();

			$wpdb->suppress_errors( true );
			$wpdb->insert(
				self::table(),
				[
					'created_at'     => Lead_Store::now(),
					'session_id'     => self::$current['id'],
					'session_kind'   => (string) self::$current['kind'],
					'method'         => sanitize_text_field( $method ),
					'tool'           => $tool,
					'client_name'    => (string) self::$current['client_name'],
					'client_version' => (string) self::$current['client_version'],
					'user_agent'     => mb_substr( $ua, 0, 200 ),
					'ip_hash'        => self::ip_hash(),
					'ok'             => $ok ? 1 : 0,
					'error_code'     => mb_substr( $error, 0, 60 ),
					'lead_ref'       => $ref,
					'internal'       => self::is_internal( $ua ) ? 1 : 0,
				],
				[ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d' ]
			);
			$wpdb->suppress_errors( false );
		} catch ( \Throwable $e ) {
			error_log( 'SCOS agent calls: not logged: ' . $e->getMessage() );
		}
	}

	/**
	 * Point a session's latest enquiry call at the lead it produced.
	 * Used when the lead is written after the call (confirm_first, link submit).
	 */
	public static function attach_lead( string $session, string $ref, string $tool ): void {
		global $wpdb;
		$session = self::clean_session( $session );
		if ( '' === $session || '' === $ref || ! in_array( $tool, self::ENQUIRY_TOOLS, true ) || ! self::table_exists() ) {
			return;
		}
		$table = self::table();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET lead_ref = %s WHERE session_id = %s AND tool = %s AND lead_ref = '' ORDER BY id DESC LIMIT 1", $ref, $session, $tool ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Delete rows older than the lead retention limit. Runs on the leads prune cron. */
	public static function prune(): int {
		global $wpdb;
		if ( ! self::table_exists() ) {
			return 0;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - Lead_Store::retention_days() * DAY_IN_SECONDS );
		$table  = self::table();
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	// ── Read ─────────────────────────────────────────────────────────────────

	/**
	 * What agents did over the last N days.
	 *
	 * @return array {
	 *     days, sessions, calls, internal_sessions,
	 *     clients:  [ name => sessions ],
	 *     tools:    [ tool => calls ],
	 *     enquiries: { sent, linked, sent_leads, linked_leads },
	 *     errors:   [ code => calls ]
	 * }
	 */
	public static function summary( int $days = 30 ): array {
		global $wpdb;
		$days  = max( 1, min( 365, $days ) );
		$out   = [
			'days'              => $days,
			'sessions'          => 0,
			'calls'             => 0,
			'internal_sessions' => 0,
			'clients'           => [],
			'tools'             => [],
			'enquiries'         => [ 'send_enquiry_sessions' => 0, 'send_enquiry_leads' => 0, 'link_sessions' => 0, 'link_leads' => 0 ],
			'errors'            => [],
		];
		if ( ! self::table_exists() ) {
			return $out;
		}

		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$where = $wpdb->prepare( 'created_at >= %s', $since );

		$out['internal_sessions'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM {$table} WHERE {$where} AND internal = 1" );
		$where .= ' AND internal = 0';
		$out['sessions'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM {$table} WHERE {$where}" );
		$out['calls']    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );

		// Client per session: any row that carries one (initialize, or later calls in the session).
		foreach ( (array) $wpdb->get_results( "SELECT c.client, COUNT(*) n FROM (SELECT session_id, MAX(client_name) client FROM {$table} WHERE {$where} GROUP BY session_id) c GROUP BY c.client ORDER BY n DESC", ARRAY_A ) as $row ) {
			$out['clients'][ '' !== $row['client'] ? $row['client'] : '(unknown)' ] = (int) $row['n'];
		}
		foreach ( (array) $wpdb->get_results( "SELECT IF(tool = '', method, tool) k, COUNT(*) n FROM {$table} WHERE {$where} GROUP BY k ORDER BY n DESC", ARRAY_A ) as $row ) {
			$out['tools'][ $row['k'] ] = (int) $row['n'];
		}
		foreach ( (array) $wpdb->get_results( "SELECT error_code k, COUNT(*) n FROM {$table} WHERE {$where} AND ok = 0 GROUP BY k ORDER BY n DESC", ARRAY_A ) as $row ) {
			$out['errors'][ '' !== $row['k'] ? $row['k'] : '(none)' ] = (int) $row['n'];
		}
		foreach ( [ 'send_enquiry' => 'send_enquiry', 'prepare_enquiry_link' => 'link' ] as $tool => $key ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT session_id) s, COUNT(DISTINCT NULLIF(lead_ref, '')) l FROM {$table} WHERE {$where} AND tool = %s AND ok = 1", $tool ), ARRAY_A );
			$out['enquiries'][ $key . '_sessions' ] = (int) ( $row['s'] ?? 0 );
			$out['enquiries'][ $key . '_leads' ]    = (int) ( $row['l'] ?? 0 );
		}
		// phpcs:enable

		return $out;
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * ok, error code and lead ref from a JSON-RPC reply.
	 *
	 * @return array{0: bool, 1: string, 2: string}
	 */
	private static function outcome( array $reply ): array {
		if ( isset( $reply['error'] ) ) {
			return [ false, (string) ( $reply['error']['code'] ?? 'error' ), '' ];
		}
		$result = (array) ( $reply['result'] ?? [] );
		$text   = (string) ( $result['content'][0]['text'] ?? '' );
		$data   = '' !== $text ? json_decode( $text, true ) : null;
		if ( ! empty( $result['isError'] ) ) {
			return [ false, is_array( $data ) ? sanitize_key( (string) ( $data['error'] ?? 'tool_error' ) ) : 'tool_error', '' ];
		}
		$ref = is_array( $data ) ? (string) ( $data['reference'] ?? '' ) : '';
		return [ true, '', preg_match( '/^[a-f0-9]{24}$/', $ref ) ? $ref : '' ];
	}

	private static function is_internal( string $ua ): bool {
		$lines = preg_split( '/\R/', (string) get_option( self::OPTION_INTERNAL, '' ) );
		$ip    = self::client_ip();
		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( filter_var( $line, FILTER_VALIDATE_IP ) ? $line === $ip : false !== stripos( $ua, $line ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The client's IP, for hashing and the internal list only. Behind
	 * Cloudflare REMOTE_ADDR is the edge, so CF-Connecting-IP is preferred.
	 * Nothing here is a security decision, so a spoofed header only skews stats.
	 */
	private static function client_ip(): string {
		$cf = (string) ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '' );
		return filter_var( $cf, FILTER_VALIDATE_IP ) ? $cf : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
	}

	private static function ip_hash(): string {
		$ip = self::client_ip();
		return '' === $ip ? '' : substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 32 );
	}

	private static function user_agent(): string {
		return sanitize_text_field( wp_unslash( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) );
	}

	private static function new_id(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	private static function table_exists(): bool {
		return self::DB_VERSION === get_option( self::OPTION_DB_VERSION );
	}
}
