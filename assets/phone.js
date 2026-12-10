/* Fairwhirl phone page: shrinks the photo in the browser and sends it to the site. */
( function () {
	'use strict';
	var P = window.fairwhirlPhone || {};
	var file = document.querySelector( '.fwhl-phone-file' );
	var status = document.querySelector( '.fwhl-phone-status' );
	if ( ! file || ! P.token ) {
		return;
	}
	function shrink( f, cb ) {
		var url = URL.createObjectURL( f ), img = new Image();
		img.onload = function () {
			var k = Math.min( 1, 1400 / Math.max( img.width, img.height ) );
			var c = document.createElement( 'canvas' );
			c.width = Math.round( img.width * k );
			c.height = Math.round( img.height * k );
			c.getContext( '2d' ).drawImage( img, 0, 0, c.width, c.height );
			URL.revokeObjectURL( url );
			cb( c.toDataURL( 'image/jpeg', 0.82 ) );
		};
		img.onerror = function () {
			cb( '' );
		};
		img.src = url;
	}
	file.addEventListener( 'change', function () {
		if ( ! file.files || ! file.files[ 0 ] ) {
			return;
		}
		status.textContent = P.text.sending;
		shrink( file.files[ 0 ], function ( data ) {
			if ( ! data ) {
				status.textContent = P.text.error;
				return;
			}
			fetch( P.rest, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( { token: P.token, image: data } ),
			} ).then( function ( r ) {
				return r.json().then( function ( j ) {
					if ( r.ok ) {
						status.textContent = P.text.done;
						document.querySelector( '.fwhl-phone-btn' ).hidden = true;
					} else {
						status.textContent = ( j && j.message ) || P.text.error;
					}
				} );
			} ).catch( function () {
				status.textContent = P.text.error;
			} );
		} );
	} );
}() );
