( () => {
	'use strict';

	const cfg = window.wubWishlist;
	if ( ! cfg ) {
		return;
	}
	const KEY = 'wubWishlist';
	const url = ( path = '', query = '' ) => `${ cfg.endpoint }${ path }${ query ? ( cfg.endpoint.includes( '?' ) ? '&' : '?' ) + query : '' }`;

	// Local (guest) storage.
	const readLocal = () => {
		try {
			const list = JSON.parse( window.localStorage.getItem( KEY ) || '[]' );
			return Array.isArray( list ) ? list.filter( Number.isInteger ) : [];
		} catch ( error ) {
			return [];
		}
	};
	const writeLocal = ( list ) => {
		try {
			if ( list.length ) {
				window.localStorage.setItem( KEY, JSON.stringify( list ) );
			} else {
				window.localStorage.removeItem( KEY );
			}
		} catch ( error ) {
			// Storage unavailable: guests cannot save, buttons report the error.
			throw error;
		}
	};

	const api = async ( path, options = {}, query = '' ) => {
		const headers = { 'Content-Type': 'application/json' };
		if ( cfg.nonce ) {
			headers[ 'X-WP-Nonce' ] = cfg.nonce;
		}
		const res = await fetch( url( path, query ), { credentials: 'same-origin', headers, ...options } );
		if ( ! res.ok ) {
			throw new Error( String( res.status ) );
		}
		return res.json();
	};

	let ids = [];
	const changed = () => document.dispatchEvent( new CustomEvent( 'wub:wishlist', { detail: ids } ) );

	const load = async () => {
		if ( cfg.loggedIn ) {
			const local = readLocal();
			// Fold anything saved as a guest into the account, then forget the local copy.
			const data = local.length
				? await api( '/merge', { method: 'POST', body: JSON.stringify( { ids: local } ) } )
				: await api( '', {}, 'fields=ids' );
			if ( local.length ) {
				writeLocal( [] );
			}
			ids = data.ids;
		} else {
			ids = readLocal();
		}
		changed();
	};

	const toggle = async ( id ) => {
		const saved = ids.includes( id );
		const previous = ids;
		ids = saved ? ids.filter( ( x ) => x !== id ) : [ id, ...ids ];
		changed();
		try {
			if ( cfg.loggedIn ) {
				const data = await api( '', { method: 'POST', body: JSON.stringify( { id, action: saved ? 'remove' : 'add' } ) } );
				ids = data.ids;
			} else {
				writeLocal( ids );
			}
		} catch ( error ) {
			ids = previous;
			window.alert( cfg.i18n.error ); // eslint-disable-line no-alert
		}
		changed();
	};

	// Buttons.
	const syncButtons = () => {
		document.querySelectorAll( '.wub-wl-btn[data-product-id]' ).forEach( ( button ) => {
			const on = ids.includes( Number( button.dataset.productId ) );
			button.setAttribute( 'aria-pressed', String( on ) );
			button.querySelector( '.wub-wl-btn__label' ).textContent = on ? button.dataset.labelRemove : button.dataset.labelAdd;
		} );
	};
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '.wub-wl-btn[data-product-id]' );
		if ( button ) {
			toggle( Number( button.dataset.productId ) );
		}
	} );

	// List block.
	const el = ( tag, className, text ) => {
		const node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	};
	const renderLists = async () => {
		const lists = document.querySelectorAll( '.wub-wl' );
		if ( ! lists.length ) {
			return;
		}
		let results = [];
		if ( ids.length ) {
			try {
				const data = await api( '', {}, cfg.loggedIn ? '' : `ids=${ ids.join( ',' ) }` );
				results = data.results;
			} catch ( error ) {
				results = [];
			}
		}
		lists.forEach( ( block ) => {
			const list = block.querySelector( '.wub-wl__list' );
			list.replaceChildren();
			results.forEach( ( product ) => {
				const item = el( 'li', 'wub-wl__item' );
				const link = el( 'a', 'wub-wl__link' );
				link.href = product.url;
				if ( product.image ) {
					const img = el( 'img', 'wub-wl__img' );
					img.src = product.image;
					img.alt = '';
					img.width = 150;
					img.height = 150;
					img.loading = 'lazy';
					link.append( img );
				}
				link.append( el( 'span', 'wub-wl__name', product.title ), el( 'span', 'wub-wl__price', product.price ) );
				const remove = el( 'button', 'wub-wl__remove', cfg.i18n.remove );
				remove.type = 'button';
				remove.setAttribute( 'aria-label', `${ cfg.i18n.remove }: ${ product.title }` );
				remove.addEventListener( 'click', () => toggle( product.id ) );
				item.append( link, remove );
				list.append( item );
			} );
			block.querySelector( '.wub-wl__empty' ).hidden = results.length > 0;
		} );
	};

	let renderedKey = null;
	document.addEventListener( 'wub:wishlist', () => {
		syncButtons();
		// Re-fetch rows only when membership changes, not on every sync.
		const key = ids.join( ',' );
		if ( key !== renderedKey ) {
			renderedKey = key;
			renderLists();
		}
	} );

	// Header count badge.
	document.addEventListener( 'wub:wishlist', ( event ) => {
		const count = ( event.detail || [] ).length;
		document.querySelectorAll( '[data-wub-count="wishlist"]' ).forEach( ( badge ) => {
			badge.textContent = String( count );
			badge.hidden = count === 0;
		} );
	} );

	load().catch( () => {
		ids = cfg.loggedIn ? [] : readLocal();
		changed();
	} );
} )();
