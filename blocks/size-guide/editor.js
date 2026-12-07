( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'wub-engine/size-guide', {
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
							label: __( 'Button label', 'wub-commerce-engine' ),
							value: attrs.label,
							placeholder: __( 'Size guide', 'wub-commerce-engine' ),
							onChange: function ( label ) {
								props.setAttributes( { label: label } );
							},
						} ),
						el( wp.components.TextControl, {
							label: __( 'Only for these category slugs (comma separated, blank for all products)', 'wub-commerce-engine' ),
							value: ( attrs.categories || [] ).join( ', ' ),
							onChange: function ( value ) {
								props.setAttributes( {
									categories: value
										.split( ',' )
										.map( function ( slug ) {
											return slug.trim();
										} )
										.filter( Boolean ),
								} );
							},
						} )
					)
				),
				el( 'strong', null, attrs.label || __( 'Size guide', 'wub-commerce-engine' ) ),
				el( wp.blockEditor.InnerBlocks, {
					template: [ [ 'core/table' ] ],
				} )
			);
		},
		save: function () {
			return el( wp.blockEditor.InnerBlocks.Content );
		},
	} );
} )( window.wp );
