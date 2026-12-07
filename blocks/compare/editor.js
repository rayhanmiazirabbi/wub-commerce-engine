( function ( wp ) {
	'use strict';

	wp.blocks.registerBlockType( 'wub-engine/compare', {
		edit: function () {
			return wp.element.createElement(
				'div',
				wp.blockEditor.useBlockProps(),
				wp.element.createElement( 'p', null, wp.i18n.__( 'Shows the products this visitor picked to compare.', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
