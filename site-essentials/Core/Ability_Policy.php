<?php
/**
 * Ability policy: developer-only abilities.
 *
 * One MCP connection exposes every registered ability to any administrator who
 * connects, including other plugins' shell, PHP, file and plugin tools. This
 * keeps those for the accounts named in wp-config.php:
 *
 *   define( 'SCOS_DEV_USERS', 'agency-login, second-login' ); // usernames
 *
 * Those users get the `scos_dev_tools` capability. Everyone else, client
 * administrators included, can't run a developer-only ability or see it listed.
 * It is a constant, not a setting or role, so it can't be changed from wp-admin.
 * With no constant, nobody has the capability (fails closed).
 *
 * The rule follows the user, so MCP, REST and PHP calls all get the same answer.
 * WP-CLI with no --user is let through: it already has shell access.
 *
 * What it isn't: a sandbox. An administrator who can install plugins or edit
 * users in wp-admin can still get around it. It stops an AI assistant on a
 * client's account from doing damage.
 *
 * Needs WordPress 7.1 (wp_ability_permission_result). On older versions the
 * filters never fire and nothing is blocked.
 *
 * Change the list from a site's own plugin:
 *
 *   add_filter( 'scos_dev_only_abilities', function ( $patterns ) {
 *       $patterns[] = 'some-plugin/*';               // whole namespace
 *       $patterns[] = '!some-plugin/harmless-read';  // exception, always wins
 *       return $patterns;
 *   } );
 *
 * Check a site: wp scos ability-policy
 *
 * @package    SiteEssentials
 * @subpackage Core
 * @since      1.11
 *
 * v1.0 | 2027-01-02 — New (#164).
 */

namespace SiteEssentials\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ability_Policy {

	const CAPABILITY     = 'scos_dev_tools';
	const USERS_CONSTANT = 'SCOS_DEV_USERS';

	/**
	 * Exact names, or a prefix ending in *. A leading ! is an exception.
	 * Whole namespace for the connector, so a tool it adds later starts blocked.
	 */
	const DEFAULT_PATTERNS = [
		'agent-connector-for-wp/*', // Shell, WP-CLI, PHP, files, plugins, admin login links.
		'!agent-connector-for-wp/search-media',
		'!agent-connector-for-wp/plugins-list',
		'!agent-connector-for-wp/plugins-search',
		'breakdance/run-site-tool', // Database URL replace, settings import, reset: no undo.
		'core-experimental/user-create',
		'core-experimental/user-update',
		'core-experimental/user-delete',
		'core-experimental/settings-update',
		'woocommerce/system-status-tool-run',
	];

	public static function init(): void {
		// Last, so nothing later can hand out the capability or undo a refusal.
		add_filter( 'user_has_cap', [ self::class, 'filter_capability' ], PHP_INT_MAX, 4 );
		add_filter( 'wp_ability_permission_result', [ self::class, 'filter_permission' ], PHP_INT_MAX, 2 );
		add_filter( 'wp_get_abilities_item_include', [ self::class, 'filter_listing' ], PHP_INT_MAX, 2 );
		add_filter( 'mcp_adapter_tools_list', [ self::class, 'filter_mcp_tools' ], PHP_INT_MAX );
	}

	// ── Who ──────────────────────────────────────────────────────────────────

	/**
	 * Usernames from wp-config.php, lower-cased.
	 *
	 * @return string[]
	 */
	public static function dev_logins(): array {
		$value = defined( self::USERS_CONSTANT ) ? constant( self::USERS_CONSTANT ) : [];
		$list  = is_array( $value ) ? $value : explode( ',', (string) $value );
		return array_values( array_filter( array_map( static function ( $login ) {
			return strtolower( trim( (string) $login ) );
		}, $list ) ) );
	}

	/**
	 * The constant alone decides the capability: a role or plugin that grants it is ignored.
	 *
	 * @param array    $allcaps The user's capabilities.
	 * @param array    $caps    Required primitive capabilities.
	 * @param array    $args    Requested capability, user ID, object ID.
	 * @param \WP_User $user    The user.
	 * @return array
	 */
	public static function filter_capability( $allcaps, $caps, $args, $user ) {
		if ( ! in_array( self::CAPABILITY, (array) $caps, true ) ) {
			return $allcaps;
		}
		$login                        = $user instanceof \WP_User ? strtolower( (string) $user->user_login ) : '';
		$allcaps[ self::CAPABILITY ] = '' !== $login && in_array( $login, self::dev_logins(), true );
		return $allcaps;
	}

	/** Whether the current caller may use developer-only abilities. */
	public static function current_user_allowed(): bool {
		if ( defined( 'WP_CLI' ) && WP_CLI && 0 === get_current_user_id() ) {
			return true;
		}
		return current_user_can( self::CAPABILITY );
	}

	// ── What ─────────────────────────────────────────────────────────────────

	/** @return string[] */
	private static function patterns(): array {
		/**
		 * Filter: scos_dev_only_abilities — abilities kept for SCOS_DEV_USERS.
		 *
		 * @param string[] $patterns Names, prefixes ending in *, and ! exceptions.
		 */
		return array_filter( (array) apply_filters( 'scos_dev_only_abilities', self::DEFAULT_PATTERNS ), 'is_string' );
	}

	/** Whether an ability is developer-only. */
	public static function is_dev_only( string $ability_name ): bool {
		return self::matches( $ability_name, self::patterns() );
	}

	private static function matches( string $name, array $patterns ): bool {
		$blocked = false;
		foreach ( $patterns as $pattern ) {
			$except  = 0 === strpos( $pattern, '!' );
			$pattern = $except ? substr( $pattern, 1 ) : $pattern;
			if ( '' === $pattern ) {
				continue;
			}
			$hit = '*' === substr( $pattern, -1 )
				? 0 === strpos( $name, substr( $pattern, 0, -1 ) )
				: $name === $pattern;
			if ( $hit && $except ) {
				return false;
			}
			$blocked = $blocked || $hit;
		}
		return $blocked;
	}

	// ── Enforce ──────────────────────────────────────────────────────────────

	/**
	 * Refuse a developer-only ability. Never grants: another refusal is kept.
	 *
	 * @param bool|\WP_Error $permission   Result so far.
	 * @param string         $ability_name Ability name.
	 * @return bool|\WP_Error
	 */
	public static function filter_permission( $permission, $ability_name ) {
		if ( true !== $permission || ! self::is_dev_only( (string) $ability_name ) || self::current_user_allowed() ) {
			return $permission;
		}
		return new \WP_Error(
			'scos_dev_only_ability',
			__( 'This tool is only available to the site\'s developers. Do not retry or look for another way to do it: ask the person to contact them.', 'site-essentials' ),
			[ 'status' => 403 ]
		);
	}

	/**
	 * Leave it out of ability lists (REST, and the MCP adapter's discover tool).
	 *
	 * @param bool        $include Whether to list it.
	 * @param \WP_Ability $ability The ability.
	 * @return bool
	 */
	public static function filter_listing( $include, $ability ) {
		if ( ! $include || ! self::is_dev_only( $ability->get_name() ) ) {
			return $include;
		}
		return self::current_user_allowed();
	}

	/**
	 * Leave it out of MCP tools/list, for abilities a plugin lists as tools by name.
	 *
	 * @param array $tools Tool records, whose names are ability names with / as -.
	 * @return array
	 */
	public static function filter_mcp_tools( $tools ) {
		if ( ! is_array( $tools ) || self::current_user_allowed() ) {
			return $tools;
		}
		$patterns = array_map( static function ( $pattern ) {
			return str_replace( '/', '-', $pattern );
		}, self::patterns() );

		return array_values( array_filter( $tools, static function ( $tool ) use ( $patterns ) {
			$name = is_object( $tool ) && method_exists( $tool, 'getName' ) ? $tool->getName() : ( is_array( $tool ) ? ( $tool['name'] ?? '' ) : '' );
			return ! self::matches( (string) $name, $patterns );
		} ) );
	}

	// ── Check ────────────────────────────────────────────────────────────────

	/**
	 * Who is allowed and what is blocked on this site.
	 *
	 * @return array { supported: bool, constant: bool, users: string[], missing: string[], abilities: string[] }
	 */
	public static function status(): array {
		$users   = [];
		$missing = [];
		foreach ( self::dev_logins() as $login ) {
			if ( get_user_by( 'login', $login ) ) {
				$users[] = $login;
			} else {
				$missing[] = $login;
			}
		}
		$names = class_exists( 'WP_Abilities_Registry' ) && \WP_Abilities_Registry::get_instance()
			? array_keys( \WP_Abilities_Registry::get_instance()->get_all_registered() )
			: [];
		return [
			'supported' => version_compare( get_bloginfo( 'version' ), '7.1', '>=' ),
			'constant'  => defined( self::USERS_CONSTANT ),
			'users'     => $users,
			'missing'   => $missing,
			'abilities' => array_values( array_filter( $names, [ self::class, 'is_dev_only' ] ) ),
		];
	}

	/**
	 * Show who may use developer-only abilities and which are blocked here.
	 *
	 * ## EXAMPLES
	 *
	 *     wp scos ability-policy
	 */
	public static function cli(): void {
		$status = self::status();
		if ( ! $status['supported'] ) {
			\WP_CLI::warning( 'WordPress is older than 7.1: nothing is blocked.' );
		}
		if ( ! $status['users'] ) {
			\WP_CLI::warning( self::USERS_CONSTANT . ( $status['constant'] ? ' matches no account' : ' is not set in wp-config.php' ) . ': nobody can use these abilities over MCP or REST.' );
		}
		foreach ( $status['missing'] as $login ) {
			\WP_CLI::warning( "No account called \"{$login}\". Remove it: an administrator could create that username and get access." );
		}
		\WP_CLI::log( 'Developers: ' . ( implode( ', ', $status['users'] ) ?: 'none' ) );
		\WP_CLI::log( 'Developer-only abilities registered here: ' . count( $status['abilities'] ) );
		foreach ( $status['abilities'] as $name ) {
			\WP_CLI::log( '  ' . $name );
		}
	}
}
