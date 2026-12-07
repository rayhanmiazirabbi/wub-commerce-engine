( () => {
	'use strict';

	const cfg = window.wubBackInStock;
	if ( ! cfg ) {
		return;
	}

	document.querySelectorAll( '.wub-bis__form' ).forEach( ( form ) => {
		const status = form.querySelector( '.wub-bis__status' );
		const submit = form.querySelector( '.wub-bis__submit' );

		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			const data = new FormData( form );
			const email = String( data.get( 'email' ) || '' ).trim();
			if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( email ) ) {
				status.textContent = cfg.i18n.email;
				form.querySelector( '[name="email"]' ).focus();
				return;
			}

			const body = {
				product_id: Number( data.get( 'product_id' ) ),
				variation_id: Number( data.get( 'variation_id' ) || 0 ),
				email,
				website: String( data.get( 'website' ) || '' ),
			};
			submit.disabled = true;
			status.textContent = cfg.i18n.sending;
			try {
				const res = await fetch( cfg.endpoint, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify( body ),
				} );
				const json = await res.json();
				status.textContent = json.message || cfg.i18n.error;
				if ( res.ok ) {
					form.querySelectorAll( 'input:not([type="hidden"]), select' ).forEach( ( field ) => {
						field.disabled = true;
					} );
					return;
				}
			} catch ( error ) {
				status.textContent = cfg.i18n.error;
			}
			submit.disabled = false;
		} );
	} );
} )();
