/* Optimax Sitemap: refreshes the status box while a crawl runs. */
( function () {
	var boxes = document.querySelectorAll( '[data-optimax-status]' );
	if ( ! boxes.length || ! window.OptimaxSitemap ) {
		return;
	}

	function running() {
		return !! document.querySelector( '[data-optimax-status] [data-running="1"]' );
	}

	function check() {
		if ( ! running() ) {
			return;
		}
		var body = new URLSearchParams( { action: 'optimax_sitemap_status', _ajax_nonce: window.OptimaxSitemap.nonce } );
		fetch( window.OptimaxSitemap.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( res && res.success ) {
					boxes.forEach( function ( box ) { box.innerHTML = res.data.html; } );
				}
			} )
			.catch( function () {} )
			.then( function () { setTimeout( check, 5000 ); } );
	}

	setTimeout( check, 3000 );
} )();
