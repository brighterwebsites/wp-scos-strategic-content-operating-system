<?php
/**
 * Inline Edit — click-to-edit cells on post list screens (edit.php).
 *
 * Modules register a column once (type, how to read, write and render it).
 * Each registered cell gets a pencil button: a select or text input opens in
 * place and saves through one AJAX action, then the cell is re-rendered by the
 * module's own renderer, so the list and the save path share one source.
 *
 * Saves do not fire save_post (that would re-run every meta box and the social
 * publish hook). Instead `scos_inline_edit_saved` fires and the caches that
 * read these fields are flushed here.
 *
 * Field definition keys:
 *   type        'select' | 'text' | 'textarea'
 *   meta_key    post meta key (or use taxonomy)
 *   taxonomy    taxonomy slug: value is a term ID, 0 removes the term
 *   post_types  callable(): string[] — where the column is shown
 *   options     callable(): array value => label (select, non-taxonomy)
 *   get         callable( $post_id ): string — current stored value (optional)
 *   sanitize    callable( $value ): mixed (optional, text fields)
 *   render      callable( $column, $post_id ): void — echoes the cell content
 *   qe_sync     [ 'id' => 'prefix-%d', 'json' => key ] or [ 'id' => ..., 'attr' => name ]
 *               Quick Edit data container to keep in step after a save.
 *
 * @package SiteEssentials
 * v1.0 | 2026-11-30 — #116.
 */

namespace SiteEssentials\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inline_Edit {

	const AJAX_ACTION = 'scos_inline_edit';
	const NONCE       = 'scos_inline_edit';

	/** @var array<string, array> column => definition */
	private static $fields = [];

	/** @var bool */
	private static $hooked = false;

	/**
	 * Register a click-to-edit column. Safe to call from any module's init.
	 *
	 * @param string $column Column ID as used in manage_{pt}_posts_columns.
	 * @param array  $def    Field definition (see class doc).
	 */
	public static function register_field( $column, array $def ) {
		self::$fields[ $column ] = wp_parse_args(
			$def,
			[
				'type'       => 'select',
				'meta_key'   => '',
				'taxonomy'   => '',
				'post_types' => null,
				'options'    => null,
				'get'        => null,
				'sanitize'   => null,
				'render'     => null,
				'qe_sync'    => null,
			]
		);
		self::init();
	}

	/** Hooks, added once on the first registration. */
	public static function init() {
		if ( self::$hooked ) {
			return;
		}
		self::$hooked = true;
		add_action( 'wp_ajax_' . self::AJAX_ACTION, [ __CLASS__, 'ajax_save' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
	}

	// =========================================================================
	// Rendering
	// =========================================================================

	/**
	 * Echo a cell: the module's own content wrapped in the inline-edit container.
	 * Call this from manage_{pt}_posts_custom_column for a registered column.
	 *
	 * @param string $column  Column ID.
	 * @param int    $post_id Post ID.
	 */
	public static function render_cell( $column, $post_id ) {
		echo self::cell_html( $column, (int) $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}

	/**
	 * @param string $column  Column ID.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function cell_html( $column, $post_id ) {
		$def = self::$fields[ $column ] ?? null;
		if ( ! $def || ! is_callable( $def['render'] ) ) {
			return '';
		}
		ob_start();
		call_user_func( $def['render'], $column, $post_id );
		$inner = (string) ob_get_clean();

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $inner;
		}
		return sprintf(
			'<div class="scos-ie" data-col="%s" data-post="%d" data-value="%s"><div class="scos-ie__view">%s</div><button type="button" class="scos-ie__btn" aria-label="%s"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button></div>',
			esc_attr( $column ),
			$post_id,
			esc_attr( self::current_value( $column, $post_id ) ),
			$inner,
			esc_attr__( 'Edit', 'site-essentials' )
		);
	}

	/**
	 * Stored value for a column, as the editor should show it.
	 *
	 * @param string $column  Column ID.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function current_value( $column, $post_id ) {
		$def = self::$fields[ $column ] ?? null;
		if ( ! $def ) {
			return '';
		}
		if ( is_callable( $def['get'] ) ) {
			return (string) call_user_func( $def['get'], $post_id );
		}
		if ( $def['taxonomy'] ) {
			$terms = wp_get_post_terms( $post_id, $def['taxonomy'], [ 'fields' => 'ids' ] );
			return ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? (string) (int) $terms[0] : '0';
		}
		return (string) get_post_meta( $post_id, $def['meta_key'], true );
	}

	// =========================================================================
	// Save — one entry point for AJAX, and callable from CLI / REST / MCP code
	// =========================================================================

	/**
	 * Validate and save one field on one post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $column  Registered column ID.
	 * @param mixed  $raw     Submitted value (unslashed).
	 * @return array|\WP_Error { value: string, html: string }
	 */
	public static function save( $post_id, $column, $raw ) {
		$post_id = (int) $post_id;
		$def     = self::$fields[ $column ] ?? null;
		$post    = get_post( $post_id );

		if ( ! $def ) {
			return new \WP_Error( 'scos_ie_field', __( 'Unknown field.', 'site-essentials' ) );
		}
		if ( ! $post ) {
			return new \WP_Error( 'scos_ie_post', __( 'Post not found.', 'site-essentials' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'scos_ie_cap', __( 'You cannot edit this post.', 'site-essentials' ) );
		}
		$types = is_callable( $def['post_types'] ) ? (array) call_user_func( $def['post_types'] ) : [];
		if ( ! in_array( $post->post_type, $types, true ) ) {
			return new \WP_Error( 'scos_ie_type', __( 'This field is not used on this post type.', 'site-essentials' ) );
		}

		$value = is_scalar( $raw ) ? (string) $raw : '';

		if ( $def['taxonomy'] ) {
			$term_id = absint( $value );
			if ( $term_id > 0 ) {
				$term = get_term( $term_id, $def['taxonomy'] );
				if ( ! $term || is_wp_error( $term ) ) {
					return new \WP_Error( 'scos_ie_value', __( 'That term no longer exists.', 'site-essentials' ) );
				}
			}
			$set = wp_set_post_terms( $post_id, $term_id > 0 ? [ $term_id ] : [], $def['taxonomy'] );
			if ( is_wp_error( $set ) ) {
				return $set;
			}
		} else {
			if ( 'select' === $def['type'] ) {
				$value   = sanitize_text_field( $value );
				$allowed = array_map( 'strval', array_keys( self::options( $column ) ) );
				if ( '' !== $value && '0' !== $value && ! in_array( $value, $allowed, true ) ) {
					return new \WP_Error( 'scos_ie_value', __( 'That value is not one of the options.', 'site-essentials' ) );
				}
			} elseif ( is_callable( $def['sanitize'] ) ) {
				$value = (string) call_user_func( $def['sanitize'], $value );
			} else {
				$value = 'textarea' === $def['type'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			}

			if ( '' === $value || ( '0' === $value && 'select' === $def['type'] ) ) {
				delete_post_meta( $post_id, $def['meta_key'] );
			} else {
				update_post_meta( $post_id, $def['meta_key'], $value );
			}
		}

		self::after_save( $post_id, $column );

		return [
			'value' => self::current_value( $column, $post_id ),
			'html'  => self::cell_html( $column, $post_id ),
		];
	}

	/** AJAX: nonce, then save() (which checks capability and the value). */
	public static function ajax_save() {
		check_ajax_referer( self::NONCE, 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$column  = isset( $_POST['column'] ) ? sanitize_key( wp_unslash( $_POST['column'] ) ) : '';
		$value   = isset( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised per field in save().

		$result = self::save( $post_id, $column, $value );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ], 400 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Flush what save_post would have flushed for these fields.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $column  Column ID.
	 */
	private static function after_save( $post_id, $column ) {
		clean_post_cache( $post_id );
		if ( class_exists( '\SiteEssentials\Modules\Agentic\Agent_Guide' ) ) {
			\SiteEssentials\Modules\Agentic\Agent_Guide::flush();
		}
		if ( class_exists( '\Brighter_API_Endpoints' ) && method_exists( '\Brighter_API_Endpoints', 'clear_cache' ) ) {
			\Brighter_API_Endpoints::clear_cache();
		}
		// Purpose, intent and SEO meta change the page's schema, CAR and head output.
		do_action( 'litespeed_purge_post', $post_id );

		/**
		 * Fires after an inline list-table edit is saved.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $column  Column ID.
		 */
		do_action( 'scos_inline_edit_saved', $post_id, $column );
	}

	// =========================================================================
	// Options + assets
	// =========================================================================

	/**
	 * Select options for a column, value => label. Taxonomy columns list every term.
	 *
	 * @param string $column Column ID.
	 * @return array
	 */
	public static function options( $column ) {
		$def = self::$fields[ $column ] ?? null;
		if ( ! $def ) {
			return [];
		}
		if ( $def['taxonomy'] ) {
			return [ 0 => __( '— None —', 'site-essentials' ) ] + self::term_options( $def['taxonomy'] );
		}
		return is_callable( $def['options'] ) ? (array) call_user_func( $def['options'] ) : [];
	}

	/**
	 * Hierarchical term list, children indented under their parent.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return array term_id => label
	 */
	private static function term_options( $taxonomy ) {
		$terms = get_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => false, 'orderby' => 'name' ] );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return [];
		}
		$by_parent = [];
		foreach ( $terms as $t ) {
			$by_parent[ (int) $t->parent ][] = $t;
		}
		$out  = [];
		$walk = function ( $parent, $depth ) use ( &$walk, &$out, $by_parent ) {
			foreach ( $by_parent[ $parent ] ?? [] as $t ) {
				$out[ (int) $t->term_id ] = str_repeat( '— ', $depth ) . $t->name;
				$walk( (int) $t->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $out;
	}

	/** Shared JS/CSS plus the option lists for columns used on this screen. */
	public static function enqueue_assets( $hook ) {
		if ( 'edit.php' !== $hook || empty( self::$fields ) ) {
			return;
		}
		$screen    = get_current_screen();
		$post_type = $screen && $screen->post_type ? $screen->post_type : 'post';

		$columns = [];
		foreach ( self::$fields as $column => $def ) {
			$types = is_callable( $def['post_types'] ) ? (array) call_user_func( $def['post_types'] ) : [];
			if ( ! in_array( $post_type, $types, true ) ) {
				continue;
			}
			$cfg = [
				'type'   => $def['taxonomy'] ? 'select' : $def['type'],
				'qeSync' => $def['qe_sync'],
			];
			if ( 'select' === $cfg['type'] ) {
				$opts = [];
				foreach ( self::options( $column ) as $v => $label ) {
					$opts[] = [ (string) $v, wp_strip_all_tags( (string) $label ) ];
				}
				$cfg['options'] = $opts;
			}
			$columns[ $column ] = $cfg;
		}
		if ( empty( $columns ) ) {
			return;
		}

		$base = SITE_ESSENTIALS_URL . 'assets/';
		$path = SITE_ESSENTIALS_PATH . 'assets/';
		if ( ! wp_style_is( 'scos-tokens', 'registered' ) ) {
			wp_register_style( 'scos-tokens', $base . 'css/tokens.css', [], SITE_ESSENTIALS_VERSION );
		}
		wp_enqueue_style( 'scos-inline-edit', $base . 'css/inline-edit.css', [ 'scos-tokens', 'dashicons' ], (string) @filemtime( $path . 'css/inline-edit.css' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wp_enqueue_script( 'scos-inline-edit', $base . 'js/inline-edit.js', [ 'jquery' ], (string) @filemtime( $path . 'js/inline-edit.js' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wp_localize_script(
			'scos-inline-edit',
			'scosInlineEdit',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::NONCE ),
				'columns' => $columns,
				'i18n'    => [
					'saving' => __( 'Saving…', 'site-essentials' ),
					'failed' => __( 'Save failed', 'site-essentials' ),
				],
			]
		);
	}
}
