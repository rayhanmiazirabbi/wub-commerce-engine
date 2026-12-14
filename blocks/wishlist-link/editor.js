( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;

	// Static preview of the header icon; the live count and URL come from PHP on the front end.
	wp.blocks.registerBlockType( 'wub-engine/wishlist-link', {
		edit: function () {
			return el(
				'a',
				wp.blockEditor.useBlockProps( {
					className: 'wub-hdr-link wub-hdr-link--wishlist',
					href: '#',
					title: wp.i18n.__( 'Wishlist', 'wub-commerce-engine' ),
					onClick: function ( event ) {
						event.preventDefault();
					},
				} ),
				el(
					'svg',
					{ 'aria-hidden': true, focusable: false, width: 22, height: 22, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round' },
					el( 'path', { d: 'M12 20.5s-7.5-4.6-9.2-9.4C1.7 7.8 3.6 4.5 7 4.5c2 0 3.5 1.1 5 3 1.5-1.9 3-3 5-3 3.4 0 5.3 3.3 4.2 6.6-1.7 4.8-9.2 9.4-9.2 9.4z' } )
				),
				el( 'span', { className: 'screen-reader-text' }, wp.i18n.__( 'Wishlist', 'wub-commerce-engine' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
