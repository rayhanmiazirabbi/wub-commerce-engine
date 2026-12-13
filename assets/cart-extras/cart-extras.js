( () => {
	'use strict';

	const cfg = window.wubCartExtras;
	if ( ! cfg || ! window.wp || ! window.wp.data ) {
		return;
	}

	const STORE = 'wc/store/cart';
	const UNDO_MS = 10000;

	const fmt = ( minor, totals ) => {
		const unit = Number( totals.currency_minor_unit ) || 0;
		const [ whole, rawFrac = '' ] = ( Math.abs( minor ) / 10 ** unit ).toFixed( unit ).split( '.' );
		const frac = /^0*$/.test( rawFrac ) ? '' : rawFrac;
		const grouped = whole.replace( /\B(?=(\d{3})+(?!\d))/g, totals.currency_thousand_separator || '' );
		const number = frac ? `${ grouped }${ totals.currency_decimal_separator || '.' }${ frac }` : grouped;
		return `${ totals.currency_prefix || '' }${ number }${ ( totals.currency_suffix || '' ) }`.trim();
	};

	// Same maths as WooCommerce's free shipping method: displayed subtotal, less discounts unless ignored.
	const updateProgress = ( bars, totals ) => {
		const unit = Number( totals.currency_minor_unit ) || 0;
		bars.forEach( ( root ) => {
			const threshold = Math.round( Number( root.dataset.threshold ) * 10 ** unit );
			let total = Number( totals.total_items ) + ( cfg.inclTax ? Number( totals.total_items_tax ) : 0 );
			if ( root.dataset.ignoreDiscounts !== '1' ) {
				total -= Number( totals.total_discount ) + ( cfg.inclTax ? Number( totals.total_discount_tax ) : 0 );
			}
			const remaining = Math.max( 0, threshold - total );
			const text = root.querySelector( '.wub-fs__text' );
			const bar = root.querySelector( '.wub-fs__bar' );
			if ( text ) {
				text.innerHTML = remaining ? cfg.i18n.more.replace( '%s', `<span>${ fmt( remaining, totals ) }</span>` ) : cfg.i18n.free;
			}
			if ( bar ) {
				bar.max = threshold;
				bar.value = Math.min( threshold, total );
			}
		} );
	};

	let toast = null;
	let timer = 0;
	const showToast = ( name, onUndo ) => {
		if ( ! toast ) {
			toast = document.createElement( 'div' );
			toast.className = 'wub-undo';
			toast.setAttribute( 'role', 'status' );
			document.body.appendChild( toast );
		}
		window.clearTimeout( timer );
		toast.textContent = '';
		const label = document.createElement( 'span' );
		label.className = 'wub-undo__name';
		label.textContent = `${ cfg.i18n.removed } ${ name }`;
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.textContent = cfg.i18n.undo;
		button.addEventListener( 'click', () => {
			onUndo();
			label.textContent = cfg.i18n.restored;
			button.remove();
			timer = window.setTimeout( () => {
				toast.hidden = true;
			}, 3000 );
		} );
		toast.append( label, button );
		toast.hidden = false;
		timer = window.setTimeout( () => {
			toast.hidden = true;
		}, UNDO_MS );
	};

	const start = () => {
		const select = window.wp.data.select( STORE );
		if ( ! select ) {
			return false;
		}
		const dispatch = window.wp.data.dispatch( STORE );
		const bars = document.querySelectorAll( '.wub-fs' );

		let previous = null;
		let restoring = false;
		window.wp.data.subscribe( () => {
			if ( ! select.hasFinishedResolution( 'getCartData' ) ) {
				return;
			}
			const cart = select.getCartData();
			if ( bars.length && cart.totals ) {
				updateProgress( bars, cart.totals );
			}

			const current = cart.items || [];
			if ( previous && ! restoring ) {
				// An item that vanished, or dropped to nothing, was removed by the shopper.
				const gone = previous.find( ( old ) => ! current.some( ( item ) => item.key === old.key ) );
				const checkout = window.wp.data.select( 'wc/store/checkout' );
				const leaving = checkout && ( checkout.isProcessing?.() || checkout.isComplete?.() );
				if ( gone && ! leaving && current.length < previous.length ) {
					showToast( gone.name, () => {
						restoring = true;
						Promise.resolve(
							dispatch.addItemToCart( gone.id, gone.quantity, gone.variation || [] )
						).finally( () => {
							restoring = false;
						} );
					} );
				}
			}
			previous = current.map( ( { key, id, name, quantity, variation } ) => ( { key, id, name, quantity, variation } ) );
		} );
		return true;
	};

	// The cart store is registered by WooCommerce's block scripts, which may load after this one.
	let tries = 0;
	const wait = () => {
		if ( ! start() && ++tries < 20 ) {
			window.setTimeout( wait, 250 );
		}
	};
	wait();
} )();
