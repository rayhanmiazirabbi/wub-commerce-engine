<?php
/**
 * Comparison data for one product: display row plus plain-text specifications.
 *
 * Only values the product actually has are returned; empty specs are left out rather than filled in.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Compare;

use WubEngine\Search\ProductRow;

defined( 'ABSPATH' ) || exit;

/**
 * Builds comparison rows.
 */
final class CompareData {

	/**
	 * Build a comparison row.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string,mixed>
	 */
	public function row( \WC_Product $product ): array {
		$row = ProductRow::from( $product );

		$reviews        = (int) $product->get_review_count();
		$row['rating']  = $reviews > 0 ? round( (float) $product->get_average_rating(), 1 ) : null;
		$row['reviews'] = $reviews;
		$row['specs']   = $this->specs( $product );

		return $row;
	}

	/**
	 * Specifications as label => text.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string,string>
	 */
	private function specs( \WC_Product $product ): array {
		$specs = array();

		if ( $product->has_weight() ) {
			$specs[ __( 'Weight', 'wub-commerce-engine' ) ] = wc_format_weight( (float) $product->get_weight() );
		}
		if ( $product->has_dimensions() ) {
			$specs[ __( 'Dimensions', 'wub-commerce-engine' ) ] = wc_format_dimensions( $product->get_dimensions( false ) );
		}

		foreach ( $product->get_attributes() as $key => $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute || ! $attribute->get_visible() ) {
				continue;
			}
			$value = wp_strip_all_tags( $product->get_attribute( (string) $key ) );
			if ( '' !== $value ) {
				$specs[ wc_attribute_label( $attribute->get_name(), $product ) ] = $value;
			}
		}

		return $specs;
	}
}
