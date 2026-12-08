( () => {
	'use strict';

	const cfg = window.wubProductQA;
	if ( ! cfg ) {
		return;
	}

	document.querySelectorAll( '.wub-qa__form' ).forEach( ( form ) => {
		const status = form.querySelector( '.wub-qa__status' );
		const submit = form.querySelector( '.wub-qa__submit' );

		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			const data = new FormData( form );
			const body = {
				product_id: Number( data.get( 'product_id' ) ),
				name: String( data.get( 'name' ) || '' ).trim(),
				email: String( data.get( 'email' ) || '' ).trim(),
				question: String( data.get( 'question' ) || '' ).trim(),
				website: String( data.get( 'website' ) || '' ),
			};
			if ( ! body.name || ! body.question || ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( body.email ) ) {
				status.textContent = cfg.i18n.missing;
				return;
			}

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
					form.reset();
					return;
				}
			} catch ( error ) {
				status.textContent = cfg.i18n.error;
			}
			submit.disabled = false;
		} );
	} );
} )();
