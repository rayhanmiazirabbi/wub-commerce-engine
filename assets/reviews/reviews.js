( () => {
	'use strict';

	const cfg = window.wubReviews;
	if ( ! cfg ) {
		return;
	}

	// Delegated: the reviews tab can render after load.
	document.addEventListener( 'click', async ( event ) => {
		const button = event.target.closest( '.wub-rev__helpful' );
		if ( ! button || button.disabled ) {
			return;
		}
		const status = button.parentElement.querySelector( '.wub-rev__count' );
		button.disabled = true;
		try {
			const res = await fetch( cfg.endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( { comment_id: Number( button.dataset.comment ) } ),
			} );
			const json = await res.json();
			if ( ! res.ok ) {
				status.textContent = json.message || cfg.i18n.error;
				return;
			}
			status.textContent = 1 === json.count ? cfg.i18n.one : cfg.i18n.many.replace( '%d', json.count );
		} catch ( error ) {
			status.textContent = cfg.i18n.error;
			button.disabled = false;
		}
	} );
} )();
