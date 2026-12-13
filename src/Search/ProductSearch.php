<?php
/**
 * Default search backend: WooCommerce's own product search (title, content, excerpt and SKU).
 *
 * When an external engine is configured (see ExternalSearch) it supplies the ids, and WooCommerce
 * still builds the rows so visibility and prices are always live. If the engine fails the request
 * falls back to WooCommerce's lookup. The `wub_engine_search_results` filter still runs last.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search;

use WubEngine\Search\Adapters\SearchAdapter;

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
	 * Constructor.
	 *
	 * @param SearchAdapter|null $adapter External engine, or null for WooCommerce's own lookup.
	 */
	public function __construct( private ?SearchAdapter $adapter = null ) {}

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
		$key     = 'wub_engine_s_' . md5( $version . '|' . ( $this->adapter?->name() ?? 'wc' ) . '|' . mb_strtolower( $term ) );

		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$ids = $this->adapter?->search_ids( TextNormalizer::normalize( $term ), self::LIMIT );
		if ( null === $ids ) {
			/**
			 * Product data store.
			 *
			 * @var \WC_Product_Data_Store_CPT $store
			 */
			$store = \WC_Data_Store::load( 'product' );
			$ids   = $store->search_products( wc_clean( $term ), '', false, false, self::LIMIT );
		}

		$rows = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( ! $product instanceof \WC_Product || 'publish' !== $product->get_status() || ! $product->is_visible() ) {
				continue;
			}
			$rows[] = ProductRow::from( $product );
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
}
