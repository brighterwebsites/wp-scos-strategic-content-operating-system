/* global jQuery, scosInlineEdit */
/**
 * SCOS — click-to-edit list table cells (Core\Inline_Edit).
 * v1.0 | 2026-11-30 — #116
 *
 * Click a cell (or its pencil) to open a select / text input in place.
 * Select: change saves, Esc or blur cancels.
 * Text: Enter saves (Ctrl/Cmd+Enter in a textarea), Esc cancels, blur saves if changed.
 * After a save the server's re-rendered cell replaces the old one, and the
 * row's Quick Edit data container is updated so Quick Edit never writes the old value back.
 */
( function ( $ ) {
	'use strict';

	if ( typeof scosInlineEdit === 'undefined' ) {
		return;
	}
	var cfg = scosInlineEdit;
	var $open = null;

	function close( $cell ) {
		$cell.find( '.scos-ie__editor' ).remove();
		$cell.find( '.scos-ie__view, .scos-ie__btn' ).show();
		if ( $open && $open[0] === $cell[0] ) {
			$open = null;
		}
	}

	function syncQuickEdit( column, postId, value ) {
		var sync = ( cfg.columns[ column ] || {} ).qeSync;
		if ( ! sync || ! sync.id ) {
			return;
		}
		var $el = $( '#' + sync.id.replace( '%d', postId ) );
		if ( ! $el.length ) {
			return;
		}
		if ( sync.json ) {
			try {
				var data = JSON.parse( $el.attr( 'data-qe' ) || '{}' );
				data[ sync.json ] = /^\d+$/.test( value ) && sync.int ? parseInt( value, 10 ) : value;
				$el.attr( 'data-qe', JSON.stringify( data ) );
			} catch ( e ) { /* leave it: Quick Edit falls back to its loaded guard */ }
		} else if ( sync.attr ) {
			$el.attr( sync.attr, value );
		}
	}

	function save( $cell, value ) {
		var column = $cell.data( 'col' );
		var postId = $cell.data( 'post' );
		if ( String( value ) === String( $cell.attr( 'data-value' ) ) ) {
			close( $cell );
			return;
		}
		$cell.addClass( 'scos-ie--busy' );
		$cell.find( '.scos-ie__editor :input' ).prop( 'disabled', true );
		$cell.find( '.scos-ie__msg' ).remove();
		$cell.find( '.scos-ie__editor' ).append( '<span class="scos-ie__msg">' + cfg.i18n.saving + '</span>' );

		$.post( cfg.ajaxUrl, {
			action: cfg.action,
			nonce: cfg.nonce,
			post_id: postId,
			column: column,
			value: value
		} ).done( function ( res ) {
			if ( res && res.success ) {
				var $new = $( res.data.html );
				$cell.replaceWith( $new );
				if ( $open && $open[0] === $cell[0] ) {
					$open = null;
				}
				// The cluster / SEO title cells carry the Quick Edit data container
				// themselves; for every other column patch it.
				syncQuickEdit( column, postId, res.data.value );
				return;
			}
			fail( $cell, res && res.data && res.data.message );
		} ).fail( function ( xhr ) {
			var msg = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
			fail( $cell, msg );
		} );
	}

	function fail( $cell, message ) {
		$cell.removeClass( 'scos-ie--busy' );
		$cell.find( '.scos-ie__editor :input' ).prop( 'disabled', false ).trigger( 'focus' );
		$cell.find( '.scos-ie__msg' ).remove();
		$cell.find( '.scos-ie__editor' ).append(
			$( '<span class="scos-ie__msg scos-ie__msg--error"></span>' ).text( message || cfg.i18n.failed )
		);
	}

	function open( $cell ) {
		if ( $open && $open[0] !== $cell[0] ) {
			close( $open );
		}
		if ( $cell.find( '.scos-ie__editor' ).length ) {
			return;
		}
		var column = $cell.data( 'col' );
		var col = cfg.columns[ column ];
		if ( ! col ) {
			return;
		}
		var current = String( $cell.attr( 'data-value' ) || '' );
		var $editor = $( '<div class="scos-ie__editor"></div>' );
		var $input;

		if ( 'select' === col.type ) {
			$input = $( '<select class="scos-ie__input"></select>' );
			$.each( col.options || [], function ( i, opt ) {
				$input.append( $( '<option></option>' ).val( opt[0] ).text( opt[1] ) );
			} );
			$input.val( current );
			if ( $input.val() === null ) {
				$input.val( $input.find( 'option' ).first().val() );
			}
			$input.on( 'change', function () { save( $cell, $input.val() ); } );
			$input.on( 'blur', function () {
				if ( ! $cell.hasClass( 'scos-ie--busy' ) ) { close( $cell ); }
			} );
		} else {
			$input = 'textarea' === col.type
				? $( '<textarea class="scos-ie__input" rows="3"></textarea>' )
				: $( '<input type="text" class="scos-ie__input">' );
			$input.val( current );
			$input.on( 'keydown', function ( e ) {
				if ( 'Enter' === e.key && ( 'textarea' !== col.type || e.ctrlKey || e.metaKey ) ) {
					e.preventDefault();
					save( $cell, $input.val() );
				}
			} );
			$input.on( 'blur', function () {
				if ( ! $cell.hasClass( 'scos-ie--busy' ) && $cell.find( '.scos-ie__editor' ).length ) {
					save( $cell, $input.val() );
				}
			} );
		}

		$input.on( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				e.preventDefault();
				e.stopPropagation();
				close( $cell );
			}
		} );

		$cell.find( '.scos-ie__view, .scos-ie__btn' ).hide();
		$editor.append( $input );
		$cell.append( $editor );
		$open = $cell;
		$input.trigger( 'focus' );
	}

	$( document ).on( 'click', '.scos-ie__btn', function ( e ) {
		e.preventDefault();
		open( $( this ).closest( '.scos-ie' ) );
	} );

	$( document ).on( 'click', '.scos-ie__view', function ( e ) {
		if ( $( e.target ).closest( 'a' ).length ) {
			return; // a link in the cell (pathway page, linked FAQ) still navigates
		}
		open( $( this ).closest( '.scos-ie' ) );
	} );

	// Quick Edit re-renders the row on save: drop any open editor first.
	$( document ).on( 'click', '.editinline', function () {
		if ( $open ) { close( $open ); }
	} );
} )( jQuery );
