<?php
/**
 * Optional external search engine: configuration, index sync and reindex.
 *
 * Configure in wp-config.php so credentials stay out of the database:
 *
 *   define( 'WUB_ENGINE_SEARCH', array(
 *       'engine' => 'meilisearch',          // meilisearch | typesense | opensearch
 *       'url'    => 'http://127.0.0.1:7700',
 *       'key'    => '...',                   // opensearch may use username + password instead
 *       'index'  => 'wub_products',
 *   ) );
 *
 * Without the constant nothing here runs and search uses WooCommerce's own lookup.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search;

use WubEngine\Search\Adapters\Meilisearch;
use WubEngine\Search\Adapters\OpenSearch;
use WubEngine\Search\Adapters\SearchAdapter;
use WubEngine\Search\Adapters\Typesense;

defined( 'ABSPATH' ) || exit;

/**
 * External search wiring.
 */
final class ExternalSearch {

	/**
	 * Build the configured adapter, or null when none is configured.
	 */
	public static function adapter(): ?SearchAdapter {
		if ( ! defined( 'WUB_ENGINE_SEARCH' ) || ! is_array( WUB_ENGINE_SEARCH ) ) {
			return null;
		}
		$config = array_map( 'strval', array_filter( WUB_ENGINE_SEARCH, 'is_scalar' ) );
		$url    = $config['url'] ?? '';
		$index  = $config['index'] ?? 'wub_products';
		if ( '' === $url || '' === $index || ! preg_match( '/^[A-Za-z0-9_-]+$/', $index ) ) {
			return null;
		}

		return match ( $config['engine'] ?? '' ) {
			'meilisearch' => new Meilisearch( $url, $index, $config ),
			'typesense'   => new Typesense( $url, $index, $config ),
			'opensearch'  => new OpenSearch( $url, $index, $config ),
			default       => null,
		};
	}

	/**
	 * Keep the index in step with the catalogue.
	 *
	 * @param SearchAdapter $adapter Engine.
	 */
	public static function hook_sync( SearchAdapter $adapter ): void {
		/**
		 * Return false to stop live index updates, e.g. during a large import (reindex afterwards).
		 *
		 * @param bool $sync Whether to sync on product save.
		 */
		if ( ! apply_filters( 'wub_engine_search_sync', true ) ) {
			return;
		}

		$save = static function ( int $id, ?\WC_Product $product = null ) use ( $adapter ): void {
			$product = $product ?? wc_get_product( $id );
			if ( ! $product instanceof \WC_Product ) {
				return;
			}
			if ( ProductDocument::indexable( $product ) ) {
				$adapter->upsert( array( ProductDocument::from( $product ) ) );
			} else {
				$adapter->delete( $id );
			}
		};
		add_action( 'woocommerce_new_product', $save, 20, 2 );
		add_action( 'woocommerce_update_product', $save, 20, 2 );

		$remove = static function ( int $id ) use ( $adapter ): void {
			if ( 'product' === get_post_type( $id ) ) {
				$adapter->delete( $id );
			}
		};
		add_action( 'wp_trash_post', $remove );
		add_action( 'before_delete_post', $remove );
	}

	/**
	 * Rebuild the whole index.
	 *
	 * @param SearchAdapter $adapter Engine.
	 * @param int           $batch   Products per request.
	 * @param callable|null $progress Called with the running count.
	 * @return int Products indexed, or -1 when the index could not be created.
	 */
	public static function reindex( SearchAdapter $adapter, int $batch = 200, ?callable $progress = null ): int {
		if ( ! $adapter->ensure_index() ) {
			return -1;
		}
		$done = 0;
		$page = 1;
		$full = false;
		do {
			$ids  = wc_get_products(
				array(
					'status' => 'publish',
					'limit'  => $batch,
					'page'   => $page,
					'return' => 'ids',
					'type'   => array_keys( wc_get_product_types() ),
				)
			);
			$docs = array();
			foreach ( $ids as $id ) {
				$product = wc_get_product( (int) $id );
				if ( $product instanceof \WC_Product && ProductDocument::indexable( $product ) ) {
					$docs[] = ProductDocument::from( $product );
				}
			}
			if ( $docs && ! $adapter->upsert( $docs ) ) {
				return -1;
			}
			$done += count( $docs );
			if ( null !== $progress ) {
				$progress( $done );
			}
			wp_cache_flush();
			++$page;
			$full = count( $ids ) === $batch;
		} while ( $full );

		return $done;
	}
}
