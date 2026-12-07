( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'wub-engine/recently-viewed', {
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
							label: __( 'Heading', 'wub-commerce-engine' ),
							value: attrs.title,
							onChange: function ( title ) {
								props.setAttributes( { title: title } );
							},
						} ),
						el( wp.components.RangeControl, {
							label: __( 'Products to show', 'wub-commerce-engine' ),
							value: attrs.limit,
							min: 1,
							max: 12,
							onChange: function ( limit ) {
								props.setAttributes( { limit: limit } );
							},
						} )
					)
				),
				el( 'strong', null, attrs.title ),
				el( 'p', null, __( 'Shows the products this visitor viewed. Hidden until they have viewed some.', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
