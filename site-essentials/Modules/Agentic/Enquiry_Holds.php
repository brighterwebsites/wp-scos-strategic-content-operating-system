<?php
/**
 * Agentic — Enquiry_Holds: agent-sent enquiries waiting on the person, and the send limits
 *
 * v1.0 | 2026-11-30
 *
 * WHY A TABLE
 * -----------
 * Enquiry_Send used to keep its state in transients: the enquiry waiting for
 * the person to confirm (confirm_first), the token that verifies a delivered
 * one (deliver_first), and the per-email / per-IP / per-site send counters.
 * On sites with an object cache (LiteSpeed's, Redis) transients live in that
 * cache, and every "purge all" (each deploy, many cache plugin events) wiped
 * them: links in confirmation emails went dead, enquiries held for
 * confirmation were lost before they reached the business, and the send
 * limits reset. A row here survives any cache purge.
 *
 * One row per enquiry an agent sends:
 *   status   pending  waiting for the person's click
 *            done     clicked: delivered (confirm_first) or verified (deliver_first)
 *            failed   the confirmation email could not be sent
 *            expired  the link's window passed without a click
 *   payload  the held enquiry (JSON). Cleared when the row stops being
 *            pending, so personal data is kept only while it is needed.
 * Rows count towards the send limits for their whole life, and are deleted
 * once older than both the link window and the longest limit window.
 *
 * Only the token's hash is stored; the token itself is only in the email.
 *
 * Table: {prefix}se_enquiry_holds. Schema version: site_essentials_enquiry_holds_db_version.
 * Created only on sites with agent-sent enquiries on (Enquiry_Send::init()).
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

defined( 'ABSPATH' ) || exit;

class Enquiry_Holds {

	const DB_VERSION        = '1';
	const OPTION_DB_VERSION = 'site_essentials_enquiry_holds_db_version';
	const CLEANUP_HOOK      = 'se_enquiry_holds_cleanup';

	const PENDING = 'pending';
	const DONE    = 'done';
	const FAILED  = 'failed';
	const EXPIRED = 'expired';

	/** How long a row is kept: past the link window and every limit window. */
	const KEEP = 3 * DAY_IN_SECONDS;

	public static function init(): void {
		if ( self::DB_VERSION !== get_option( self::OPTION_DB_VERSION ) ) {
			self::install();
		}
		add_action( self::CLEANUP_HOOK, [ __CLASS__, 'cleanup' ] );
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CLEANUP_HOOK );
		}
		add_filter( 'wp_privacy_personal_data_erasers', [ __CLASS__, 'register_eraser' ] );
	}

	public static function register_eraser( array $erasers ): array {
		$erasers['scos-enquiry-holds'] = [
			'eraser_friendly_name' => __( 'Enquiries waiting for confirmation (SCOS)', 'site-essentials' ),
			'callback'             => [ __CLASS__, 'erase_personal_data' ],
		];
		return $erasers;
	}

	public static function erase_personal_data( string $email, int $page = 1 ): array {
		global $wpdb;
		$removed = (int) $wpdb->delete( self::table(), [ 'email' => strtolower( trim( $email ) ) ], [ '%s' ] );
		return [ 'items_removed' => $removed > 0, 'items_retained' => false, 'messages' => [], 'done' => true ];
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'se_enquiry_holds';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// dbDelta's format: two spaces after PRIMARY KEY, one column per line.
		dbDelta( "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token_hash char(64) NOT NULL,
  mode varchar(20) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'pending',
  email varchar(200) NOT NULL DEFAULT '',
  ip_hash char(32) NOT NULL DEFAULT '',
  channel varchar(20) NOT NULL DEFAULT '',
  lead_ref varchar(32) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  payload longtext NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY created_at (created_at),
  KEY email (email(100)),
  KEY ip_hash (ip_hash)
) {$charset};" );

		update_option( self::OPTION_DB_VERSION, self::DB_VERSION );
	}

	// ── Limits ───────────────────────────────────────────────────────────────

	/**
	 * Sends in the last $window seconds by this email, this IP or the whole site.
	 *
	 * @param string $kind  email | ip | site.
	 * @param string $value The email address or IP hash ('' for site).
	 * @return array{count: int, oldest: int} oldest = unix time of the oldest send counted, 0 if none.
	 */
	public static function recent( string $kind, string $value, int $window ): array {
		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - $window );

		if ( 'email' === $kind ) {
			$sql = $wpdb->prepare( "SELECT COUNT(*) n, MIN(created_at) oldest FROM {$table} WHERE email = %s AND created_at > %s", strtolower( $value ), $since ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} elseif ( 'ip' === $kind ) {
			$sql = $wpdb->prepare( "SELECT COUNT(*) n, MIN(created_at) oldest FROM {$table} WHERE ip_hash = %s AND created_at > %s", $value, $since ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$sql = $wpdb->prepare( "SELECT COUNT(*) n, MIN(created_at) oldest FROM {$table} WHERE created_at > %s", $since ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		$row = $wpdb->get_row( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return [
			'count'  => (int) ( $row['n'] ?? 0 ),
			'oldest' => ! empty( $row['oldest'] ) ? (int) strtotime( $row['oldest'] . ' UTC' ) : 0,
		];
	}

	/** The IP as stored: salted, so the table never holds a raw address. */
	public static function ip_hash( string $ip ): string {
		return '' === $ip ? '' : md5( wp_salt( 'nonce' ) . $ip );
	}

	// ── Holds ────────────────────────────────────────────────────────────────

	/**
	 * Record a send and hold the enquiry under a new token.
	 *
	 * @param array  $pending The held enquiry (Enquiry_Send's shape).
	 * @param string $mode    confirm_first | deliver_first.
	 * @param string $ip      The sender's IP, or '' when it doesn't count (MCP).
	 * @return string|null The token for the email link, or null if it could not be stored.
	 */
	public static function create( array $pending, string $mode, string $ip, int $ttl ): ?string {
		global $wpdb;
		$token = wp_generate_password( 32, false, false );
		$now   = time();

		$ok = $wpdb->insert(
			self::table(),
			[
				'token_hash' => self::hash( $token ),
				'mode'       => $mode,
				'status'     => self::PENDING,
				'email'      => strtolower( (string) ( $pending['email'] ?? '' ) ),
				'ip_hash'    => self::ip_hash( $ip ),
				'channel'    => (string) ( $pending['channel'] ?? '' ),
				'lead_ref'   => (string) ( $pending['ref'] ?? '' ),
				'created_at' => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_at' => gmdate( 'Y-m-d H:i:s', $now + $ttl ),
				'payload'    => (string) wp_json_encode( $pending ),
			],
			[ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);
		if ( ! $ok ) {
			error_log( 'SCOS enquiry holds: insert failed: ' . $wpdb->last_error );
			return null;
		}
		return $token;
	}

	/**
	 * The held enquiry for a token, while it is still waiting.
	 *
	 * @return array|null
	 */
	public static function get( string $token ): ?array {
		global $wpdb;
		if ( '' === $token ) {
			return null;
		}
		$table = self::table();
		$json  = $wpdb->get_var( $wpdb->prepare( "SELECT payload FROM {$table} WHERE token_hash = %s AND status = %s AND expires_at > %s", self::hash( $token ), self::PENDING, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$data  = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Take the hold for this click. Only one request can: a double click or a
	 * second tab finds nothing left to take.
	 */
	public static function claim( string $token ): bool {
		global $wpdb;
		$table = self::table();
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s WHERE token_hash = %s AND status = %s AND expires_at > %s", self::DONE, self::hash( $token ), self::PENDING, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Undo a claim when delivery failed, so the person can try again. */
	public static function release( string $token ): void {
		global $wpdb;
		$wpdb->update( self::table(), [ 'status' => self::PENDING ], [ 'token_hash' => self::hash( $token ), 'status' => self::DONE ] );
	}

	/** The claimed enquiry is delivered or verified: drop what it held. */
	public static function finish( string $token ): void {
		self::close( $token, self::DONE );
	}

	/** The confirmation email didn't go: nothing can use the token. It still counts towards the limits. */
	public static function fail( string $token ): void {
		self::close( $token, self::FAILED );
	}

	private static function close( string $token, string $status ): void {
		global $wpdb;
		$wpdb->update( self::table(), [ 'status' => $status, 'payload' => '' ], [ 'token_hash' => self::hash( $token ) ] );
	}

	/**
	 * Hourly: holds past their window become expired and drop their payload;
	 * rows older than KEEP are deleted.
	 */
	public static function cleanup(): void {
		global $wpdb;
		$table = self::table();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s, payload = '' WHERE status = %s AND expires_at <= %s", self::EXPIRED, self::PENDING, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - self::KEEP ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	private static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}
}
