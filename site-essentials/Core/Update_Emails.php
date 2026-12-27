<?php
/**
 * Auto-update emails: failures only, sent to the site admin and the agency.
 *
 * WordPress emails the site admin after every automatic update run, success
 * or not. Across many sites the success emails are noise that needs no action,
 * while a failure email is the only alert a failed update raises.
 *
 * Rules, for core, plugin and theme auto-updates:
 *   1. No email when everything succeeded (on by default, one option to undo).
 *   2. An email that is sent goes to the site admin and the agency support
 *      address, once each.
 *
 * Option: se_agency_update_emails_failures_only. Absent or anything but an
 * "off" value means on. Switch it off on Agency › Agency Settings or with
 * `wp option update se_agency_update_emails_failures_only 0`.
 *
 * @package    SiteEssentials
 * @subpackage Core
 * @version    1.0
 * @since      1.10
 *
 * v1.0 | 2026-12-19 — New. Takes over the core-update rule from
 *                     brighter-core/includes/custom-wpemail.php and adds plugins,
 *                     themes and the agency recipient (#126).
 */

namespace SiteEssentials\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filters WordPress's automatic update notification emails.
 */
class Update_Emails {

	const OPTION_FAILURES_ONLY = 'se_agency_update_emails_failures_only';

	/**
	 * Register the filters.
	 *
	 * @since 1.0
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'auto_core_update_send_email', [ self::class, 'filter_core_send' ], 10, 2 );
		add_filter( 'auto_plugin_update_send_email', [ self::class, 'filter_plugin_theme_send' ], 10, 2 );
		add_filter( 'auto_theme_update_send_email', [ self::class, 'filter_plugin_theme_send' ], 10, 2 );

		add_filter( 'auto_core_update_email', [ self::class, 'filter_recipients' ] );
		add_filter( 'auto_plugin_theme_update_email', [ self::class, 'filter_recipients' ] );
	}

	/**
	 * Is the failures-only rule on?
	 *
	 * On unless the option holds an explicit "off" value, so a site that has
	 * never saved the setting is quiet from the first deploy.
	 *
	 * @since 1.0
	 * @return bool
	 */
	public static function failures_only(): bool {
		$value = strtolower( trim( (string) get_option( self::OPTION_FAILURES_ONLY, '1' ) ) );

		return ! in_array( $value, [ '0', 'false', 'off', 'no' ], true );
	}

	/**
	 * Core auto-update: drop the success email.
	 *
	 * Other types ('fail', 'critical', 'manual') are left to WordPress.
	 *
	 * @since 1.0
	 * @param bool   $send Whether WordPress will send the email.
	 * @param string $type 'success', 'fail', 'critical' or 'manual'.
	 * @return bool
	 */
	public static function filter_core_send( $send, $type = '' ) {
		if ( 'success' === $type && self::failures_only() ) {
			return false;
		}
		return $send;
	}

	/**
	 * Plugin or theme auto-updates: drop the email when every update in the
	 * run succeeded.
	 *
	 * WordPress asks once for plugins and once for themes, then builds one
	 * email from whichever was allowed. A run with any failure still sends,
	 * listing that type's successes alongside the failures.
	 *
	 * @since 1.0
	 * @param bool  $send           Whether WordPress will include these results.
	 * @param mixed $update_results Result objects for this run, each with a `result` property.
	 * @return bool
	 */
	public static function filter_plugin_theme_send( $send, $update_results = [] ) {
		if ( ! $send || ! self::failures_only() ) {
			return $send;
		}

		if ( ! is_array( $update_results ) || empty( $update_results ) ) {
			return $send;
		}

		foreach ( $update_results as $update_result ) {
			// WordPress counts an update as successful only when result is exactly true.
			if ( ! is_object( $update_result ) || ! isset( $update_result->result ) || true !== $update_result->result ) {
				return $send;
			}
		}

		return false;
	}

	/**
	 * Send an update email to the site admin and the agency, once each.
	 *
	 * Keeps whoever WordPress (or another plugin) already addressed, adds the
	 * agency support email, then lowercases, validates and de-duplicates.
	 * Applies whether or not the failures-only rule is on.
	 *
	 * @since 1.0
	 * @param mixed $email Email parts: to, subject, body, headers.
	 * @return mixed
	 */
	public static function filter_recipients( $email ) {
		if ( ! is_array( $email ) ) {
			return $email;
		}

		$current = $email['to'] ?? [];
		if ( is_string( $current ) ) {
			$current = explode( ',', $current );
		}
		if ( ! is_array( $current ) ) {
			$current = [];
		}

		$current[] = (string) get_option( 'se_agency_email', '' );

		$recipients = [];
		foreach ( $current as $address ) {
			$address = strtolower( trim( (string) $address ) );
			if ( '' !== $address && is_email( $address ) ) {
				$recipients[ $address ] = $address;
			}
		}

		// Nothing valid: leave WordPress's own recipient alone.
		if ( empty( $recipients ) ) {
			return $email;
		}

		$email['to'] = array_values( $recipients );

		return $email;
	}
}
