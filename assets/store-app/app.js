( async () => {
	if ( ! window.isSecureContext || ! ( 'serviceWorker' in navigator ) ) {
		return;
	}
	const { worker, scope } = window.wubStoreApp;
	const existing = await navigator.serviceWorker.getRegistration( scope );
	if ( existing?.active && existing.active.scriptURL !== worker ) {
		return;
	}
	await navigator.serviceWorker.register( worker, { scope } );
	const button = document.querySelector( '[data-wub-push]' );
	if ( ! button || ! window.PushManager || ! window.Notification ) {
		return;
	}
	const registration = await navigator.serviceWorker.ready;
	const manager = registration.pushManager;
	const enable = button.textContent;
	let sub = await manager.getSubscription();
	button.hidden = false;
	button.textContent = sub ? button.dataset.disable : enable;
	button.addEventListener( 'click', async () => {
		button.disabled = true;
		let next;
		try {
			if ( ! sub ) {
				next = await manager.subscribe( { userVisibleOnly: true, applicationServerKey: button.dataset.wubPush } );
			}
			const result = await fetch( button.dataset.endpoint, {
				method: 'POST',
				body: new URLSearchParams( {
					action: 'wub_engine_push',
					nonce: button.dataset.nonce,
					subscription: next ? JSON.stringify( next ) : '',
				} ),
			} );
			if ( ! result.ok || ! ( await result.json() ).success ) {
				await next?.unsubscribe();
				return;
			}
			await sub?.unsubscribe();
			sub = next;
			button.textContent = sub ? button.dataset.disable : enable;
		} finally {
			button.disabled = false;
		}
	} );
} )().catch( () => {} );
