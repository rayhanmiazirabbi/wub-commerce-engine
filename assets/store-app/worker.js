/* global store */
self.addEventListener( 'fetch', ( event ) => {
	const { request } = event;
	if ( request.method !== 'GET' || request.mode !== 'navigate' ) {
		return;
	}
	event.respondWith( fetch( request ).catch( () => new Response(
		'<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><main><h1>' + store.offline + '</h1></main>',
		{ status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
	) ) );
} );

self.addEventListener( 'push', ( event ) => {
	event.waitUntil( self.registration.showNotification( store.title, { body: store.alert } ) );
} );

self.addEventListener( 'notificationclick', ( event ) => {
	event.notification.close();
	event.waitUntil( self.clients.openWindow( store.account ) );
} );
