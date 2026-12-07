<?php
/**
 * Compact product shape shared by the search and recently viewed endpoints.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Plain-text product row. The client renders every field with textContent, never as markup.
 */
final class ProductRow {

	/**
	 * Shape one product.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string,mixed>
	 */
	public static function from( \WC_Product $product ): array {
		$image_id = $product->get_image_id();

		return array(
			'id'       => $product->get_id(),
			'title'    => wp_strip_all_tags( $product->get_name() ),
			'url'      => get_permalink( $product->get_id() ),
			'image'    => $image_id ? (string) wp_get_attachment_image_url( (int) $image_id, 'thumbnail' ) : '',
			'price'    => html_entity_decode( wp_strip_all_tags( $product->get_price_html() ), ENT_QUOTES, 'UTF-8' ),
			'sku'      => $product->get_sku(),
			'in_stock' => $product->is_in_stock(),
		);
	}
}
