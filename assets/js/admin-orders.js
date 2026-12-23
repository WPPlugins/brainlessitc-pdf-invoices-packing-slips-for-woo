/* Open PDF action buttons of the orders list in a new tab. */
( function () {
	'use strict';
	document.querySelectorAll( '.wc-action-button[class*="wc-action-button-bitcpdf-"]' ).forEach( function ( link ) {
		link.setAttribute( 'target', '_blank' );
		link.setAttribute( 'rel', 'noopener' );
	} );
} )();
