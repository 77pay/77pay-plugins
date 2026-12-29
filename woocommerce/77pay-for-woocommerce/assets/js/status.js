/* global pay77Status */
( function ( config ) {
	'use strict';
	if ( ! config || new URL( config.url, location.href ).origin !== location.origin ) {
		return;
	}
	const { url, id } = config;
	const key = new URL( location.href ).searchParams.get( 'key' ) || '';
	if ( ! key && ! config.owner ) {
		return;
	}
	let nonce = config.nonce;
	async function poll() {
		const controller = new AbortController();
		const timeout = setTimeout( () => controller.abort(), 30000 );
		let delay = 15;
		try {
			const response = await fetch( url, {
				method: 'POST',
				cache: 'no-store',
				redirect: 'error',
				signal: controller.signal,
				body: new URLSearchParams( { id, key, nonce } ),
			} );
			if ( response.status === 403 || response.status === 404 ) {
				return;
			}
			if ( response.ok ) {
				const result = await response.json();
				nonce = result.nonce || nonce;
				if ( result.done ) {
					location.reload();
					return;
				}
				if ( result.paymentUrl && result.paymentUrl.startsWith( 'https://' ) ) {
					const link = document.querySelector( '.pay77-thankyou .pay77-reopen' );
					if ( link ) {
						link.href = result.paymentUrl;
						link.parentElement.hidden = false;
					}
				}
				if ( result.stop ) {
					return;
				}
				delay = Math.max( 5, Number( result.wait ) || 15 );
			}
		} catch ( error ) {
			// Retry transient network errors after the default delay.
		} finally {
			clearTimeout( timeout );
		}
		setTimeout( poll, Math.min( delay, 86400 ) * 1000 );
	}
	poll();
} )( window.pay77Status );
