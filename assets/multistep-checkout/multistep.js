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

	function build( form ) {
		var list = document.createElement( 'ol' );
		var nav = document.createElement( 'div' );
		var status = document.createElement( 'p' );
		var back = document.createElement( 'button' );
		var next = document.createElement( 'button' );

		list.className = 'wub-ms-progress';
		list.setAttribute( 'aria-label', C.i18n.progress );
		C.steps.forEach( function ( name ) {
			var li = document.createElement( 'li' );
			li.textContent = name;
			list.appendChild( li );
		} );

		nav.className = 'wub-ms-nav';
		back.type = next.type = 'button';
		back.className = 'wub-ms-back wc-block-components-button wp-element-button is-secondary';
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
			var bad = firstInvalid( parts( form ), current );
			if ( bad ) {
				bad.focus();
				if ( bad.reportValidity ) {
					bad.reportValidity();
				}
				return;
			}
			go( current + 1 );
		} );

		return { list: list, nav: nav, status: status, back: back, next: next };
	}

	function go( step ) {
		var form = document.querySelector( 'form.wc-block-checkout__form' );
		if ( ! form || step < 0 || step > LAST ) {
			return;
		}
		current = step;
		render( form );
		var first = form.querySelector( '.wub-ms-on .wc-block-components-title, .wub-ms-on legend' );
		if ( first ) {
			first.setAttribute( 'tabindex', '-1' );
			first.focus();
		}
		form.parentNode.scrollIntoView( { block: 'start' } );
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
		// React may re-create the surrounding markup, so re-attach the controls when they are missing.
		if ( ui.list.parentNode !== form.parentNode ) {
			form.parentNode.insertBefore( ui.list, form );
			form.parentNode.insertBefore( ui.status, form );
		}
		if ( ui.nav.previousSibling !== form ) {
			form.parentNode.insertBefore( ui.nav, form.nextSibling );
		}
		render( form );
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
