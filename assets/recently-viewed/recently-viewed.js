( () => {
	'use strict';

	const cfg = window.wubRecentlyViewed;
	if ( ! cfg ) {
		return;
	}
	const KEY = 'wubRecentlyViewed';

	const read = () => {
		try {
			const list = JSON.parse( window.localStorage.getItem( KEY ) || '[]' );
			return Array.isArray( list ) ? list.filter( Number.isInteger ) : [];
		} catch ( error ) {
			return [];
		}
	};
	const write = ( list ) => {
		try {
			window.localStorage.setItem( KEY, JSON.stringify( list ) );
		} catch ( error ) {
			// Storage blocked or full: the feature simply stays empty.
		}
	};

	// Record the product being viewed, newest first, without duplicates.
	if ( cfg.productId ) {
		write( [ cfg.productId, ...read().filter( ( id ) => id !== cfg.productId ) ].slice( 0, cfg.max ) );
	}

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

	const blocks = document.querySelectorAll( '.wub-rv' );
	if ( ! blocks.length ) {
		return;
	}

	// A block with an empty message (the account tab) shows it instead of staying hidden.
	const showEmpty = () => {
		blocks.forEach( ( block ) => {
			const none = block.querySelector( '.wub-rv__none' );
			if ( none ) {
				none.hidden = false;
				block.hidden = false;
			}
		} );
	};

	const ids = read().filter( ( id ) => id !== cfg.productId );
	if ( ! ids.length ) {
		showEmpty();
		return;
	}

	fetch( `${ cfg.endpoint }${ cfg.endpoint.includes( '?' ) ? '&' : '?' }ids=${ ids.join( ',' ) }` )
		.then( ( res ) => ( res.ok ? res.json() : Promise.reject( res.status ) ) )
		.then( ( { results } ) => {
			if ( ! results.length ) {
				showEmpty();
				return;
			}
			// Drop ids that are no longer public so they do not linger.
			write( [ cfg.productId, ...results.map( ( p ) => p.id ) ].filter( Boolean ).slice( 0, cfg.max ) );

			blocks.forEach( ( block ) => {
				const list = block.querySelector( '.wub-rv__list' );
				results.slice( 0, Number( block.dataset.limit ) || 6 ).forEach( ( product ) => {
					const item = el( 'li', 'wub-rv__item' );
					const link = el( 'a', 'wub-rv__link' );
					link.href = product.url;
					if ( product.image ) {
						const img = el( 'img', 'wub-rv__img' );
						img.src = product.image;
						img.alt = '';
						img.width = 150;
						img.height = 150;
						img.loading = 'lazy';
						link.append( img );
					}
					link.append( el( 'span', 'wub-rv__name', product.title ), el( 'span', 'wub-rv__price', product.price ) );
					item.append( link );
					list.append( item );
				} );
				block.hidden = false;
			} );
		} )
		.catch( () => {} );
} )();
