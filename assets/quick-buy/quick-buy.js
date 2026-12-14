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

	// Add items through WooCommerce's own endpoint, then tell mini-cart listeners.
	const addToCart = ( id, quantity = 1 ) =>
		fetch( cfg.addUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: new URLSearchParams( { product_id: String( id ), quantity: String( quantity ) } ),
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

	const cartControls = ( actions, product, p = product, fields = [], selection = {} ) => {
		const min = Number( p.min_qty ) || 1;
		const max = p.is_sold_individually === 'yes' ? 1 : Number( p.max_qty );
		const stepper = el( 'div', 'wub-qv__qty' );
		const count = el( 'output', '', '1' );
		count.setAttribute( 'aria-label', t.quantity );
		const minus = el( 'button', '', '−' );
		const plus = el( 'button', '', '+' );
		minus.setAttribute( 'aria-label', t.less );
		plus.setAttribute( 'aria-label', t.more );
		const update = ( value ) => {
			count.value = String( value );
			minus.disabled = value <= min;
			plus.disabled = max > 0 && value >= max;
		};
		minus.onclick = () => update( Number( count.value ) - 1 );
		plus.onclick = () => update( Number( count.value ) + 1 );
		update( min );
		stepper.append( minus, count, plus );
		if ( max !== min ) {
			actions.append( stepper );
		}
		const add = el( 'button', 'wub-qv__add button', t.add );
		add.type = 'button';
		add.addEventListener( 'click', () => {
			// WooCommerce's classic AJAX handler drops wildcard attribute values.
			if ( p.attributes && Object.values( p.attributes ).includes( '' ) ) {
				const form = el( 'form' );
				form.method = 'post';
				form.action = product.url;
				const data = { ...selection, 'add-to-cart': product.id, variation_id: p.variation_id, quantity: count.value };
				for ( const [ name, value ] of Object.entries( data ) ) {
					const input = el( 'input' );
					Object.assign( input, { type: 'hidden', name, value } );
					form.append( input );
				}
				actions.append( form );
				form.submit();
				return;
			}
			add.disabled = true;
			fields.forEach( ( field ) => field.disabled = true );
			add.textContent = t.adding;
			minus.disabled = plus.disabled = true;
			addToCart( p.variation_id || p.id, count.value )
				.then( () => {
					add.textContent = t.added;
					announce( t.added );
				} )
				.catch( () => {
					update( Number( count.value ) );
					add.disabled = false;
					add.textContent = t.add;
					actions.append( el( 'p', 'wub-qv__note', t.failed ) );
					announce( t.failed );
				} )
				.finally( () => fields.forEach( ( field ) => field.disabled = false ) );
		} );
		actions.append( add );
	};

	const variationOptions = ( product, info, price, actions ) => {
		const options = el( 'div', 'wub-qv__options' );
		const image = body.querySelector( 'img' );
		const basePrice = price.innerHTML;
		const matches = new Map();
		const fields = product.options.map( ( attribute ) => {
			const label = el( 'label', '', attribute.label );
			const select = el( 'select' );
			select.name = attribute.name;
			select.add( new Option( t.choose, '' ) );
			for ( const [ value, name ] of attribute.choices ) {
				select.add( new Option( name, value, false, String( value ) === attribute.default ) );
			}
			label.append( select );
			options.append( label );
			return select;
		} );
		info.append( options );

		let pending;
		const match = async () => {
			pending?.abort();
			price.innerHTML = basePrice;
			if ( image ) {
				image.src = product.image;
			}
			actions.replaceChildren();
			if ( fields.some( ( field ) => ! field.value ) ) {
				const button = el( 'button', 'wub-qv__add button', t.options );
				button.disabled = true;
				actions.append( button );
				return;
			}

			const selection = Object.fromEntries( fields.map( ( field ) => [ field.name, field.value ] ) );
			pending = new AbortController();
			const { signal } = pending;
			const loader = el( 'div', 'wub-qv__bone' );
			loader.append( el( 'span', 'screen-reader-text', t.loading ) );
			actions.append( loader );
			try {
				const params = new URLSearchParams( { product_id: product.id, ...selection } );
				const key = params.toString();
				if ( ! matches.has( key ) ) {
					const response = await fetch( cfg.matchUrl, { method: 'POST', body: params, signal } );
					if ( ! response.ok ) {
						throw new Error();
					}
					matches.set( key, await response.json() );
				}
				const variation = matches.get( key );
				if ( signal.aborted || ! options.isConnected ) {
					return;
				}
				actions.replaceChildren();
				if ( ! variation || ! variation.variation_is_visible ) {
					actions.textContent = t.noMatch;
					return;
				}
				if ( variation.price_html ) {
					price.innerHTML = variation.price_html;
				}
				if ( image && variation.image?.src ) {
					image.src = variation.image.src;
				}
				if ( ! variation.is_in_stock || ! variation.is_purchasable || ! variation.variation_is_active ) {
					actions.textContent = variation.is_in_stock ? t.noMatch : t.soldOut;
					return;
				}
				cartControls( actions, product, variation, fields, selection );
			} catch {
				if ( ! signal.aborted ) {
					actions.textContent = t.loadFail;
				}
			}
		};
		options.addEventListener( 'change', match );
		match();
	};

	const render = ( p ) => {
		body.replaceChildren();
		if ( p.image ) {
			const img = el( 'img', 'wub-qv__img' );
			const media = el( 'div', 'wub-qv__media wub-qv__bone' );
			img.onload = () => media.classList.remove( 'wub-qv__bone' );
			img.onerror = () => media.remove();
			img.src = p.image;
			img.alt = '';
			media.append( img );
			body.append( media );
		}
		const info = el( 'div', 'wub-qv__info' );
		const price = el( 'p', 'wub-qv__price', p.price_html ? '' : p.price );
		if ( p.price_html ) {
			// Server-sanitised with wp_kses; keeps WooCommerce's screen-reader-only spans intact.
			price.innerHTML = p.price_html;
		}
		info.append( el( 'h2', 'wub-qv__title', p.title ) );
		if ( p.sku ) {
			info.append( el( 'p', 'wub-qv__meta', t.sku + ': ' + p.sku ) );
		}
		if ( p.rating_count > 0 ) {
			info.append( el( 'p', 'wub-qv__rating', t.rating.replace( '%1$s', p.rating ).replace( '%2$s', p.rating_count ) ) );
		}
		info.append( price );
		if ( p.excerpt ) {
			info.append( el( 'p', 'wub-qv__excerpt', p.excerpt ) );
		}

		const actions = el( 'div', 'wub-qv__actions' );
		actions.setAttribute( 'aria-live', 'polite' );
		const variable = p.in_stock && p.options?.length;
		if ( variable ) {
			variationOptions( p, info, price, actions );
		} else if ( p.can_quick_add ) {
			cartControls( actions, p );
		} else if ( ! p.in_stock ) {
			actions.append( el( 'p', 'wub-qv__note', t.soldOut ) );
		}
		const link = el( 'a', 'wub-qv__link', variable || p.can_quick_add || ! p.in_stock ? t.details : t.options );
		link.href = p.url;
		info.append( actions, link );
		body.append( info );
	};

	cfg.open = ( id, trigger, data = trigger.dataset.preview ) => {
		ensureDialog();
		dialog.showModal();
		dialog.scrollTop = 0;
		dialog.addEventListener( 'close', () => trigger.focus(), { once: true } );
		if ( data ) {
			try {
				const preview = JSON.parse( data );
				if ( preview.id === id ) {
					render( preview );
					return;
				}
			} catch {
				// Incomplete card markup can still use the public endpoint.
			}
		}

		const loading = el( 'div', 'wub-qv__info' );
		loading.setAttribute( 'role', 'status' );
		loading.append( el( 'span', 'screen-reader-text', t.loading ) );
		for ( const part of [ 'title', 'meta', 'price', 'excerpt', 'actions' ] ) {
			loading.append( el( 'div', 'wub-qv__bone wub-qv__' + part ) );
		}
		body.replaceChildren( el( 'div', 'wub-qv__media wub-qv__bone' ), loading );

		const request = cache.get( id ) || fetch( `${ cfg.endpoint }${ cfg.endpoint.includes( '?' ) ? '&' : '?' }id=${ id }` ).then( ( res ) => ( res.ok ? res.json() : Promise.reject( res.status ) ) );
		cache.set( id, request );
		request.then( ( product ) => {
			if ( loading.isConnected && dialog.open ) {
				render( product );
			}
		} ).catch( () => {
			cache.delete( id );
			if ( loading.isConnected && dialog.open ) {
				body.replaceChildren( el( 'p', 'wub-qv__note', t.loadFail ) );
			}
		} );
	};

	document.addEventListener( 'click', ( event ) => {
		const qv = event.target.closest( '.wub-qv-btn[data-product-id]' );
		if ( qv ) {
			cfg.open( Number( qv.dataset.productId ), qv );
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
