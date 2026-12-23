/* global jQuery, wp, bitcpdfSettings */
( function ( $ ) {
	'use strict';

	$( function () {
		$( '.bitcpdf-color' ).wpColorPicker();

		var frame;
		$( '.bitcpdf-media-select' ).on( 'click', function ( event ) {
			event.preventDefault();
			var $wrap = $( this ).closest( '.bitcpdf-media' );
			if ( ! frame ) {
				frame = wp.media( {
					title: bitcpdfSettings.chooseLogo,
					button: { text: bitcpdfSettings.useLogo },
					library: { type: [ 'image/jpeg', 'image/png', 'image/gif' ] },
					multiple: false
				} );
			}
			frame.off( 'select' ).on( 'select', function () {
				var image = frame.state().get( 'selection' ).first().toJSON();
				var url = image.sizes && image.sizes.medium ? image.sizes.medium.url : image.url;
				$wrap.find( '.bitcpdf-media-id' ).val( image.id );
				$wrap.find( '.bitcpdf-logo-preview' ).empty().append( $( '<img />' ).attr( { src: url, alt: '' } ) );
				$wrap.find( '.bitcpdf-media-remove' ).prop( 'hidden', false );
			} );
			frame.open();
		} );

		$( '.bitcpdf-media-remove' ).on( 'click', function ( event ) {
			event.preventDefault();
			var $wrap = $( this ).closest( '.bitcpdf-media' );
			$wrap.find( '.bitcpdf-media-id' ).val( '0' );
			$wrap.find( '.bitcpdf-logo-preview' ).empty();
			$( this ).prop( 'hidden', true );
		} );

		$( '.bitcpdf-reset-form' ).on( 'submit', function ( event ) {
			if ( ! window.confirm( bitcpdfSettings.confirmReset ) ) {
				event.preventDefault();
			}
		} );
	} );
} )( jQuery );
