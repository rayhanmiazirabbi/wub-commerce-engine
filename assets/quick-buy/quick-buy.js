( () => {
	'use strict';

	const cfg = window.wubQuickBuy;
	if ( ! cfg ) {
		return;
	}
	const t = cfg.i18n;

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

	// Add one unit through WooCommerce's own endpoint, then tell mini-cart listeners.
	const addToCart = ( id ) =>
		fetch( cfg.addUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: new URLSearchParams( { product_id: String( id ), quantity: '1' } ),
		} )
			.then( ( res ) => ( res.ok ? res.json() : Promise.reject( res.status ) ) )
			.then( ( data ) => {
				if ( ! data || data.error ) {
					return Promise.reject( data );
				}
				document.body.dispatchEvent( new CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true, detail: { preserveCartData: false } } ) );
				if ( window.jQuery ) {
					window.jQuery( document.body ).trigger( 'added_to_cart', [ data.fragments, data.cart_hash ] );
				}
				return data;
			} );

	const live = el( 'p', 'screen-reader-text' );
	live.setAttribute( 'role', 'status' );
	document.body.append( live );
	const announce = ( message ) => {
		live.textContent = '';
		window.setTimeout( () => {
			live.textContent = message;
		}, 50 );
	};

	// Quick view dialog, built once on first use.
	let dialog = null;
	let body = null;
	const cache = new Map();

	const ensureDialog = () => {
		if ( dialog ) {
			return;
		}
		dialog = el( 'dialog', 'wub-qv' );
		dialog.setAttribute( 'aria-label', t.details );
		const close = el( 'button', 'wub-qv__close', '×' );
		close.type = 'button';
		close.setAttribute( 'aria-label', t.close );
		close.addEventListener( 'click', () => dialog.close() );
		body = el( 'div', 'wub-qv__body' );
		dialog.append( close, body );
		dialog.addEventListener( 'click', ( event ) => {
			if ( event.target === dialog ) {
				dialog.close();
			}
		} );
		document.body.append( dialog );
	};

	const render = ( p ) => {
		body.replaceChildren();
		if ( p.image ) {
			const img = el( 'img', 'wub-qv__img' );
			img.src = p.image;
			img.alt = '';
			body.append( img );
		}
		const info = el( 'div', 'wub-qv__info' );
		const price = el( 'p', 'wub-qv__price', p.price_html ? '' : p.price );
		if ( p.price_html ) {
			// Server-sanitised with wp_kses; keeps WooCommerce's screen-reader-only spans intact.
			price.innerHTML = p.price_html;
		}
		info.append( el( 'h2', 'wub-qv__title', p.title ), price );
		if ( p.rating_count > 0 ) {
			info.append( el( 'p', 'wub-qv__rating', t.rating.replace( '%1$s', p.rating ).replace( '%2$s', p.rating_count ) ) );
		}
		if ( p.excerpt ) {
			info.append( el( 'p', 'wub-qv__excerpt', p.excerpt ) );
		}

		const actions = el( 'div', 'wub-qv__actions' );
		if ( p.can_quick_add ) {
			const add = el( 'button', 'wub-qv__add button', t.add );
			add.type = 'button';
			add.addEventListener( 'click', () => {
				add.disabled = true;
				add.textContent = t.adding;
				addToCart( p.id )
					.then( () => {
						add.textContent = t.added;
						announce( t.added );
					} )
					.catch( () => {
						add.disabled = false;
						add.textContent = t.add;
						announce( t.failed );
					} );
			} );
			actions.append( add );
		} else if ( ! p.in_stock ) {
			actions.append( el( 'p', 'wub-qv__note', t.soldOut ) );
		}
		const link = el( 'a', 'wub-qv__link', p.can_quick_add || ! p.in_stock ? t.details : t.options );
		link.href = p.url;
		actions.append( link );
		info.append( actions );
		body.append( info );
	};

	const openQuickView = ( id, trigger ) => {
		ensureDialog();
		body.replaceChildren( el( 'p', 'wub-qv__loading', t.loading ) );
		dialog.showModal();
		dialog.addEventListener( 'close', () => trigger.focus(), { once: true } );

		const request = cache.get( id ) || fetch( `${ cfg.endpoint }${ cfg.endpoint.includes( '?' ) ? '&' : '?' }id=${ id }` ).then( ( res ) => ( res.ok ? res.json() : Promise.reject( res.status ) ) );
		cache.set( id, request );
		request.then( render ).catch( () => {
			cache.delete( id );
			body.replaceChildren( el( 'p', 'wub-qv__note', t.loadFail ) );
		} );
	};

	document.addEventListener( 'click', ( event ) => {
		const qv = event.target.closest( '.wub-qv-btn[data-product-id]' );
		if ( qv ) {
			openQuickView( Number( qv.dataset.productId ), qv );
			return;
		}
		const qa = event.target.closest( '.wub-qa-btn[data-product-id]' );
		if ( qa && ! qa.disabled ) {
			const label = qa.firstChild.textContent;
			qa.disabled = true;
			qa.firstChild.textContent = t.adding;
			addToCart( Number( qa.dataset.productId ) )
				.then( () => {
					qa.firstChild.textContent = t.added;
					announce( t.added );
				} )
				.catch( () => {
					qa.firstChild.textContent = label;
					announce( t.failed );
				} )
				.finally( () => {
					window.setTimeout( () => {
						qa.disabled = false;
						qa.firstChild.textContent = label;
					}, 2000 );
				} );
		}
	} );

	// Card add-to-cart buttons: mark the ones whose label shows the item is already in the cart
	// (WooCommerce rewrites the label to "N in cart"), so the icon-only button can show a check.
	const syncCartState = ( button ) => {
		const base = ( button.getAttribute( 'title' ) || '' ).trim();
		const now = ( button.textContent || '' ).trim();
		button.classList.toggle( 'wub-in-cart', '' !== base && '' !== now && now !== base );
	};
	if ( 'MutationObserver' in window ) {
		document.querySelectorAll( '.wc-block-product .add_to_cart_button[title]' ).forEach( ( button ) => {
			syncCartState( button );
			new window.MutationObserver( () => syncCartState( button ) ).observe( button, { childList: true, characterData: true, subtree: true } );
		} );
	}

	// Sticky add to cart: appears once the real button is out of view, and forwards to it.
	const bar = document.querySelector( '.wub-sticky' );
	const real = document.querySelector( 'form.cart .single_add_to_cart_button:not(.wub-buy-now)' );
	if ( bar && real ) {
		const form = real.closest( 'form.cart' );
		const button = bar.querySelector( '.wub-sticky__btn' );

		button.addEventListener( 'click', () => {
			const needsOptions = real.disabled || real.classList.contains( 'disabled' ) || real.classList.contains( 'wc-variation-selection-needed' );
			if ( needsOptions ) {
				form.scrollIntoView( { behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'center' } );
				return;
			}
			real.click();
		} );

		if ( 'IntersectionObserver' in window ) {
			new window.IntersectionObserver( ( [ entry ] ) => {
				// Only after scrolling past it: a button below the fold must not trigger the bar.
				bar.hidden = entry.isIntersecting || entry.boundingClientRect.top > 0;
			} ).observe( real );
		}
	}
} )();
