( () => {
	'use strict';

	const cfg = window.wubCompare;
	if ( ! cfg ) {
		return;
	}
	const KEY = 'wubCompare';

	const read = () => {
		try {
			const list = JSON.parse( window.localStorage.getItem( KEY ) || '[]' );
			return Array.isArray( list ) ? list.filter( Number.isInteger ).slice( 0, cfg.max ) : [];
		} catch ( error ) {
			return [];
		}
	};
	const write = ( list ) => {
		try {
			window.localStorage.setItem( KEY, JSON.stringify( list ) );
		} catch ( error ) {
			// Storage unavailable: the list just will not persist.
		}
	};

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

	// One polite live region announces adds, removals and the limit.
	const live = el( 'div', 'wub-cmp__live' );
	live.setAttribute( 'role', 'status' );
	live.setAttribute( 'aria-live', 'polite' );
	document.body.append( live );
	const announce = ( message ) => {
		live.textContent = '';
		window.setTimeout( () => {
			live.textContent = message;
		}, 50 );
	};

	let ids = read();
	const changed = () => document.dispatchEvent( new CustomEvent( 'wub:compare', { detail: ids } ) );

	const toggle = ( id ) => {
		if ( ids.includes( id ) ) {
			ids = ids.filter( ( x ) => x !== id );
			announce( cfg.i18n.removed );
		} else if ( ids.length >= cfg.max ) {
			announce( cfg.i18n.full );
			return;
		} else {
			ids = [ ...ids, id ];
			announce( cfg.i18n.added );
		}
		write( ids );
		changed();
	};

	const syncButtons = () => {
		document.querySelectorAll( '.wub-cmp-btn[data-product-id]' ).forEach( ( button ) => {
			const on = ids.includes( Number( button.dataset.productId ) );
			button.setAttribute( 'aria-pressed', String( on ) );
			button.querySelector( '.wub-cmp-btn__label' ).textContent = on ? button.dataset.labelRemove : button.dataset.labelAdd;
		} );
	};

	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '.wub-cmp-btn[data-product-id]' );
		if ( button ) {
			toggle( Number( button.dataset.productId ) );
		}
	} );

	// Table.
	const cell = ( tag, text, scope ) => {
		const node = el( tag, '', text );
		if ( scope ) {
			node.scope = scope;
		}
		return node;
	};

	const buildTable = ( products ) => {
		const t = cfg.i18n;
		const table = el( 'table', 'wub-cmp__table' );

		const head = el( 'tr' );
		head.append( cell( 'td', '' ) );
		products.forEach( ( product ) => {
			const th = el( 'th', 'wub-cmp__head' );
			th.scope = 'col';
			if ( product.image ) {
				const img = el( 'img', 'wub-cmp__img' );
				img.src = product.image;
				img.alt = '';
				img.width = 150;
				img.height = 150;
				img.loading = 'lazy';
				th.append( img );
			}
			const link = el( 'a', 'wub-cmp__name', product.title );
			link.href = product.url;
			const remove = el( 'button', 'wub-cmp__remove', t.remove );
			remove.type = 'button';
			remove.setAttribute( 'aria-label', `${ t.remove }: ${ product.title }` );
			remove.addEventListener( 'click', () => toggle( product.id ) );
			th.append( link, remove );
			head.append( th );
		} );
		const thead = el( 'thead' );
		thead.append( head );

		const rows = [];
		rows.push( [ t.price, ( p ) => p.price ] );
		rows.push( [ t.rating, ( p ) => ( p.rating === null ? t.noRating : t.ratingValue.replace( '%1$s', p.rating ).replace( '%2$s', p.reviews ) ) ] );
		rows.push( [ t.availability, ( p ) => ( p.in_stock ? t.inStock : t.outOfStock ) ] );
		rows.push( [ t.sku, ( p ) => p.sku ] );
		const labels = new Set();
		products.forEach( ( p ) => Object.keys( p.specs ).forEach( ( label ) => labels.add( label ) ) );
		labels.forEach( ( label ) => rows.push( [ label, ( p ) => p.specs[ label ] || '' ] ) );

		const body = el( 'tbody' );
		rows.forEach( ( [ label, get ] ) => {
			const values = products.map( get );
			// Skip rows nobody has a value for instead of showing empty or invented cells.
			if ( values.every( ( v ) => ! v ) ) {
				return;
			}
			const tr = el( 'tr' );
			tr.append( cell( 'th', label, 'row' ) );
			values.forEach( ( v ) => tr.append( cell( 'td', v || '—' ) ) );
			body.append( tr );
		} );

		table.append( thead, body );
		return table;
	};

	const renderTables = async () => {
		const blocks = document.querySelectorAll( '.wub-cmp' );
		if ( ! blocks.length ) {
			return;
		}
		let products = [];
		if ( ids.length ) {
			try {
				const res = await fetch( `${ cfg.endpoint }${ cfg.endpoint.includes( '?' ) ? '&' : '?' }ids=${ ids.join( ',' ) }` );
				products = res.ok ? ( await res.json() ).results : [];
			} catch ( error ) {
				products = [];
			}
		}
		blocks.forEach( ( block ) => {
			const scroll = block.querySelector( '.wub-cmp__scroll' );
			scroll.replaceChildren();
			if ( products.length ) {
				scroll.append( buildTable( products ) );
			}
			scroll.hidden = products.length === 0;
			block.querySelector( '.wub-cmp__empty' ).hidden = products.length > 0;
		} );
	};

	let renderedKey = null;
	document.addEventListener( 'wub:compare', () => {
		syncButtons();
		const key = ids.join( ',' );
		if ( key !== renderedKey ) {
			renderedKey = key;
			renderTables();
		}
	} );

	// Keep several tabs in step.
	window.addEventListener( 'storage', ( event ) => {
		if ( event.key === KEY ) {
			ids = read();
			changed();
		}
	} );

	// Header count badge.
	document.addEventListener( 'wub:compare', ( event ) => {
		const count = ( event.detail || [] ).length;
		document.querySelectorAll( '[data-wub-count="compare"]' ).forEach( ( badge ) => {
			badge.textContent = String( count );
			badge.hidden = count === 0;
		} );
	} );

	changed();
} )();
