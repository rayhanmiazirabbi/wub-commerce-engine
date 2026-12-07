( function ( wp ) {
	'use strict';

	wp.blocks.registerBlockType( 'wub-engine/compare-button', {
		edit: function () {
			return wp.element.createElement(
				'div',
				wp.blockEditor.useBlockProps(),
				wp.element.createElement( 'button', { type: 'button', className: 'wub-cmp-btn', disabled: true }, wp.i18n.__( 'Compare', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
