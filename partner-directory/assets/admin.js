/* global wp, jQuery, partnerDirectoryAdmin */

/**
 * Partner Directory — admin page behaviour.
 *
 * Wires up the add/edit modal and the WP media uploader for the logo field.
 * The form itself is a standard POST to admin-post.php; this file only
 * handles UI state (opening the dialog, populating it for edits, swapping
 * the logo preview, confirming deletes).
 */
( function ( $ ) {
	'use strict';

	var L = window.partnerDirectoryAdmin || {};

	var $dialog = null;
	var $form = null;
	var $title = null;
	var rows = {};
	var mediaFrame = null;

	function openModal( partnerId ) {
		if ( ! $dialog || ! $dialog.length ) {
			return;
		}

		var data = partnerId && rows[ partnerId ] ? rows[ partnerId ] : null;
		resetForm();

		if ( data ) {
			$title.text( L.editLabel || 'Edit Partner' );
			$form.find( 'input[name="partner_id"]' ).val( data.id );
			$form.find( 'input[name="partner_name"]' ).val( data.title || '' );
			$form.find( 'input[name="partner_website"]' ).val( data.website || '' );
			$form.find( 'input[name="partner_logo_alt"]' ).val( data.logoAlt || '' );
			$form.find( 'select[name="partner_category"]' ).val( String( data.category || 0 ) );

			if ( data.logoId && data.logoUrl ) {
				setLogo( data.logoId, data.logoUrl );
			}
		} else {
			$title.text( L.addLabel || 'Add Partner' );
		}

		var node = $dialog[ 0 ];
		if ( typeof node.showModal === 'function' ) {
			node.showModal();
		} else {
			// Very old browsers without <dialog> support — fall back to a
			// plain visible state. Functionality still works, just no scrim.
			node.setAttribute( 'open', 'open' );
		}
	}

	function closeModal() {
		if ( ! $dialog || ! $dialog.length ) {
			return;
		}
		var node = $dialog[ 0 ];
		if ( typeof node.close === 'function' && node.open ) {
			node.close();
		} else {
			node.removeAttribute( 'open' );
		}
	}

	function resetForm() {
		if ( ! $form ) {
			return;
		}
		$form[ 0 ].reset();
		$form.find( 'input[name="partner_id"]' ).val( 0 );
		$form.find( 'input[name="partner_logo_id"]' ).val( 0 );
		clearLogo();
	}

	function setLogo( id, url ) {
		$form.find( 'input[name="partner_logo_id"]' ).val( id );
		$form.find( '[data-pd-logo-preview]' ).attr( 'src', url ).prop( 'hidden', false );
		$form.find( '[data-pd-logo-placeholder]' ).prop( 'hidden', true );
		$form.find( '[data-pd-logo-remove]' ).prop( 'hidden', false );
	}

	function clearLogo() {
		$form.find( 'input[name="partner_logo_id"]' ).val( 0 );
		$form.find( '[data-pd-logo-preview]' ).attr( 'src', '' ).prop( 'hidden', true );
		$form.find( '[data-pd-logo-placeholder]' ).prop( 'hidden', false );
		$form.find( '[data-pd-logo-remove]' ).prop( 'hidden', true );
	}

	function openMediaPicker() {
		if ( ! window.wp || ! wp.media ) {
			return;
		}

		if ( ! mediaFrame ) {
			mediaFrame = wp.media( {
				title: L.mediaTitle || 'Select partner logo',
				button: { text: L.mediaButton || 'Use this logo' },
				library: { type: 'image' },
				multiple: false,
			} );

			mediaFrame.on( 'select', function () {
				var attachment = mediaFrame.state().get( 'selection' ).first().toJSON();
				var url = attachment.sizes && attachment.sizes.thumbnail
					? attachment.sizes.thumbnail.url
					: attachment.url;
				setLogo( attachment.id, url );
			} );
		}

		// A native <dialog> opened with showModal() lives in the browser's
		// top layer, which sits above every z-index — including wp.media's
		// frame. Close it before opening the picker and reopen it once the
		// frame closes so the form state is preserved either way.
		var node = $dialog[ 0 ];
		var wasModal = !! node.open;

		if ( wasModal && typeof node.close === 'function' ) {
			node.close();
		}

		var reopen = function () {
			mediaFrame.off( 'close', reopen );
			if ( wasModal && typeof node.showModal === 'function' ) {
				node.showModal();
			}
		};
		mediaFrame.on( 'close', reopen );

		mediaFrame.open();
	}

	$( function () {
		$dialog = $( '#partner-directory-modal' );
		if ( ! $dialog.length ) {
			return;
		}

		$form  = $dialog.find( 'form' );
		$title = $dialog.find( '#partner-directory-modal-title' );

		// Parse the inline JSON map of partner data.
		var rowsScript = document.getElementById( 'partner-directory-rows' );
		if ( rowsScript ) {
			try {
				rows = JSON.parse( rowsScript.textContent || '{}' );
			} catch ( e ) {
				rows = {};
			}
		}

		$( document ).on( 'click', '[data-pd-open-add]', function ( event ) {
			event.preventDefault();
			openModal( 0 );
		} );

		$( document ).on( 'click', '[data-pd-open-edit]', function ( event ) {
			event.preventDefault();
			var id = $( this ).data( 'pd-open-edit' );
			openModal( parseInt( id, 10 ) );
		} );

		$( document ).on( 'click', '[data-pd-close]', function ( event ) {
			event.preventDefault();
			closeModal();
		} );

		// Click on the dialog backdrop closes (native <dialog>: click bubbles
		// up to the dialog itself when the user clicks outside the form).
		$dialog.on( 'click', function ( event ) {
			if ( event.target === $dialog[ 0 ] ) {
				closeModal();
			}
		} );

		$form.on( 'click', '[data-pd-logo-select]', function ( event ) {
			event.preventDefault();
			openMediaPicker();
		} );

		$form.on( 'click', '[data-pd-logo-remove]', function ( event ) {
			event.preventDefault();
			clearLogo();
		} );

		$( document ).on( 'click', '[data-pd-delete]', function ( event ) {
			var msg = L.confirmDelete || 'Delete this partner?';
			if ( ! window.confirm( msg ) ) {
				event.preventDefault();
			}
		} );
	} );
} )( jQuery );
