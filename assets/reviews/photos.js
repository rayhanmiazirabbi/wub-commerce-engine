( () => {
	'use strict';

	const cfg = window.wubReviewPhotos;
	const input = document.querySelector( '[data-wub-photos]' );
	if ( ! cfg || ! input ) {
		return;
	}

	// The core comment form is not multipart; without this the files would not be sent.
	const form = input.closest( 'form' );
	if ( form ) {
		form.enctype = 'multipart/form-data';
	}

	const note = input.parentElement.querySelector( '.wub-photos__note' );
	input.addEventListener( 'change', () => {
		const files = Array.from( input.files || [] );
		let message = '';
		if ( files.length > cfg.max ) {
			message = cfg.i18n.tooMany;
		} else if ( files.some( ( file ) => file.size > cfg.maxSize ) ) {
			message = cfg.i18n.tooBig;
		}
		if ( message ) {
			input.value = '';
		}
		note.textContent = message;
	} );
} )();
