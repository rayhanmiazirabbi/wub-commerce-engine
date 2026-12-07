( () => {
	'use strict';

	const cfg = window.wubInstantSearch;
	if ( ! cfg ) {
		return;
	}

	const FORMS = '.wub-product-search form, form.woocommerce-product-search, form[role="search"]:has(input[name="post_type"][value="product"])';
	const cache = new Map();
	let uid = 0;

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

	const init = ( form ) => {
		const input = form.querySelector( 'input[name="s"]' );
		if ( ! input || form.dataset.wubInstant ) {
			return;
		}
		form.dataset.wubInstant = '1';
		const id = `wub-is-${ ++uid }`;

		const list = el( 'ul', 'wub-is__list' );
		list.id = id;
		list.setAttribute( 'role', 'listbox' );
		list.hidden = true;
		const status = el( 'div', 'wub-is__status' );
		status.setAttribute( 'role', 'status' );
		status.setAttribute( 'aria-live', 'polite' );
		form.classList.add( 'wub-is' );
		form.append( list, status );

		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-controls', id );
		input.setAttribute( 'aria-expanded', 'false' );
		input.setAttribute( 'autocomplete', 'off' );

		let timer;
		let controller;
		let active = -1;

		const options = () => Array.from( list.querySelectorAll( '[role="option"]' ) );
		const close = () => {
			list.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
			active = -1;
		};
		const highlight = ( index ) => {
			const items = options();
			items.forEach( ( item, i ) => item.setAttribute( 'aria-selected', String( i === index ) ) );
			active = index;
			if ( index >= 0 ) {
				input.setAttribute( 'aria-activedescendant', items[ index ].id );
				items[ index ].scrollIntoView( { block: 'nearest' } );
			} else {
				input.removeAttribute( 'aria-activedescendant' );
			}
		};

		const render = ( results, term ) => {
			list.replaceChildren();
			results.forEach( ( product, i ) => {
				const item = el( 'li', 'wub-is__item' );
				item.setAttribute( 'role', 'option' );
				item.id = `${ id }-${ i }`;
				item.setAttribute( 'aria-selected', 'false' );
				const link = el( 'a', 'wub-is__link' );
				link.href = product.url;
				link.tabIndex = -1;
				if ( product.image ) {
					const img = el( 'img', 'wub-is__img' );
					img.src = product.image;
					img.alt = '';
					img.width = 48;
					img.height = 48;
					img.loading = 'lazy';
					link.append( img );
				}
				const text = el( 'span', 'wub-is__text' );
				text.append( el( 'span', 'wub-is__title', product.title ) );
				text.append( el( 'span', 'wub-is__price', product.in_stock ? product.price : `${ product.price } · ${ cfg.i18n.outOf }` ) );
				link.append( text );
				item.append( link );
				list.append( item );
			} );
			if ( results.length ) {
				const all = el( 'li', 'wub-is__all' );
				all.setAttribute( 'role', 'option' );
				all.id = `${ id }-all`;
				all.setAttribute( 'aria-selected', 'false' );
				const link = el( 'a', 'wub-is__link', cfg.i18n.viewAll );
				link.href = `${ form.action }${ form.action.includes( '?' ) ? '&' : '?' }s=${ encodeURIComponent( term ) }&post_type=product`;
				link.tabIndex = -1;
				all.append( link );
				list.append( all );
			}
			list.hidden = results.length === 0;
			input.setAttribute( 'aria-expanded', String( results.length > 0 ) );
			active = -1;
			status.textContent = results.length ? cfg.i18n.found.replace( '%d', String( results.length ) ) : cfg.i18n.none;
		};

		const run = async ( term ) => {
			if ( cache.has( term ) ) {
				render( cache.get( term ), term );
				return;
			}
			controller?.abort();
			controller = new AbortController();
			try {
				const res = await fetch( `${ cfg.endpoint }${ cfg.endpoint.includes( '?' ) ? '&' : '?' }q=${ encodeURIComponent( term ) }`, { signal: controller.signal } );
				if ( ! res.ok ) {
					throw new Error( String( res.status ) );
				}
				const data = await res.json();
				cache.set( term, data.results );
				render( data.results, term );
			} catch ( error ) {
				if ( error.name !== 'AbortError' ) {
					close();
					status.textContent = cfg.i18n.error;
				}
			}
		};

		input.addEventListener( 'input', () => {
			clearTimeout( timer );
			const term = input.value.trim();
			if ( term.length < cfg.minLength ) {
				controller?.abort();
				close();
				status.textContent = '';
				return;
			}
			timer = setTimeout( () => run( term ), 200 );
		} );

		input.addEventListener( 'keydown', ( event ) => {
			const items = options();
			if ( event.key === 'Escape' ) {
				close();
			} else if ( event.key === 'ArrowDown' && items.length ) {
				event.preventDefault();
				highlight( ( active + 1 ) % items.length );
			} else if ( event.key === 'ArrowUp' && items.length ) {
				event.preventDefault();
				highlight( active <= 0 ? items.length - 1 : active - 1 );
			} else if ( event.key === 'Enter' && active >= 0 ) {
				event.preventDefault();
				items[ active ].querySelector( 'a' ).click();
			}
		} );

		document.addEventListener( 'click', ( event ) => {
			if ( ! form.contains( event.target ) ) {
				close();
			}
		} );
		form.addEventListener( 'focusout', ( event ) => {
			if ( event.relatedTarget && ! form.contains( event.relatedTarget ) ) {
				close();
			}
		} );
	};

	document.querySelectorAll( FORMS ).forEach( init );
} )();
