( function ( wp ) {
	'use strict';

	wp.blocks.registerBlockType( 'wub-engine/quick-view-button', {
		edit: function () {
			return wp.element.createElement(
				'div',
				wp.blockEditor.useBlockProps(),
				wp.element.createElement( 'button', { type: 'button', className: 'wub-qv-btn', disabled: true }, wp.i18n.__( 'Quick view', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
