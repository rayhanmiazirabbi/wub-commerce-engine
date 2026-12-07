( () => {
	'use strict';

	document.addEventListener( 'click', ( event ) => {
		const field = event.target.closest( '.wub-swatch-image-field' );
		if ( ! field ) {
			return;
		}
		const input = field.querySelector( 'input[name="wub_swatch_image"]' );
		const preview = field.querySelector( '.wub-swatch-preview' );
		const remove = field.querySelector( '.wub-swatch-remove' );

		if ( event.target.closest( '.wub-swatch-remove' ) ) {
			input.value = '';
			preview.textContent = '';
			remove.hidden = true;
			return;
		}
		if ( ! event.target.closest( '.wub-swatch-pick' ) ) {
			return;
		}
		const frame = window.wp.media( { title: window.wubSwatchAdmin.title, multiple: false, library: { type: 'image' } } );
		frame.on( 'select', () => {
			const item = frame.state().get( 'selection' ).first().toJSON();
			input.value = item.id;
			const img = document.createElement( 'img' );
			img.src = ( item.sizes && item.sizes.thumbnail ? item.sizes.thumbnail : item ).url;
			img.width = 48;
			img.height = 48;
			img.alt = '';
			preview.replaceChildren( img );
			remove.hidden = false;
		} );
		frame.open();
	} );
} )();
