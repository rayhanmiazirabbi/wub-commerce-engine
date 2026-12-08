<?php
/**
 * Shared markup for empty-state calls to action.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Empty-state helpers.
 */
final class EmptyState {

	/**
	 * Escaped "Browse products" link to the shop page, or an empty string without WooCommerce.
	 */
	public static function shop_link(): string {
		if ( ! function_exists( 'wc_get_page_permalink' ) ) {
			return '';
		}
		return sprintf(
			'<p><a class="wub-empty__cta" href="%1$s">%2$s</a></p>',
			esc_url( wc_get_page_permalink( 'shop' ) ),
			esc_html__( 'Browse products', 'wub-commerce-engine' )
		);
	}
}
