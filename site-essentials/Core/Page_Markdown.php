<?php
/**
 * Page Markdown — the stored, readable text of a published page.
 *
 * Builder pages keep their body out of post_content, so agents, site search
 * and AI prompts read the Markdown rendered from the live page instead
 * (scos_ca_content_md). Content Architecture writes that Markdown when it
 * analyses a post. This class is the shared way to read it, and it fills the
 * gap when that module is off or has not reached a post yet:
 *
 *   - get( $id )        the stored Markdown, or ''.
 *   - get( $id, true )  the same, rendering and storing it first when there is
 *                       none. One attempt per post per RETRY_AFTER, so a public
 *                       caller can't make the site fetch a page over and over.
 *   - After a save, when Content Architecture isn't analysing posts, the
 *     Markdown is rendered again by a single cron event.
 *
 * A failed render never replaces Markdown that is already stored.
 *
 * @package    SiteEssentials
 * @subpackage Core
 *
 * v1.0 | 2026-12-10
 */

declare( strict_types=1 );

namespace SiteEssentials\Core;

use SiteEssentials\Modules\ContentArchitecture\Content_Analysis;
use SiteEssentials\Modules\ContentArchitecture\Rendered_Content_Extractor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Page_Markdown {

	/** Post meta holding the rendered Markdown. Owned by Content Architecture. */
	const META = 'scos_ca_content_md';

	/** Post meta: Unix time of the last render attempted from a read. */
	const ATTEMPT_META = 'scos_ca_md_attempted';

	/** Seconds before a read may try to render the same post again. */
	const RETRY_AFTER = 600;

	/** Single cron event that renders one post again after a save. */
	const CRON_EVENT = 'se_page_markdown_refresh';

	public static function init(): void {
		add_action( 'save_post', [ __CLASS__, 'on_save_post' ], 10, 2 );
		add_action( 'updated_post_meta', [ __CLASS__, 'on_post_meta_saved' ], 10, 3 );
		add_action( 'added_post_meta', [ __CLASS__, 'on_post_meta_saved' ], 10, 3 );
		add_action( self::CRON_EVENT, [ __CLASS__, 'refresh' ], 10, 1 );
	}

	/**
	 * The stored Markdown for a post.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $render  Render and store it when there is none.
	 * @return string Markdown, or '' when there is none.
	 */
	public static function get( int $post_id, bool $render = false ): string {
		$markdown = trim( (string) get_post_meta( $post_id, self::META, true ) );
		if ( '' !== $markdown || ! $render ) {
			return $markdown;
		}

		$last = (int) get_post_meta( $post_id, self::ATTEMPT_META, true );
		if ( $last && ( time() - $last ) < self::RETRY_AFTER ) {
			return '';
		}
		// Stamp first, so requests arriving during the render don't start their own.
		update_post_meta( $post_id, self::ATTEMPT_META, time() );

		return self::render( $post_id );
	}

	/**
	 * Render a post's public page to Markdown and store it.
	 *
	 * @param int $post_id Post ID.
	 * @return string The new Markdown, or '' when the render failed (stored Markdown is kept).
	 */
	public static function render( int $post_id ): string {
		if ( ! class_exists( Rendered_Content_Extractor::class ) ) {
			return '';
		}

		try {
			$markdown = trim( (string) Rendered_Content_Extractor::get_markdown( $post_id ) );
		} catch ( \Throwable $e ) {
			error_log( 'SCOS page markdown: render failed for post ' . $post_id . ': ' . $e->getMessage() );
			return '';
		}

		if ( '' !== $markdown ) {
			update_post_meta( $post_id, self::META, $markdown );
		}
		return $markdown;
	}

	/**
	 * Cron worker: render a saved post again from its live page.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function refresh( $post_id ): void {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return;
		}

		if ( class_exists( Rendered_Content_Extractor::class ) ) {
			Rendered_Content_Extractor::forget( $post_id );
		}
		delete_post_meta( $post_id, self::ATTEMPT_META );
		self::render( $post_id );
	}

	/**
	 * save_post: queue a fresh render when Content Architecture won't do it.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public static function on_save_post( $post_id, $post ): void {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		self::queue_refresh( (int) $post_id, $post );
	}

	/**
	 * The builder saves its layout as post meta, sometimes without a save_post.
	 *
	 * @param int    $meta_id  Meta row ID.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 */
	public static function on_post_meta_saved( $meta_id, $post_id, $meta_key ): void {
		if ( '_breakdance_data' !== $meta_key ) {
			return;
		}
		self::queue_refresh( (int) $post_id, get_post( (int) $post_id ) );
	}

	/**
	 * @param int           $post_id Post ID.
	 * @param \WP_Post|null $post    Post object.
	 */
	private static function queue_refresh( int $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			return;
		}
		// Only posts that already have Markdown or have been asked for: a site
		// nobody reads this way does no extra work.
		if ( ! metadata_exists( 'post', $post_id, self::META ) && ! metadata_exists( 'post', $post_id, self::ATTEMPT_META ) ) {
			return;
		}
		// Content Architecture analyses this post type on save and writes the Markdown itself.
		if ( self::analysis_covers( $post->post_type ) ) {
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_EVENT, [ $post_id ] ) ) {
			wp_schedule_single_event( time() + 30, self::CRON_EVENT, [ $post_id ] );
		}
	}

	/** Whether Content Architecture's analysis is running and covers this post type. */
	private static function analysis_covers( string $post_type ): bool {
		if ( false === has_action( 'save_post', [ Content_Analysis::class, 'on_save_post' ] ) ) {
			return false;
		}
		$taxonomies = '\\SiteEssentials\\Modules\\ContentArchitecture\\Taxonomies';
		return class_exists( $taxonomies ) && in_array( $post_type, (array) $taxonomies::get_post_types(), true );
	}
}
