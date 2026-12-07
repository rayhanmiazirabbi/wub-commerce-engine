( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'wub-engine/free-shipping-progress', {
		edit: function () {
			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el( 'strong', null, __( 'Free shipping progress', 'wub-commerce-engine' ) ),
				el( 'p', null, __( 'Shows how much more to spend for free shipping. Hidden when no minimum-spend free shipping rule applies.', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
