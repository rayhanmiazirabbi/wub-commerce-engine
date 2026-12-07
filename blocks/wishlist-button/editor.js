( function ( wp ) {
	'use strict';

	wp.blocks.registerBlockType( 'wub-engine/wishlist-button', {
		edit: function () {
			return wp.element.createElement(
				'div',
				wp.blockEditor.useBlockProps(),
				wp.element.createElement( 'button', { type: 'button', className: 'wub-wl-btn', disabled: true }, wp.i18n.__( 'Add to wishlist', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
