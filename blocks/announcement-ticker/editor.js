( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'wub-engine/announcement-ticker', {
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
						{ title: __( 'Schedule (optional)', 'wub-commerce-engine' ) },
						el( wp.components.TextControl, {
							label: __( 'Show from', 'wub-commerce-engine' ),
							type: 'datetime-local',
							value: attrs.startsAt,
							onChange: set( 'startsAt' ),
						} ),
						el( wp.components.TextControl, {
							label: __( 'Show until', 'wub-commerce-engine' ),
							type: 'datetime-local',
							value: attrs.endsAt,
							onChange: set( 'endsAt' ),
						} )
					)
				),
				el( wp.components.TextareaControl, {
					label: __( 'Announcements, one per line', 'wub-commerce-engine' ),
					value: attrs.messages,
					onChange: set( 'messages' ),
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
