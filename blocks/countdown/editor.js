( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'wub-engine/countdown', {
		edit: function ( props ) {
			var blockProps = wp.blockEditor.useBlockProps();
			var attrs = props.attributes;
			return el(
				'div',
				blockProps,
				el(
					wp.blockEditor.InspectorControls,
					null,
					el(
						wp.components.PanelBody,
						{ title: __( 'Settings', 'wub-commerce-engine' ) },
						el( wp.components.TextControl, {
							label: __( 'Label', 'wub-commerce-engine' ),
							value: attrs.label,
							placeholder: __( 'Sale ends in', 'wub-commerce-engine' ),
							onChange: function ( label ) {
								props.setAttributes( { label: label } );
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
				el( 'strong', null, attrs.label || __( 'Sale ends in', 'wub-commerce-engine' ) ),
				el( 'p', null, __( 'Counts down to the product sale end date. Hidden when the product has no scheduled sale end.', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
