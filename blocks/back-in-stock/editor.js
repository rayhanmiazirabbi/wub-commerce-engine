( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'wub-engine/back-in-stock', {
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
							placeholder: __( 'Email me when it is back', 'wub-commerce-engine' ),
							onChange: function ( title ) {
								props.setAttributes( { title: title } );
							},
						} ),
						el( wp.components.TextControl, {
							label: __( 'Product ID (blank for the current product)', 'wub-commerce-engine' ),
							type: 'number',
							value: attrs.productId || '',
							onChange: function ( value ) {
								props.setAttributes( { productId: parseInt( value, 10 ) || 0 } );
							},
						} )
					)
				),
				el( 'strong', null, attrs.title || __( 'Email me when it is back', 'wub-commerce-engine' ) ),
				el( 'p', null, __( 'Shows an email form only while the product (or one of its variations) is out of stock.', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
