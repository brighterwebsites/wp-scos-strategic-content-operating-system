<?php
/**
 * WP-CLI Command: wp scos ca migrate-taxonomy
 *
 * Moves stored scos_ca_intent / scos_ca_purpose values to the v2 keys (#170).
 * Logic lives in Taxonomy_Migration; this class is only the interface.
 *
 * v1.0 | 2026-11-30
 * v1.1 | 2026-11-30 — Help text: reports live beside the web root.
 *
 * @package    SiteEssentials
 * @subpackage Modules\ContentArchitecture\CLI
 */

namespace SiteEssentials\Modules\ContentArchitecture\CLI;

use SiteEssentials\Modules\ContentArchitecture\Taxonomy_Migration;
use WP_CLI;
use WP_CLI_Command;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Taxonomy_Migration_Command extends WP_CLI_Command {

	/** Max age of the dry-run CSV that --execute accepts. */
	const DRY_RUN_MAX_AGE = DAY_IN_SECONDS;

	/**
	 * Migrate intent / purpose values to the v2 taxonomy.
	 *
	 * Dry run by default: prints a summary and writes a CSV to
	 * scos-reports/ beside the web root. --execute writes the changes, and needs a dry-run
	 * CSV from the last 24 hours. Old values are backed up to
	 * _scos_ca_intent_v1 / _scos_ca_purpose_v1 for --rollback.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Report only (the default). Writes the CSV, changes nothing.
	 *
	 * [--execute]
	 * : Write the changes. Without it nothing is written.
	 *
	 * [--post-type=<types>]
	 * : Comma-separated post types. Default: every CA post type.
	 *
	 * [--include-drafts]
	 * : Include drafts, pending, private and scheduled posts.
	 *
	 * [--rollback]
	 * : Restore the backed-up values and remove the backups.
	 *
	 * [--yes]
	 * : Skip the confirmation prompt for --execute / --rollback.
	 *
	 * ## EXAMPLES
	 *
	 *     wp scos ca migrate-taxonomy
	 *     wp scos ca migrate-taxonomy --execute --yes
	 *     wp scos ca migrate-taxonomy --rollback --yes
	 *
	 * @when after_wp_load
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function __invoke( $args, $assoc_args ) {
		if ( ! empty( $assoc_args['rollback'] ) ) {
			$this->rollback( $assoc_args );
			return;
		}

		$opts = [
			'post_type'      => (string) ( $assoc_args['post-type'] ?? '' ),
			'include_drafts' => ! empty( $assoc_args['include-drafts'] ),
		];
		$execute = ! empty( $assoc_args['execute'] ) && empty( $assoc_args['dry-run'] );

		if ( $execute ) {
			$age = Taxonomy_Migration::latest_dry_run_age();
			if ( null === $age || $age > self::DRY_RUN_MAX_AGE ) {
				WP_CLI::error( 'No dry-run CSV from the last 24 hours. Run without --execute first and review it.' );
			}
		}

		$plan    = Taxonomy_Migration::plan( $opts );
		$changes = array_values( array_filter( $plan['rows'], [ Taxonomy_Migration::class, 'is_change' ] ) );
		$flags   = count( $plan['rows'] ) - count( $changes );

		WP_CLI::log( sprintf(
			'Scanned %d posts: %d values to change, %d flagged. %d posts still carry bw_ legacy keys.',
			$plan['scanned'],
			count( $changes ),
			$flags,
			$plan['legacy_posts']
		) );

		$summary = Taxonomy_Migration::summarise( $plan['rows'] );
		if ( $summary ) {
			WP_CLI\Utils\format_items( 'table', $summary, [ 'field', 'old', 'new', 'post_type', 'rule', 'count' ] );
		}

		$csv = Taxonomy_Migration::write_csv( $plan['rows'], $execute ? 'executed' : 'dry-run' );
		if ( is_wp_error( $csv ) ) {
			WP_CLI::warning( $csv->get_error_message() );
		} else {
			WP_CLI::log( 'CSV: ' . $csv );
		}

		if ( ! $execute ) {
			WP_CLI::success( 'Dry run. Nothing written. Re-run with --execute to apply.' );
			return;
		}
		if ( ! $changes ) {
			WP_CLI::success( 'Nothing to change.' );
			return;
		}

		WP_CLI::confirm( sprintf( 'Write %d values?', count( $changes ) ), $assoc_args );
		$written = Taxonomy_Migration::apply( $plan );
		$this->flush_caches();
		WP_CLI::success( sprintf( '%d values written. Old values backed up to _scos_ca_*_v1.', $written ) );
	}

	private function rollback( array $assoc_args ) {
		WP_CLI::confirm( 'Restore every backed-up intent / purpose value?', $assoc_args );
		$rows = Taxonomy_Migration::rollback();
		$csv  = Taxonomy_Migration::write_csv( $rows, 'rollback' );
		if ( ! is_wp_error( $csv ) ) {
			WP_CLI::log( 'CSV: ' . $csv );
		}
		$this->flush_caches();
		WP_CLI::success( sprintf( '%d values restored.', count( $rows ) ) );
	}

	private function flush_caches() {
		// The agent guide caches its purpose / service lists.
		\SiteEssentials\Core\Cache_Helper::flush( \SiteEssentials\Modules\Agentic\Agent_Guide::CACHE_GROUP );
	}
}
