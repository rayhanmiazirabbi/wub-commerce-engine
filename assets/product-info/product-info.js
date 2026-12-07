( () => {
	'use strict';

	// Size guide: a native dialog gives the focus trap and Esc to close.
	document.querySelectorAll( '.wub-sg' ).forEach( ( root ) => {
		const dialog = root.querySelector( '.wub-sg__dialog' );
		const open = root.querySelector( '.wub-sg__open' );
		if ( ! dialog || ! open || typeof dialog.showModal !== 'function' ) {
			return;
		}
		open.addEventListener( 'click', () => dialog.showModal() );
		root.querySelector( '.wub-sg__close' ).addEventListener( 'click', () => dialog.close() );
		dialog.addEventListener( 'click', ( event ) => {
			if ( event.target === dialog ) {
				dialog.close();
			}
		} );
	} );
} )();
