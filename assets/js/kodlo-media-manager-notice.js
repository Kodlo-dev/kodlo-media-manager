/**
 * Persists dismissal of the Kodlo Media Manager installation notice.
 */
( function( $ ) {
	'use strict';

	if ( typeof KODLO_MEDIA_MANAGER_NOTICE === 'undefined' ) {
		return;
	}

	$( document ).on( 'click', '#kodlo-media-manager-install-notice .notice-dismiss', function() {
		$.post( KODLO_MEDIA_MANAGER_NOTICE.ajax, {
			action: 'kodlo_media_manager_dismiss_install_notice',
			_wpnonce: KODLO_MEDIA_MANAGER_NOTICE.nonce
		} );
	} );
} )( jQuery );
