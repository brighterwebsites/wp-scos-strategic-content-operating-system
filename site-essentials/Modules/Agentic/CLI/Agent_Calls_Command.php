<?php
/**
 * WP-CLI Command: wp scos agent-calls
 *
 * Read the public MCP call log (Agent_Call_Log). Logic lives there; this
 * class is only the interface.
 *
 * v1.0 | 2026-11-30 — #322
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic\CLI
 */

namespace SiteEssentials\Modules\Agentic\CLI;

use WP_CLI;
use WP_CLI_Command;
use SiteEssentials\Modules\Agentic\Agent_Call_Log;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Agent_Calls_Command extends WP_CLI_Command {

	/**
	 * Sessions by client, calls by tool, and sessions that ended in an enquiry.
	 *
	 * Our own traffic (scos_agentic_mcp_internal) is counted apart, not mixed in.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<n>]
	 * : How far back. Default 30.
	 *
	 * [--format=<format>]
	 * : table or json. Default table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp scos agent-calls summary
	 *     wp scos agent-calls summary --days=7 --format=json
	 *
	 * @subcommand summary
	 */
	public function summary( $args, $assoc_args ) {
		$s = Agent_Call_Log::summary( absint( $assoc_args['days'] ?? 30 ) ?: 30 );

		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			WP_CLI::line( (string) wp_json_encode( $s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}

		WP_CLI::line( sprintf( 'Last %d days: %d sessions, %d calls (internal sessions not counted: %d).', $s['days'], $s['sessions'], $s['calls'], $s['internal_sessions'] ) );
		WP_CLI::line( sprintf(
			'Enquiries: %d sessions called send_enquiry -> %d leads. %d sessions prepared a link -> %d leads.',
			$s['enquiries']['send_enquiry_sessions'],
			$s['enquiries']['send_enquiry_leads'],
			$s['enquiries']['link_sessions'],
			$s['enquiries']['link_leads']
		) );

		foreach ( [ 'clients' => 'Sessions by client', 'tools' => 'Calls by method / tool', 'errors' => 'Failed calls by error' ] as $key => $title ) {
			if ( ! $s[ $key ] ) {
				continue;
			}
			WP_CLI::line( '' );
			WP_CLI::line( $title . ':' );
			$rows = [];
			foreach ( $s[ $key ] as $name => $n ) {
				$rows[] = [ 'name' => $name, 'count' => $n ];
			}
			WP_CLI\Utils\format_items( 'table', $rows, [ 'name', 'count' ] );
		}
	}
}
