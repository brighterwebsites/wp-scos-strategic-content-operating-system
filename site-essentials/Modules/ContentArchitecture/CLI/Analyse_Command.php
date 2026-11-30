<?php
/**
 * WP-CLI Command: wp scos ca analyse
 *
 * Renders and analyses published posts whose stored Markdown
 * (scos_ca_content_md) is missing or empty. That Markdown is what the public
 * MCP get_content tool and the content API hand to agents, so an empty one
 * means an agent sees no text for the page.
 *
 * Logic lives in Content_Analysis::backfill(); this class is only the interface.
 * Each post is a loopback render of its public URL, so a large site takes a while.
 *
 * v1.0 | 2026-11-30
 *
 * @package    SiteEssentials
 * @subpackage Modules\ContentArchitecture\CLI
 */

namespace SiteEssentials\Modules\ContentArchitecture\CLI;

use SiteEssentials\Modules\ContentArchitecture\Content_Analysis;
use WP_CLI;
use WP_CLI_Command;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Analyse_Command extends WP_CLI_Command {

	/**
	 * Fill in missing stored Markdown for published posts.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<types>]
	 * : Comma-separated post types. Default: every CA post type.
	 *
	 * [--ids=<ids>]
	 * : Comma-separated post IDs.
	 *
	 * [--all]
	 * : Re-analyse every published post, not only those with no Markdown.
	 *
	 * [--dry-run]
	 * : List the posts that would be analysed. Changes nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp scos ca analyse --dry-run
	 *     wp scos ca analyse
	 *     wp scos ca analyse --post-type=product
	 *
	 * @when after_wp_load
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function __invoke( $args, $assoc_args ) {
		$split = static function ( $v ) {
			return array_values( array_filter( array_map( 'trim', explode( ',', (string) $v ) ) ) );
		};
		$dry   = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );

		$result = Content_Analysis::backfill( [
			'post_types' => isset( $assoc_args['post-type'] ) ? $split( $assoc_args['post-type'] ) : [],
			'ids'        => isset( $assoc_args['ids'] ) ? array_map( 'absint', $split( $assoc_args['ids'] ) ) : [],
			'all'        => (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false ),
			'dry_run'    => $dry,
			'progress'   => static function ( $post_id, $status, $len ) {
				WP_CLI::log( sprintf( '%-8d %-14s %-10s %s', $post_id, get_post_type( $post_id ), $status, $len ? $len . ' chars' : '' ) );
			},
		] );

		if ( $dry ) {
			WP_CLI::success( sprintf( '%d posts would be analysed.', $result['candidates'] ) );
			return;
		}
		WP_CLI::log( sprintf(
			'%d analysed: %d now have Markdown, %d still empty, %d failed.',
			$result['candidates'],
			$result['filled'],
			count( $result['still_empty'] ),
			count( $result['failed'] )
		) );
		if ( $result['still_empty'] ) {
			WP_CLI::warning( 'Still empty (the page renders no main content, or the loopback failed): ' . implode( ',', $result['still_empty'] ) );
		}
		WP_CLI::success( 'Done.' );
	}
}
