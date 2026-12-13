<?php
/**
 * The record sent to an external search engine for one product.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Product search document.
 */
final class ProductDocument {

	/**
	 * Build the document. Only public catalogue text: no prices, stock counts or private meta.
	 *
	 * @param \WC_Product $product Product.
	 * @return array{id:int,title:string,sku:string,search_text:string}
	 */
	public static function from( \WC_Product $product ): array {
		$terms = wp_get_post_terms( $product->get_id(), array( 'product_cat', 'product_tag' ), array( 'fields' => 'names' ) );

		$parts = array(
			$product->get_name(),
			$product->get_sku(),
			$product->get_short_description(),
			is_array( $terms ) ? implode( ' ', $terms ) : '',
		);

		return array(
			'id'          => $product->get_id(),
			'title'       => wp_strip_all_tags( $product->get_name() ),
			'sku'         => $product->get_sku(),
			'search_text' => TextNormalizer::normalize( wp_strip_all_tags( implode( ' ', $parts ) ) ),
		);
	}

	/**
	 * Whether a product belongs in the index.
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function indexable( \WC_Product $product ): bool {
		return 'publish' === $product->get_status() && $product->is_visible();
	}
}
