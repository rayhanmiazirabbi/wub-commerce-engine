( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;

	// Static preview of the header icon; the live count and URL come from PHP on the front end.
	wp.blocks.registerBlockType( 'wub-engine/compare-link', {
		edit: function () {
			return el(
				'a',
				wp.blockEditor.useBlockProps( {
					className: 'wub-hdr-link wub-hdr-link--compare',
					href: '#',
					title: wp.i18n.__( 'Compare products', 'wub-commerce-engine' ),
					onClick: function ( event ) {
						event.preventDefault();
					},
				} ),
				el(
					'svg',
					{ 'aria-hidden': true, focusable: false, width: 22, height: 22, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round' },
					el( 'path', { d: 'M7 4 3 8l4 4M3 8h14M17 20l4-4-4-4M21 16H7' } )
				),
				el( 'span', { className: 'screen-reader-text' }, wp.i18n.__( 'Compare products', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
