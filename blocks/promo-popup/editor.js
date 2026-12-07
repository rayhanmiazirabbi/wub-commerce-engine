( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'wub-engine/promo-popup', {
		edit: function ( props ) {
			var blockProps = wp.blockEditor.useBlockProps();
			var attrs = props.attributes;
			var set = function ( key ) {
				return function ( value ) {
					var next = {};
					next[ key ] = value;
					props.setAttributes( next );
				};
			};
			return el(
				'div',
				blockProps,
				el(
					wp.blockEditor.InspectorControls,
					null,
					el(
						wp.components.PanelBody,
						{ title: __( 'Behaviour', 'wub-commerce-engine' ) },
						el( wp.components.RangeControl, {
							label: __( 'Show after (seconds)', 'wub-commerce-engine' ),
							value: attrs.delay,
							min: 0,
							max: 120,
							onChange: set( 'delay' ),
						} ),
						el( wp.components.RangeControl, {
							label: __( 'Stay hidden after dismissal (days)', 'wub-commerce-engine' ),
							value: attrs.hideDays,
							min: 1,
							max: 365,
							onChange: set( 'hideDays' ),
						} )
					)
				),
				el( wp.components.TextControl, {
					label: __( 'Heading', 'wub-commerce-engine' ),
					value: attrs.heading,
					onChange: set( 'heading' ),
				} ),
				el( wp.components.TextareaControl, {
					label: __( 'Text', 'wub-commerce-engine' ),
					value: attrs.text,
					onChange: set( 'text' ),
				} ),
				el( wp.components.TextControl, {
					label: __( 'WooCommerce coupon code', 'wub-commerce-engine' ),
					help: __( 'Must be an existing, published coupon. The popup is hidden if it is expired or used up.', 'wub-commerce-engine' ),
					value: attrs.couponCode,
					onChange: set( 'couponCode' ),
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
