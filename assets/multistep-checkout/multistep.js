( function () {
	'use strict';

	var C = window.wubMultistep;
	if ( ! C ) {
		return;
	}

	// Which step each part of the Checkout block form belongs to. Unknown parts stay with the previous one.
	var MAP = [
		[ 'contact-fields', 0 ],
		[ 'shipping-method-block', 1 ],
		[ 'pickup-options-block', 1 ],
		[ 'shipping-fields', 1 ],
		[ 'billing-fields', 1 ],
		[ 'shipping-option', 1 ],
		[ 'payment-method', 2 ],
		[ 'order-notes', 2 ],
		[ 'terms', 2 ],
		[ 'actions', 2 ],
	];
	var LAST = C.steps.length - 1;
	var current = 0;
	var queued = false;
	var ui = null;

	function stepOf( el, previous ) {
		var i;
		for ( i = 0; i < MAP.length; i++ ) {
			if ( el.className.indexOf && el.className.indexOf( MAP[ i ][ 0 ] ) > -1 ) {
				return MAP[ i ][ 1 ];
			}
		}
		return previous;
	}

	function visible( el ) {
		return ! el.disabled && el.type !== 'hidden' && ( el.offsetWidth || el.offsetHeight || el.getClientRects().length );
	}

	function parts( form ) {
		var out = [];
		var step = 0;
		Array.prototype.forEach.call( form.children, function ( el ) {
			step = stepOf( el, step );
			out.push( { el: el, step: step } );
		} );
		return out;
	}

	function firstInvalid( items, step ) {
		var found = null;
		items.forEach( function ( item ) {
			if ( found || item.step !== step ) {
				return;
			}
			Array.prototype.some.call( item.el.querySelectorAll( 'input,select,textarea' ), function ( f ) {
				if ( visible( f ) && ( ! f.checkValidity() || f.getAttribute( 'aria-invalid' ) === 'true' ) ) {
					found = f;
					return true;
				}
				return false;
			} );
		} );
		return found;
	}


	function clearError( f ) {
		var msg = f && f.getAttribute && f.getAttribute( 'data-wub-err' );
		if ( ! msg ) {
			return;
		}
		var node = document.getElementById( msg );
		if ( node && node.parentNode ) {
			node.parentNode.removeChild( node );
		}
		f.removeAttribute( 'data-wub-err' );
	}

	// One custom inline message per invalid field; native bubbles are off (form is novalidate).
	function validateStep( form, step ) {
		var first = null;
		var n = 0;
		parts( form ).forEach( function ( item ) {
			if ( item.step !== step ) {
				return;
			}
			Array.prototype.forEach.call( item.el.querySelectorAll( 'input,select,textarea' ), function ( f ) {
				var wrap;
				var node;
				if ( ! visible( f ) ) {
					return;
				}
				clearError( f );
				if ( f.checkValidity() && f.getAttribute( 'aria-invalid' ) !== 'true' ) {
					return;
				}
				first = first || f;
				wrap = f.closest( '.wc-block-components-text-input, .wc-block-components-checkbox, .wc-blocks-components-select, .wc-block-components-country-input, .wc-block-components-state-input' ) || f.parentNode;
				// WooCommerce already prints its own message for flagged fields.
				if ( wrap.parentNode.querySelector( '.wc-block-components-validation-error' ) ) {
					return;
				}
				node = document.createElement( 'div' );
				node.id = 'wub-ms-err-' + ( ++n ) + '-' + ( f.id || 'f' );
				node.className = 'wub-ms-error';
				node.setAttribute( 'role', 'alert' );
				node.textContent = f.validationMessage || C.i18n.required;
				wrap.parentNode.insertBefore( node, wrap.nextSibling );
				f.setAttribute( 'data-wub-err', node.id );
			} );
		} );
		if ( first ) {
			first.focus();
			return false;
		}
		return true;
	}

	function val( f ) {
		if ( ! f ) {
			return '';
		}
		if ( f.tagName === 'SELECT' ) {
			return f.selectedIndex > -1 && f.value ? f.options[ f.selectedIndex ].text : '';
		}
		return ( f.value || '' ).trim();
	}

	function field( form, suffix ) {
		return form.querySelector( '[id^="shipping-"][id$="' + suffix + '"]' ) || form.querySelector( '[id^="billing-"][id$="' + suffix + '"]' );
	}

	function reviewRows( form ) {
		var email = form.querySelector( 'input[type="email"]' );
		var phone = field( form, 'phone' ) || form.querySelector( 'input[type="tel"]' );
		var name = [ val( field( form, 'first_name' ) ), val( field( form, 'last_name' ) ) ].filter( Boolean ).join( ' ' );
		var addr = [ 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ].map( function ( k ) {
			return val( field( form, k ) );
		} ).filter( Boolean ).join( ', ' );
		var method = form.querySelector( '.wc-block-components-shipping-rates-control input:checked' );
		var methodLabel = method && method.closest( 'label, .wc-block-components-radio-control__option' );
		return [
			{ step: 0, label: C.i18n.contact, text: [ val( email ), val( phone ) ].filter( Boolean ).join( ' · ' ) },
			{ step: 1, label: C.i18n.ship_to, text: [ name, addr ].filter( Boolean ).join( ' — ' ) },
			{ step: 1, label: C.i18n.method, text: methodLabel ? methodLabel.textContent.replace( /\s+/g, ' ' ).trim() : '' },
		].filter( function ( r ) {
			return r.text;
		} );
	}

	function renderReview( form ) {
		var rows = current === LAST ? reviewRows( form ) : [];
		var key = JSON.stringify( rows );
		if ( ui.review.getAttribute( 'data-key' ) === key ) {
			return;
		}
		ui.review.setAttribute( 'data-key', key );
		ui.review.textContent = '';
		ui.review.hidden = ! rows.length;
		if ( ! rows.length ) {
			return;
		}
		var h = document.createElement( 'h3' );
		h.className = 'wub-ms-review__title';
		h.textContent = C.i18n.review;
		ui.review.appendChild( h );
		rows.forEach( function ( r ) {
			var row = document.createElement( 'div' );
			var dt = document.createElement( 'div' );
			var dd = document.createElement( 'div' );
			var edit = document.createElement( 'button' );
			row.className = 'wub-ms-review__row';
			dt.className = 'wub-ms-review__label';
			dt.textContent = r.label;
			dd.className = 'wub-ms-review__value';
			dd.textContent = r.text;
			edit.type = 'button';
			edit.className = 'wub-ms-review__edit';
			edit.textContent = C.i18n.edit;
			edit.setAttribute( 'aria-label', C.i18n.edit + ': ' + r.label );
			edit.addEventListener( 'click', function () {
				go( r.step );
			} );
			row.appendChild( dt );
			row.appendChild( dd );
			row.appendChild( edit );
			ui.review.appendChild( row );
		} );
	}

	// Order total on the place-order button (CSS ::after reads the attribute) and shipping ETA text.
	function decorate( form ) {
		var btn = document.querySelector( '.wc-block-components-checkout-place-order-button' );
		var total = document.querySelector( '.wc-block-components-totals-footer-item .wc-block-components-totals-item__value' );
		var t = total ? total.textContent.trim() : '';
		if ( btn && t && btn.getAttribute( 'data-wub-total' ) !== t ) {
			btn.setAttribute( 'data-wub-total', t );
		}
		if ( C.eta ) {
			Array.prototype.forEach.call( document.querySelectorAll( '.wc-block-components-shipping-rates-control .wc-block-components-radio-control__option' ), function ( opt ) {
				if ( ! opt.hasAttribute( 'data-wub-eta' ) ) {
					opt.setAttribute( 'data-wub-eta', C.eta );
				}
			} );
		}
	}

	function build( form ) {
		var list = document.createElement( 'ol' );
		var nav = document.createElement( 'div' );
		var status = document.createElement( 'p' );
		var review = document.createElement( 'section' );
		var back = document.createElement( 'button' );
		var next = document.createElement( 'button' );

		list.className = 'wub-ms-progress';
		list.setAttribute( 'aria-label', C.i18n.progress );
		C.steps.forEach( function ( name ) {
			var li = document.createElement( 'li' );
			li.textContent = name;
			list.appendChild( li );
		} );

		review.className = 'wub-ms-review';
		review.hidden = true;
		nav.className = 'wub-ms-nav';
		back.type = next.type = 'button';
		back.className = 'wub-ms-back wc-block-components-button wp-element-button is-secondary is-ghost';
		next.className = 'wub-ms-next wc-block-components-button wp-element-button';
		back.textContent = C.i18n.back;
		next.textContent = C.i18n.next;
		nav.appendChild( back );
		nav.appendChild( next );

		status.className = 'wub-ms-status';
		status.setAttribute( 'role', 'status' );

		back.addEventListener( 'click', function () {
			go( current - 1 );
		} );
		next.addEventListener( 'click', function () {
			if ( ! validateStep( form, current ) ) {
				return;
			}
			go( current + 1 );
		} );

		// Clear a field's message as soon as the shopper edits it.
		form.addEventListener( 'input', function ( e ) {
			clearError( e.target );
		} );
		form.addEventListener( 'change', function ( e ) {
			clearError( e.target );
		} );

		return { list: list, review: review, nav: nav, status: status, back: back, next: next };
	}

	function go( step ) {
		var form = document.querySelector( 'form.wc-block-checkout__form' );
		if ( ! form || step < 0 || step > LAST ) {
			return;
		}
		current = step;
		render( form );
		var first = form.querySelector( '.wub-ms-on .wc-block-components-title, .wub-ms-on legend:not(.screen-reader-text)' );
		// Keep the progress bar in view: scroll to it, then move focus without a second scroll.
		ui.list.scrollIntoView( { block: 'start' } );
		if ( first ) {
			first.setAttribute( 'tabindex', '-1' );
			first.focus( { preventScroll: true } );
		}
	}

	function render( form ) {
		var items = parts( form );
		var steps;

		// A failed place-order can flag a field on an earlier step; take the shopper to it.
		if ( current === LAST ) {
			for ( var s = 0; s < LAST; s++ ) {
				var bad = null;
				items.forEach( function ( item ) {
					if ( ! bad && item.step === s && item.el.querySelector( '[aria-invalid="true"]' ) ) {
						bad = item;
					}
				} );
				if ( bad ) {
					current = s;
					break;
				}
			}
		}

		items.forEach( function ( item ) {
			item.el.setAttribute( 'data-wub-step', item.step );
			item.el.classList.toggle( 'wub-ms-on', item.step === current );
		} );

		steps = ui.list.children;
		Array.prototype.forEach.call( steps, function ( li, i ) {
			li.classList.toggle( 'is-done', i < current );
			if ( i === current ) {
				li.setAttribute( 'aria-current', 'step' );
			} else {
				li.removeAttribute( 'aria-current' );
			}
		} );
		ui.back.hidden = current === 0;
		ui.next.hidden = current === LAST;
		var text = C.i18n.status
			.replace( '%1$s', current + 1 )
			.replace( '%2$s', C.steps.length )
			.replace( '%3$s', C.steps[ current ] );
		// Only write on change: a rewrite is a DOM mutation and would re-trigger the observer.
		if ( ui.status.textContent !== text ) {
			ui.status.textContent = text;
		}
	}

	function apply() {
		queued = false;
		var form = document.querySelector( 'form.wc-block-checkout__form' );
		if ( ! form ) {
			return;
		}
		if ( ! ui ) {
			ui = build( form );
		}
		form.classList.add( 'wub-ms-form' );
		form.noValidate = true;
		// React may re-create the surrounding markup, so re-attach the controls when they are missing.
		if ( ui.list.parentNode !== form.parentNode ) {
			form.parentNode.insertBefore( ui.list, form );
			form.parentNode.insertBefore( ui.status, form );
		}
		if ( ui.nav.previousSibling !== form ) {
			form.parentNode.insertBefore( ui.nav, form.nextSibling );
		}
		// The review sits just above the place-order actions, inside the payment step.
		var actions = form.querySelector( ':scope > .wc-block-checkout__actions' );
		if ( actions && ui.review.nextSibling !== actions ) {
			form.insertBefore( ui.review, actions );
		}
		render( form );
		renderReview( form );
		decorate( form );
	}

	function schedule() {
		if ( ! queued ) {
			queued = true;
			window.requestAnimationFrame( apply );
		}
	}

	new MutationObserver( schedule ).observe( document.body, { childList: true, subtree: true } );
	schedule();
}() );
