( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'wub-engine/product-qa', {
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
							placeholder: __( 'Questions and answers', 'wub-commerce-engine' ),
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
				el( 'strong', null, attrs.title || __( 'Questions and answers', 'wub-commerce-engine' ) ),
				el( 'p', null, __( 'Shows approved questions with answers, and a form to ask a new question.', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
