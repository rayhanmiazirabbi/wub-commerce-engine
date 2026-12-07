( () => {
	'use strict';

	const pad = ( n ) => String( n ).padStart( 2, '0' );

	// Countdowns count to the server-provided sale end. They hide when it passes and never restart.
	document.querySelectorAll( '.wub-cd[data-end]' ).forEach( ( root ) => {
		const end = Date.parse( root.dataset.end );
		const out = root.querySelector( '.wub-cd__time' );
		if ( Number.isNaN( end ) || ! out ) {
			return;
		}
		const tick = () => {
			const left = Math.floor( ( end - Date.now() ) / 1000 );
			if ( left <= 0 ) {
				root.hidden = true;
				return false;
			}
			const days = Math.floor( left / 86400 );
			const time = `${ pad( Math.floor( ( left % 86400 ) / 3600 ) ) }:${ pad( Math.floor( ( left % 3600 ) / 60 ) ) }:${ pad( left % 60 ) }`;
			out.textContent = days ? `${ days }d ${ time }` : time;
			return true;
		};
		if ( tick() ) {
			const timer = window.setInterval( () => {
				if ( ! tick() ) {
					window.clearInterval( timer );
				}
			}, 1000 );
		}
	} );

	// Tickers animate only for people who allow motion, and offer a pause control.
	const calm = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	document.querySelectorAll( '.wub-tk' ).forEach( ( root ) => {
		const button = root.querySelector( '.wub-tk__pause' );
		if ( calm || ! button ) {
			return;
		}
		root.dataset.ready = '';
		button.hidden = false;
		button.addEventListener( 'click', () => {
			const paused = root.toggleAttribute( 'data-paused' );
			button.setAttribute( 'aria-pressed', String( paused ) );
		} );
	} );

	// Popups show once per period after a delay, in a native dialog (focus trap and Esc included).
	document.querySelectorAll( '.wub-pop' ).forEach( ( dialog ) => {
		if ( typeof dialog.showModal !== 'function' ) {
			return;
		}
		const key = `wubPromo:${ dialog.dataset.key }`;
		const days = Number( dialog.dataset.days ) || 7;
		try {
			const hiddenUntil = Number( window.localStorage.getItem( key ) );
			if ( hiddenUntil && hiddenUntil > Date.now() ) {
				return;
			}
		} catch ( error ) {
			// Storage blocked: show once per page load.
		}
		dialog.addEventListener( 'close', () => {
			try {
				window.localStorage.setItem( key, String( Date.now() + days * 86400000 ) );
			} catch ( error ) {
				// Nothing to remember.
			}
		} );
		dialog.querySelector( '.wub-pop__close' ).addEventListener( 'click', () => dialog.close() );
		dialog.addEventListener( 'click', ( event ) => {
			if ( event.target === dialog ) {
				dialog.close();
			}
		} );
		const copy = dialog.querySelector( '.wub-pop__copy' );
		if ( copy && navigator.clipboard ) {
			copy.addEventListener( 'click', () => {
				navigator.clipboard.writeText( dialog.querySelector( 'code' ).textContent ).then(
					() => {
						copy.textContent = '✓';
					},
					() => {}
				);
			} );
		} else if ( copy ) {
			copy.hidden = true;
		}
		window.setTimeout( () => {
			// Never stack on another open dialog (quick view, search).
			if ( ! document.querySelector( 'dialog[open]' ) ) {
				dialog.showModal();
			}
		}, ( Number( dialog.dataset.delay ) || 0 ) * 1000 );
	} );
} )();
