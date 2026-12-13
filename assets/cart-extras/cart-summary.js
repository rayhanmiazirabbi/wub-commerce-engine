( () => {
	'use strict';

	const cfg = window.wubCartSummary || {};
	const wp = window.wp || {};
	const i18n = cfg.i18n || {};

	/**
	 * Currency formatting from the Store API totals; whole amounts lose their zero decimals.
	 *
	 * @param {number} minor  Amount in minor units.
	 * @param {Object} totals Store API cart totals (carry the currency settings).
	 */
	const fmt = ( minor, totals ) => {
		const unit = Number( totals.currency_minor_unit ) || 0;
		const [ whole, rawFrac = '' ] = ( Math.abs( minor ) / 10 ** unit ).toFixed( unit ).split( '.' );
		const frac = /^0*$/.test( rawFrac ) ? '' : rawFrac;
		const grouped = whole.replace( /\B(?=(\d{3})+(?!\d))/g, totals.currency_thousand_separator || '' );
		const number = frac ? `${ grouped }${ totals.currency_decimal_separator || '.' }${ frac }` : grouped;
		return `${ totals.currency_prefix || '' }${ number }${ ( totals.currency_suffix || '' ) }`.trim();
	};

	// Label tweaks must be in place before the Cart block renders, so they run at load, not on ready.
	if ( wp.hooks && i18n.couponLabel ) {
		wp.hooks.addFilter( 'i18n.gettext_woocommerce', 'wub-engine/cart-labels', ( translated, text ) =>
			text === 'Add coupons' ? i18n.couponLabel : translated
		);
	}

	/**
	 * Subtotal and real savings, in the slot WooCommerce provides under the coupon form.
	 * Savings are the difference between each item's regular and current price; nothing else.
	 */
	const register = () => {
		const checkout = window.wc && window.wc.blocksCheckout;
		if ( ! checkout || ! checkout.ExperimentalDiscountsMeta || ! wp.plugins || ! wp.element || ! wp.data ) {
			return;
		}
		const h = wp.element.createElement;
		const Fill = checkout.ExperimentalDiscountsMeta;

		const row = ( className, label, value ) =>
			h(
				'div',
				{ className: `wc-block-components-totals-item ${ className }` },
				h( 'span', { className: 'wc-block-components-totals-item__label' }, label ),
				h( 'div', { className: 'wc-block-components-totals-item__value' }, value )
			);

		const Summary = () => {
			const cart = wp.data.useSelect( ( select ) => select( 'wc/store/cart' ).getCartData(), [] );
			const totals = cart && cart.totals;
			if ( ! totals || ! ( cart.items || [] ).length ) {
				return null;
			}
			const incl = !! cfg.inclTax;
			const subtotal = Number( totals.total_items ) + ( incl ? Number( totals.total_items_tax ) : 0 );
			let saved = 0;
			cart.items.forEach( ( item ) => {
				const regular = Number( item.prices && item.prices.regular_price );
				const price = Number( item.prices && item.prices.price );
				if ( regular > price && price >= 0 ) {
					saved += ( regular - price ) * Number( item.quantity );
				}
			} );
			// WooCommerce's own Subtotal row, when the page has one, already covers the subtotal.
			const hasNative = !! document.querySelector( '.wp-block-woocommerce-cart-order-summary-subtotal-block .wc-block-components-totals-item' );

			return h(
				Fill,
				null,
				h(
					'div',
					{ className: 'wc-block-components-totals-wrapper wub-cart-summary' },
					hasNative ? null : row( 'wub-cart-summary__subtotal', i18n.subtotal, fmt( subtotal, totals ) ),
					saved > 0 ? row( 'wub-cart-summary__saved', i18n.saved, `−${ fmt( saved, totals ) }` ) : null
				)
			);
		};

		wp.plugins.registerPlugin( 'wub-cart-summary', { render: Summary, scope: 'woocommerce-checkout' } );
	};

	/**
	 * A single shipping rate is shown as the row label ("Free shipping") with the value "Free".
	 * Say "Shipping" once instead of repeating the word free.
	 */
	const tidyShipping = () => {
		document.querySelectorAll( '.wc-block-components-totals-shipping .wc-block-components-totals-item' ).forEach( ( item ) => {
			const label = item.querySelector( '.wc-block-components-totals-item__label' );
			const value = item.querySelector( '.wc-block-components-totals-item__value' );
			const text = label && label.firstChild;
			if ( ! text || text.nodeType !== Node.TEXT_NODE || ! value ) {
				return;
			}
			const isFree = /^\s*free\s*$/i.test( value.textContent || '' );
			if ( isFree && /free/i.test( text.nodeValue || '' ) && text.nodeValue !== i18n.shipping ) {
				// Same text node, so React keeps updating it.
				text.nodeValue = i18n.shipping;
			}
		} );
	};

	const syncCount = ( count ) => {
		document.querySelectorAll( '[data-wub-cart-count]' ).forEach( ( badge ) => {
			badge.textContent = String( count );
			badge.hidden = count < 1;
		} );
		document.querySelectorAll( '[data-wub-cart-label]' ).forEach( ( link ) => {
			link.setAttribute( 'aria-label', count > 0 ? i18n.cartCount.replace( '%d', String( count ) ) : i18n.cart );
		} );
	};

	register();

	const start = () => {
		const root = document.querySelector( '.wp-block-woocommerce-cart' );
		if ( root && i18n.shipping ) {
			new MutationObserver( tidyShipping ).observe( root, { childList: true, subtree: true, characterData: true } );
			tidyShipping();
		}
		if ( wp.data && wp.data.subscribe ) {
			let last = -1;
			wp.data.subscribe( () => {
				const select = wp.data.select( 'wc/store/cart' );
				if ( ! select || ! select.hasFinishedResolution( 'getCartData' ) ) {
					return;
				}
				const data = select.getCartData() || {};
				const count = Number(
					data.itemsCount ?? data.items_count ?? ( data.items || [] ).reduce( ( sum, item ) => sum + Number( item.quantity ), 0 )
				);
				if ( Number.isFinite( count ) && count !== last ) {
					last = count;
					syncCount( count );
				}
			} );
		}
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start, { once: true } );
	} else {
		start();
	}
} )();
