( () => {
	'use strict';

	const init = ( form ) => {
		form.querySelectorAll( '.wub-swatches' ).forEach( ( group ) => {
			const select = group.parentElement.querySelector( 'select' );
			if ( ! select ) {
				return;
			}
			const buttons = group.querySelectorAll( '.wub-swatch' );

			const sync = () => {
				buttons.forEach( ( button ) => {
					const option = Array.from( select.options ).find( ( o ) => o.value === button.dataset.value );
					button.disabled = ! option || option.disabled;
					button.setAttribute( 'aria-pressed', String( select.value === button.dataset.value ) );
				} );
			};

			group.addEventListener( 'click', ( event ) => {
				const button = event.target.closest( '.wub-swatch' );
				if ( ! button || button.disabled ) {
					return;
				}
				// Pressing the selected swatch again clears it.
				select.value = select.value === button.dataset.value ? '' : button.dataset.value;
				// WooCommerce's variation script listens through jQuery, which also receives native events.
				select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				sync();
			} );

			select.addEventListener( 'change', sync );
			// WooCommerce rewrites the options as variations narrow; follow along.
			new MutationObserver( sync ).observe( select, { childList: true, subtree: true, attributes: true } );
			form.querySelector( '.reset_variations' )?.addEventListener( 'click', () => setTimeout( sync, 0 ) );

			// Hide the dropdown only once the buttons are live, so no-JS keeps the select.
			select.classList.add( 'wub-swatch-select' );
			sync();
		} );
	};

	document.querySelectorAll( 'form.variations_form' ).forEach( init );
} )();
