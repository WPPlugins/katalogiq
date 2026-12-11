/**
 * Katalogiq admin UI: review actions, product meta box and bulk sync.
 *
 * @package Katalogiq
 */
( function ( $, wp, config ) {
	'use strict';

	if ( ! config ) {
		return;
	}

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;

	function post( action, data ) {
		return $.ajax( {
			url: config.ajaxUrl,
			method: 'POST',
			dataType: 'json',
			data: $.extend( { action: action, nonce: config.nonce }, data )
		} );
	}

	function errorText( xhrOrResponse ) {
		var data = xhrOrResponse && xhrOrResponse.responseJSON ? xhrOrResponse.responseJSON.data : ( xhrOrResponse && xhrOrResponse.data );
		if ( data && data.message ) {
			return data;
		}
		return { message: __( 'Something went wrong. Please try again.', 'katalogiq' ) };
	}

	/**
	 * Shows a message (text only, links built with DOM methods).
	 */
	function showMessage( $target, data, type ) {
		var $notice = $( '<div class="notice inline"><p></p></div>' ).addClass( 'notice-' + ( type || 'info' ) );
		var $p = $notice.find( 'p' );
		$p.text( data.message + ' ' );
		if ( data.link ) {
			$( '<a target="_blank" rel="noopener noreferrer"></a>' ).attr( 'href', data.link ).text( __( 'Go to billing', 'katalogiq' ) ).appendTo( $p );
		}
		if ( data.relink ) {
			$( '<a></a>' ).attr( 'href', data.relink ).text( __( 'Reconnect', 'katalogiq' ) ).appendTo( $p );
		}
		$target.empty().append( $notice );
	}

	function messageArea( $card ) {
		var $area = $card.find( '.katalogiq-card-message' );
		if ( ! $area.length ) {
			$area = $( '<div class="katalogiq-card-message" role="status" aria-live="polite"></div>' ).prependTo( $card );
		}
		return $area;
	}

	/* ---------- Approve / reject ---------- */

	$( document ).on( 'click', '.katalogiq-reject-open', function () {
		var $tile = $( this ).closest( '.katalogiq-image' );
		var $form = $tile.find( '.katalogiq-reject-form' );
		$form.prop( 'hidden', false );
		$( this ).attr( 'aria-expanded', 'true' );
		$form.find( 'textarea' ).trigger( 'focus' );
	} );

	$( document ).on( 'click', '.katalogiq-reject-cancel', function () {
		var $tile = $( this ).closest( '.katalogiq-image' );
		$tile.find( '.katalogiq-reject-form' ).prop( 'hidden', true );
		$tile.find( '.katalogiq-reject-open' ).attr( 'aria-expanded', 'false' ).trigger( 'focus' );
	} );

	$( document ).on( 'click', '.katalogiq-approve, .katalogiq-reject, .katalogiq-undo', function () {
		var $button = $( this );
		var $tile = $button.closest( '.katalogiq-image' );
		var $card = $button.closest( '.katalogiq-card' );
		var $buttons = $tile.find( 'button' );

		$buttons.prop( 'disabled', true );
		$tile.addClass( 'is-busy' );

		post( 'katalogiq_approval', {
			post_id: $card.data( 'post-id' ),
			product_id: $card.data( 'product-id' ),
			key: $tile.data( 'key' ),
			approval: $button.data( 'approval' ) || '',
			reason: $tile.find( '.katalogiq-reason' ).val() || ''
		} ).done( function ( response ) {
			if ( ! response || ! response.success ) {
				showMessage( messageArea( $card ), errorText( response ), 'error' );
				$buttons.prop( 'disabled', false );
				$tile.removeClass( 'is-busy' );
				return;
			}
			var $new = $( response.data.html );
			$tile.replaceWith( $new );
			if ( response.data.message ) {
				showMessage( messageArea( $card ), response.data, response.data.warning ? 'warning' : 'success' );
			}
			$new.find( 'button' ).first().trigger( 'focus' );
		} ).fail( function ( xhr ) {
			showMessage( messageArea( $card ), errorText( xhr ), 'error' );
			$buttons.prop( 'disabled', false );
			$tile.removeClass( 'is-busy' );
		} );
	} );

	/* ---------- Product meta box ---------- */

	function loadMetaBox( $box ) {
		post( 'katalogiq_product', { post_id: $box.data( 'post-id' ) } ).done( function ( response ) {
			if ( response && response.success ) {
				$box.html( response.data.html );
			} else {
				showMessage( $box, errorText( response ), 'error' );
			}
		} ).fail( function ( xhr ) {
			showMessage( $box, errorText( xhr ), 'error' );
		} );
	}

	$( function () {
		$( '.katalogiq-metabox' ).each( function () {
			loadMetaBox( $( this ) );
		} );
	} );

	$( document ).on( 'click', '.katalogiq-sync-now', function () {
		var $button = $( this );
		var $box = $button.closest( '.katalogiq-metabox' );
		var $msg = $box.find( '.katalogiq-message' );
		$button.prop( 'disabled', true );
		post( 'katalogiq_sync', { ids: [ $box.data( 'post-id' ) ] } ).done( function ( response ) {
			if ( ! response || ! response.success ) {
				showMessage( $msg, errorText( response ), 'error' );
				$button.prop( 'disabled', false );
				return;
			}
			if ( response.data.stopped ) {
				showMessage( $msg, response.data, 'warning' );
				$button.prop( 'disabled', false );
				return;
			}
			if ( response.data.failed && response.data.failed.length ) {
				showMessage( $msg, {
					/* translators: %s: error message. */
					message: sprintf( __( 'Sync failed: %s', 'katalogiq' ), response.data.failed[ 0 ].error )
				}, 'error' );
				$button.prop( 'disabled', false );
				return;
			}
			loadMetaBox( $box );
		} ).fail( function ( xhr ) {
			showMessage( $msg, errorText( xhr ), 'error' );
			$button.prop( 'disabled', false );
		} );
	} );

	$( document ).on( 'click', '.katalogiq-generate', function () {
		var $button = $( this );
		var $box = $button.closest( '.katalogiq-metabox' );
		var $msg = $box.find( '.katalogiq-message' );
		var postId = $box.data( 'post-id' );
		$button.prop( 'disabled', true );

		post( 'katalogiq_generate', { post_id: postId, dry_run: '1' } ).done( function ( quote ) {
			if ( ! quote || ! quote.success ) {
				showMessage( $msg, errorText( quote ), 'error' );
				$button.prop( 'disabled', false );
				return;
			}
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( quote.data.confirm ) ) {
				$button.prop( 'disabled', false );
				return;
			}
			post( 'katalogiq_generate', { post_id: postId, dry_run: '0' } ).done( function ( response ) {
				if ( response && response.success ) {
					showMessage( $msg, response.data, 'success' );
				} else {
					showMessage( $msg, errorText( response ), 'error' );
				}
				$button.prop( 'disabled', false );
			} ).fail( function ( xhr ) {
				showMessage( $msg, errorText( xhr ), 'error' );
				$button.prop( 'disabled', false );
			} );
		} ).fail( function ( xhr ) {
			showMessage( $msg, errorText( xhr ), 'error' );
			$button.prop( 'disabled', false );
		} );
	} );

	/* ---------- Bulk sync page ---------- */

	$( document ).on( 'click', '.katalogiq-sync-start', function () {
		var $button = $( this );
		var $panel = $button.closest( '.katalogiq-sync' );
		var ids = $panel.data( 'ids' ) || [];
		var total = ids.length;
		var done = 0;
		var totals = { created: 0, updated: 0, unchanged: 0, failed: 0 };
		var $progress = $panel.find( '.katalogiq-progress' );
		var $bar = $progress.find( 'progress' );
		var $text = $progress.find( '.katalogiq-progress__text' );
		var $log = $panel.find( '.katalogiq-sync-log' );

		$button.prop( 'disabled', true );
		$progress.prop( 'hidden', false );

		function summary() {
			return sprintf(
				/* translators: 1: processed, 2: total, 3: created, 4: updated, 5: unchanged, 6: failed. */
				__( '%1$d of %2$d processed: %3$d new, %4$d updated, %5$d unchanged, %6$d failed.', 'katalogiq' ),
				done, total, totals.created, totals.updated, totals.unchanged, totals.failed
			);
		}

		function finish( data, type ) {
			$button.prop( 'disabled', false );
			if ( data ) {
				showMessage( $( '<li></li>' ).appendTo( $log ), data, type );
			}
		}

		function next() {
			if ( ! ids.length ) {
				$text.text( summary() + ' ' + __( 'Done.', 'katalogiq' ) );
				finish();
				return;
			}
			var batch = ids.splice( 0, 50 );
			post( 'katalogiq_sync', { ids: batch } ).done( function ( response ) {
				if ( ! response || ! response.success ) {
					finish( errorText( response ), 'error' );
					return;
				}
				var d = response.data;
				done += batch.length;
				$.each( totals, function ( key ) {
					totals[ key ] += d.counts[ key ] || 0;
				} );
				$bar.val( done );
				$text.text( summary() );
				$.each( d.failed || [], function ( i, row ) {
					$( '<li></li>' ).text( row.name + ': ' + row.error ).appendTo( $log );
				} );
				if ( d.stopped ) {
					finish( d, 'warning' );
					return;
				}
				next();
			} ).fail( function ( xhr ) {
				finish( errorText( xhr ), 'error' );
			} );
		}

		next();
	} );
}( jQuery, window.wp, window.katalogiqAdmin ) );
