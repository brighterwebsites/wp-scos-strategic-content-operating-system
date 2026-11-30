<?php
/**
 * Content Architecture — Intent & Purpose taxonomy migration (v1 → v2, #170)
 *
 * Rewrites stored scos_ca_intent / scos_ca_purpose values to the v2 keys in
 * Meta_Fields. Interface-free: the WP-CLI command (`wp scos ca migrate-taxonomy`)
 * calls it, and so could an ability or REST route.
 *
 * Rules, in order, per post and field:
 *  1. Published posts only, unless include_drafts (then every status except
 *     auto-draft, trash and revisions).
 *  2. Purpose `supporting` on an FAQ → `answer`; any other `supporting` → `guide`.
 *  3. Every other old key → its v2 key via Meta_Fields::legacy_map(), any case.
 *  4. Intent holding a purpose value (e.g. `case-study`) → the post type's
 *     default intent, or `commercial`. Flagged.
 *  5. Unknown value → left alone and flagged UNKNOWN. Never deleted.
 *  6. Empty value → the legacy bw_* value when there is one, else the
 *     CA_Defaults value for the post type.
 *  7. Idempotent: a second run finds nothing to change.
 *  8. The old value is backed up to _scos_ca_{field}_v1 (first run only), so
 *     rollback() can restore it.
 *
 * v1.0 | 2026-11-30
 * v1.1 | 2026-11-30 — Reports go to scos-reports/ beside the web root (mode 700/600), not
 *                      uploads: LiteSpeed ignores .htaccess deny, so uploads/scos-reports was public.
 *
 * @package    SiteEssentials
 * @subpackage Modules\ContentArchitecture
 */

namespace SiteEssentials\Modules\ContentArchitecture;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Taxonomy_Migration {

	const FIELDS = [ 'intent', 'purpose' ];

	const BACKUP_KEYS = [
		'intent'  => '_scos_ca_intent_v1',
		'purpose' => '_scos_ca_purpose_v1',
	];

	const LEGACY_KEYS = [
		'intent'  => 'bw_intent',
		'purpose' => 'bw_purpose',
	];

	const REPORT_DIR = 'scos-reports';

	/**
	 * Decide the new value for one field. Pure: no database access.
	 *
	 * @param string     $field     'intent' or 'purpose'.
	 * @param string     $stored    Current scos_ca_{field} value.
	 * @param string     $legacy    bw_{field} value ('' when none).
	 * @param string     $post_type Post type.
	 * @param array|null $defaults  CA_Defaults::for_post_type() result, or null.
	 * @return array{new: string, rule: string} rule '' = no change; 'UNKNOWN' = flagged, no change.
	 */
	public static function decide( string $field, string $stored, string $legacy, string $post_type, ?array $defaults ): array {
		$value = $stored;
		$rule  = '';

		if ( '' === trim( $value ) ) {
			if ( '' !== trim( $legacy ) ) {
				$value = $legacy;
				$rule  = 'legacy-mirror';
			} else {
				$default = (string) ( $defaults[ $field ] ?? '' );
				return '' === $default
					? [ 'new' => $stored, 'rule' => '' ]
					: [ 'new' => $default, 'rule' => 'backfill' ];
			}
		}

		$new = Meta_Fields::normalise( $field, $value, $post_type );

		if ( '' === $new ) {
			// Rule 4: a purpose value stored as intent.
			if ( 'intent' === $field && '' !== Meta_Fields::normalise( 'purpose', $value, $post_type ) ) {
				$fix = (string) ( $defaults['intent'] ?? '' );
				return [ 'new' => '' !== $fix ? $fix : 'commercial', 'rule' => 'junk-fix' ];
			}
			return [ 'new' => $stored, 'rule' => 'UNKNOWN' ];
		}

		if ( $new === $stored ) {
			return [ 'new' => $stored, 'rule' => '' ];
		}
		if ( '' !== $rule ) {
			return [ 'new' => $new, 'rule' => $rule ];
		}

		$lower = strtolower( trim( $value ) );
		if ( 'purpose' === $field && 'supporting' === $lower && 'faq' === $post_type ) {
			return [ 'new' => $new, 'rule' => 'faq-answer' ];
		}
		return [ 'new' => $new, 'rule' => $lower === $new ? 'case' : 'legacy-map' ];
	}

	/**
	 * Work out every change without writing anything.
	 *
	 * @param array{post_type?: string, include_drafts?: bool} $opts Options.
	 * @return array{rows: array<int, array<string, mixed>>, scanned: int, legacy_posts: int}
	 *         rows: post_id, post_type, status, title, url, field, old, new, rule
	 *         (UNKNOWN and page-in-guide rows are flags, not changes).
	 */
	public static function plan( array $opts = [] ): array {
		$ids  = self::post_ids( $opts );
		$rows = [];
		$legacy_posts = 0;

		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			update_meta_cache( 'post', $chunk );
			foreach ( $chunk as $post_id ) {
				$post = get_post( $post_id );
				if ( ! $post ) {
					continue;
				}
				$defaults   = CA_Defaults::for_post_type( $post->post_type );
				$has_legacy = false;
				$final      = [];

				foreach ( self::FIELDS as $field ) {
					$stored = (string) get_post_meta( $post_id, 'scos_ca_' . $field, true );
					$legacy = (string) get_post_meta( $post_id, self::LEGACY_KEYS[ $field ], true );
					if ( '' !== trim( $legacy ) ) {
						$has_legacy = true;
					}

					$decision        = self::decide( $field, $stored, $legacy, $post->post_type, $defaults );
					$final[ $field ] = 'UNKNOWN' === $decision['rule'] ? '' : $decision['new'];
					if ( '' === $decision['rule'] ) {
						continue;
					}
					$rows[] = self::row( $post, $field, $stored, $decision['new'], $decision['rule'] );
				}

				if ( $has_legacy ) {
					$legacy_posts++;
				}
				// Pages that land in guide are probably miscategorised (phase 2 review).
				if ( 'page' === $post->post_type && 'guide' === ( $final['purpose'] ?? '' ) ) {
					$rows[] = self::row( $post, 'purpose', $final['purpose'], $final['purpose'], 'page-in-guide' );
				}
			}
		}

		return [
			'rows'         => $rows,
			'scanned'      => count( $ids ),
			'legacy_posts' => $legacy_posts,
		];
	}

	/**
	 * Is this plan row a change to write (not a flag)?
	 *
	 * @param array $row Plan row.
	 * @return bool
	 */
	public static function is_change( array $row ): bool {
		return ! in_array( $row['rule'], [ 'UNKNOWN', 'page-in-guide' ], true );
	}

	/**
	 * Write the plan's changes. Backs up each old value first (once).
	 *
	 * @param array $plan plan() result.
	 * @return int Values written.
	 */
	public static function apply( array $plan ): int {
		$written = 0;
		foreach ( $plan['rows'] as $row ) {
			if ( ! self::is_change( $row ) ) {
				continue;
			}
			$post_id = (int) $row['post_id'];
			$field   = $row['field'];
			$backup  = self::BACKUP_KEYS[ $field ];
			if ( ! metadata_exists( 'post', $post_id, $backup ) ) {
				add_post_meta( $post_id, $backup, wp_slash( (string) $row['old'] ), true );
			}
			update_post_meta( $post_id, 'scos_ca_' . $field, $row['new'] );
			$written++;
		}
		return $written;
	}

	/**
	 * Restore every backed-up value and remove the backups.
	 *
	 * @return array<int, array<string, mixed>> Rows restored (old = migrated value, new = restored value).
	 */
	public static function rollback(): array {
		$ids = get_posts( [
			'post_type'      => 'any',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => [
				'relation' => 'OR',
				[ 'key' => self::BACKUP_KEYS['intent'], 'compare' => 'EXISTS' ],
				[ 'key' => self::BACKUP_KEYS['purpose'], 'compare' => 'EXISTS' ],
			],
		] );

		$rows = [];
		Meta_Fields::$raw_writes = true;
		try {
			foreach ( array_chunk( $ids, 500 ) as $chunk ) {
				update_meta_cache( 'post', $chunk );
				foreach ( $chunk as $post_id ) {
					$post = get_post( $post_id );
					foreach ( self::FIELDS as $field ) {
						$backup = self::BACKUP_KEYS[ $field ];
						if ( ! metadata_exists( 'post', $post_id, $backup ) ) {
							continue;
						}
						$old     = (string) get_post_meta( $post_id, $backup, true );
						$current = (string) get_post_meta( $post_id, 'scos_ca_' . $field, true );
						if ( '' === $old ) {
							delete_post_meta( $post_id, 'scos_ca_' . $field );
						} else {
							update_post_meta( $post_id, 'scos_ca_' . $field, wp_slash( $old ) );
						}
						delete_post_meta( $post_id, $backup );
						if ( $post ) {
							$rows[] = self::row( $post, $field, $current, $old, 'rollback' );
						}
					}
				}
			}
		} finally {
			Meta_Fields::$raw_writes = false;
		}
		return $rows;
	}

	/**
	 * Summary: one line per field / old / new / post type / rule, with a count.
	 *
	 * @param array $rows Plan rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function summarise( array $rows ): array {
		$groups = [];
		foreach ( $rows as $row ) {
			$key = implode( '|', [ $row['field'], $row['old'], $row['new'], $row['post_type'], $row['rule'] ] );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = [
					'field'     => $row['field'],
					'old'       => '' === $row['old'] ? '(empty)' : $row['old'],
					'new'       => $row['new'],
					'post_type' => $row['post_type'],
					'rule'      => $row['rule'],
					'count'     => 0,
				];
			}
			$groups[ $key ]['count']++;
		}
		$groups = array_values( $groups );
		usort( $groups, static function ( $a, $b ) {
			return [ $a['field'], $a['rule'], $b['count'] ] <=> [ $b['field'], $b['rule'], $a['count'] ];
		} );
		return $groups;
	}

	/**
	 * Write rows to a CSV in scos-reports/ beside the web root.
	 *
	 * @param array  $rows Rows.
	 * @param string $kind dry-run | executed | rollback.
	 * @return string|\WP_Error File path.
	 */
	public static function write_csv( array $rows, string $kind ) {
		$dir = self::report_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$file = sprintf( '%s/taxonomy-migration-%s-%s-%s.csv', $dir, self::site_slug(), wp_date( 'Ymd-Hi' ), sanitize_key( $kind ) );
		$fh   = fopen( $file, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return new \WP_Error( 'scos_csv', 'Could not write ' . $file );
		}
		$cols = [ 'post_id', 'post_type', 'status', 'title', 'url', 'field', 'old', 'new', 'rule' ];
		fputcsv( $fh, $cols );
		foreach ( $rows as $row ) {
			fputcsv( $fh, array_map( static function ( $c ) use ( $row ) {
				return (string) ( $row[ $c ] ?? '' );
			}, $cols ) );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		@chmod( $file, 0600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		return $file;
	}

	/**
	 * Age in seconds of this site's newest dry-run CSV, or null when there is none.
	 *
	 * @return int|null
	 */
	public static function latest_dry_run_age(): ?int {
		$dir = self::report_dir();
		if ( is_wp_error( $dir ) ) {
			return null;
		}
		$files = glob( sprintf( '%s/taxonomy-migration-%s-*-dry-run.csv', $dir, self::site_slug() ) ) ?: [];
		$newest = 0;
		foreach ( $files as $f ) {
			$newest = max( $newest, (int) filemtime( $f ) );
		}
		return $newest ? time() - $newest : null;
	}

	// ── internals ────────────────────────────────────────────────────────────

	/**
	 * @param array{post_type?: string, include_drafts?: bool} $opts
	 * @return int[]
	 */
	private static function post_ids( array $opts ): array {
		$types = Taxonomies::get_post_types();
		if ( ! empty( $opts['post_type'] ) ) {
			$types = array_values( array_intersect( $types, array_map( 'trim', explode( ',', (string) $opts['post_type'] ) ) ) );
			if ( ! $types ) {
				return [];
			}
		}
		$statuses = ! empty( $opts['include_drafts'] )
			? array_values( array_diff( get_post_stati(), [ 'auto-draft', 'trash', 'inherit' ] ) )
			: [ 'publish' ];

		return array_map( 'intval', get_posts( [
			'post_type'      => $types,
			'post_status'    => $statuses,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		] ) );
	}

	private static function row( \WP_Post $post, string $field, string $old, string $new, string $rule ): array {
		return [
			'post_id'   => $post->ID,
			'post_type' => $post->post_type,
			'status'    => $post->post_status,
			'title'     => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			'url'       => (string) get_permalink( $post ),
			'field'     => $field,
			'old'       => $old,
			'new'       => $new,
			'rule'      => $rule,
		];
	}

	private static function site_slug(): string {
		return sanitize_title( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Where reports are written: scos-reports/ beside the web root (e.g.
	 * /home/<domain>/scos-reports), never inside it. LiteSpeed ignores
	 * .htaccess "Require all denied", so anything under uploads is public.
	 * Filter: scos_reports_dir (absolute path; must be outside ABSPATH).
	 *
	 * @return string|\WP_Error
	 */
	private static function report_dir() {
		$root = untrailingslashit( wp_normalize_path( ABSPATH ) );
		$dir  = (string) apply_filters( 'scos_reports_dir', dirname( $root ) . '/' . self::REPORT_DIR );
		$dir  = untrailingslashit( wp_normalize_path( $dir ) );

		if ( '' === $dir || 0 === strpos( $dir . '/', $root . '/' ) ) {
			return new \WP_Error( 'scos_reports_dir', 'Report directory must be outside the web root: ' . $dir );
		}
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error( 'scos_reports_dir', 'Could not create ' . $dir . '. Set the scos_reports_dir filter to a writable path outside the web root.' );
		}
		@chmod( $dir, 0700 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		return $dir;
	}
}
