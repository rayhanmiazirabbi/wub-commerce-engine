/**
 * Mini-cart drawer extras (script module, Interactivity API):
 *
 * - keeps the free shipping progress bar in step with the cart totals;
 * - updates the subtotal and the bar straight away when a quantity changes,
 *   without waiting for the Store API round trip (the real totals replace the
 *   estimate as soon as they arrive).
 *
 * It reads WooCommerce's cart state through the Interactivity store, which
 * WooCommerce marks private. If that store changes shape the script does
 * nothing and the server-rendered drawer keeps working as it is.
 */
import { store, watch } from '@wordpress/interactivity';

const data = JSON.parse(
	document.getElementById( 'wp-script-module-data-wub-engine/cart-drawer' )?.textContent ?? '{}'
);
const i18n = data.i18n ?? {};
const LOCK =
	'I acknowledge that using a private store means my plugin will inevitably break on the next store release.';

const fmt = ( minor, totals ) => {
	const unit = Number( totals.currency_minor_unit ) || 0;
	const [ whole, rawFrac = '' ] = ( Math.abs( minor ) / 10 ** unit ).toFixed( unit ).split( '.' );
	const frac = /^0*$/.test( rawFrac ) ? '' : rawFrac;
	const grouped = whole.replace( /\B(?=(\d{3})+(?!\d))/g, totals.currency_thousand_separator || '' );
	const number = frac ? `${ grouped }${ totals.currency_decimal_separator || '.' }${ frac }` : grouped;
	return `${ totals.currency_prefix || '' }${ number }${ ( totals.currency_suffix || '' ) }`.trim();
};

/**
 * Amount counted towards free shipping, in minor units, as WooCommerce's free shipping method does.
 *
 * @param {Object}  totals Store API totals.
 * @param {boolean} ignoreDiscounts Whether coupons are ignored.
 */
const qualifying = ( totals, ignoreDiscounts ) => {
	const incl = !! data.inclTax;
	let total = Number( totals.total_items ) + ( incl ? Number( totals.total_items_tax ) : 0 );
	if ( ! ignoreDiscounts ) {
		total -= Number( totals.total_discount ) + ( incl ? Number( totals.total_discount_tax ) : 0 );
	}
	return total;
};

const paintBar = ( root, total, totals ) => {
	const unit = Number( totals.currency_minor_unit ) || 0;
	const threshold = Math.round( Number( root.dataset.threshold ) * 10 ** unit );
	const remaining = Math.max( 0, threshold - total );
	const text = root.querySelector( '.wub-fs__text' );
	const bar = root.querySelector( '.wub-fs__bar' );
	if ( text ) {
		text.innerHTML = remaining
			? ( i18n.more ?? '' ).replace( '%s', `<span>${ fmt( remaining, totals ) }</span>` )
			: i18n.free ?? '';
	}
	if ( bar ) {
		bar.max = threshold;
		bar.value = Math.max( 0, Math.min( threshold, total ) );
	}
};

/**
 * Write into the existing text node so the Interactivity API keeps owning it.
 *
 * @param {Element} element Element bound with data-wp-text.
 * @param {string}  text    New text.
 */
const setText = ( element, text ) => {
	const node = element?.firstChild;
	if ( node && node.nodeType === Node.TEXT_NODE ) {
		node.nodeValue = text;
	}
};

const start = () => {
	const drawer = document.querySelector( '.wc-block-mini-cart__drawer' );
	if ( ! drawer ) {
		return;
	}
	let wc;
	try {
		wc = store( 'woocommerce', {}, { lock: LOCK } );
	} catch ( error ) {
		return;
	}
	if ( ! wc?.state ) {
		return;
	}

	const bars = () => drawer.querySelectorAll( '.wub-fs' );
	const subtotal = () => drawer.querySelector( '.wc-block-mini-cart__footer-subtotal .wc-block-components-totals-item__value' );

	// Estimated subtotal after a quantity click, until WooCommerce's response replaces it.
	let estimate = null;
	let settle = 0;

	watch( () => {
		const totals = wc.state.cart?.totals;
		if ( ! totals ) {
			return;
		}
		estimate = null;
		window.clearTimeout( settle );
		bars().forEach( ( root ) => paintBar( root, qualifying( totals, root.dataset.ignoreDiscounts === '1' ), totals ) );
	} );

	const rows = () =>
		[ ...drawer.querySelectorAll( 'tbody tr.wc-block-cart-items__row' ) ].filter( ( row ) => ! row.closest( 'template' ) && ! row.hidden );

	const preview = ( row, change ) => {
		const cart = wc.state.cart;
		const item = cart?.items?.[ rows().indexOf( row ) ];
		if ( ! item || ! change ) {
			return;
		}
		const totals = cart.totals;
		const incl = !! data.inclTax;
		const quantity = Math.max( 1, Number( item.quantity ) );
		const line = Number( item.totals?.line_subtotal ) + ( incl ? Number( item.totals?.line_subtotal_tax ) : 0 );
		if ( ! Number.isFinite( line ) ) {
			return;
		}
		const base = estimate ?? Number( totals.total_items ) + ( incl ? Number( totals.total_items_tax ) : 0 );
		estimate = Math.max( 0, base + change * ( line / quantity ) );

		setText( subtotal(), fmt( estimate, totals ) );
		bars().forEach( ( root ) => {
			const discount = root.dataset.ignoreDiscounts === '1' ? 0 : Number( totals.total_discount ) + ( incl ? Number( totals.total_discount_tax ) : 0 );
			paintBar( root, estimate - discount, totals );
		} );

		// If the request fails the state never changes; fall back to what the cart really holds.
		window.clearTimeout( settle );
		settle = window.setTimeout( () => {
			const current = wc.state.cart?.totals;
			if ( current ) {
				estimate = null;
				setText( subtotal(), fmt( Number( current.total_items ) + ( incl ? Number( current.total_items_tax ) : 0 ), current ) );
				bars().forEach( ( root ) => paintBar( root, qualifying( current, root.dataset.ignoreDiscounts === '1' ), current ) );
			}
		}, 8000 );
	};

	drawer.addEventListener( 'click', ( event ) => {
		const target = event.target instanceof Element ? event.target : null;
		const row = target?.closest( 'tr.wc-block-cart-items__row' );
		if ( ! row ) {
			return;
		}
		const button = target.closest( '.wc-block-components-quantity-selector__button' );
		if ( button && ! button.disabled ) {
			preview( row, button.classList.contains( 'wc-block-components-quantity-selector__button--plus' ) ? 1 : -1 );
		} else if ( target.closest( '.wc-block-cart-item__remove-link' ) ) {
			const item = wc.state.cart?.items?.[ rows().indexOf( row ) ];
			preview( row, item ? -Number( item.quantity ) : 0 );
		}
	} );

	drawer.addEventListener( 'change', ( event ) => {
		const input = event.target instanceof Element ? event.target.closest( '.wc-block-components-quantity-selector__input' ) : null;
		const row = input?.closest( 'tr.wc-block-cart-items__row' );
		const item = row ? wc.state.cart?.items?.[ rows().indexOf( row ) ] : null;
		const next = Number( input?.value );
		if ( item && Number.isFinite( next ) && next >= 1 ) {
			preview( row, next - Number( item.quantity ) );
		}
	} );
};

// WooCommerce's mini-cart module registers its store; wait a tick so it has.
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', () => window.setTimeout( start, 0 ), { once: true } );
} else {
	window.setTimeout( start, 0 );
}
