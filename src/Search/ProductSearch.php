<?php
/**
 * Default search backend: WooCommerce's own product search (title, content, excerpt and SKU).
 *
 * External engines (Meilisearch, Typesense, OpenSearch) will replace this through the
 * `wub_engine_search_results` filter without changing the REST contract.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Product search with a short-TTL cache.
 */
final class ProductSearch {

	public const MIN_LENGTH = 2;
	public const MAX_LENGTH = 80;
	public const LIMIT      = 6;
	private const CACHE_TTL = 60;

	/**
	 * Find products matching a term.
	 *
	 * @param string $term Raw search term.
	 * @return array<int,array<string,mixed>> Result rows; empty when the term is too short.
	 */
	public function search( string $term ): array {
		$term = trim( mb_substr( $term, 0, self::MAX_LENGTH ) );
		if ( mb_strlen( $term ) < self::MIN_LENGTH ) {
			return array();
		}

		// Product writes bump this version, which retires every cached result at once.
		$version = \WC_Cache_Helper::get_transient_version( 'product' );
		$key     = 'wub_engine_s_' . md5( $version . '|' . mb_strtolower( $term ) );

		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		/**
		 * Product data store.
		 *
		 * @var \WC_Product_Data_Store_CPT $store
		 */
		$store = \WC_Data_Store::load( 'product' );
		$ids   = $store->search_products( wc_clean( $term ), '', false, false, self::LIMIT );

		$rows = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( ! $product instanceof \WC_Product || 'publish' !== $product->get_status() || ! $product->is_visible() ) {
				continue;
			}
			$rows[] = $this->row( $product );
		}

		/**
		 * Filter instant search results, e.g. to swap in an external search engine.
		 *
		 * @param array<int,array<string,mixed>> $rows Result rows.
		 * @param string                         $term Search term.
		 */
		$rows = (array) apply_filters( 'wub_engine_search_results', $rows, $term );

		set_transient( $key, $rows, self::CACHE_TTL );
		return $rows;
	}

	/**
	 * Shape one product for the REST response. Plain text only; the client escapes nothing it renders as markup.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string,mixed>
	 */
	private function row( \WC_Product $product ): array {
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
