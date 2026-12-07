( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'wub-engine/cart-recommendations', {
		edit: function ( props ) {
			var attrs = props.attributes;
			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el(
					wp.blockEditor.InspectorControls,
					null,
					el(
						wp.components.PanelBody,
						{ title: __( 'Settings', 'wub-commerce-engine' ) },
						el( wp.components.TextControl, {
							label: __( 'Heading', 'wub-commerce-engine' ),
							value: attrs.title,
							placeholder: __( 'You may also like', 'wub-commerce-engine' ),
							onChange: function ( title ) {
								props.setAttributes( { title: title } );
							},
						} ),
						el( wp.components.RangeControl, {
							label: __( 'Products to show', 'wub-commerce-engine' ),
							value: attrs.limit,
							min: 1,
							max: 8,
							onChange: function ( limit ) {
								props.setAttributes( { limit: limit } );
							},
						} )
					)
				),
				el( 'strong', null, attrs.title || __( 'You may also like', 'wub-commerce-engine' ) ),
				el( 'p', null, __( 'Shows the cross-sells set on products in the cart. Hidden when there are none.', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
