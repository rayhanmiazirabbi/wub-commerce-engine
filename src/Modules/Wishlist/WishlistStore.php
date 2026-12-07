<?php
/**
 * Wishlist storage for logged-in customers: one non-autoloaded user meta entry holding product ids.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Wishlist;

defined( 'ABSPATH' ) || exit;

/**
 * Per-user product id list.
 */
final class WishlistStore {

	public const META = 'wub_engine_wishlist';
	public const MAX  = 200;

	/**
	 * Saved product ids, newest first.
	 *
	 * @param int $user_id User id.
	 * @return int[]
	 */
	public function get( int $user_id ): array {
		$stored = get_user_meta( $user_id, self::META, true );
		return is_array( $stored ) ? array_values( array_unique( array_map( 'intval', $stored ) ) ) : array();
	}

	/**
	 * Save a product. Ignores ids that are not public products.
	 *
	 * @param int $user_id    User id.
	 * @param int $product_id Product id.
	 * @return int[] Updated list.
	 */
	public function add( int $user_id, int $product_id ): array {
		$items = $this->get( $user_id );
		if ( ! $this->is_saveable( $product_id ) ) {
			return $items;
		}
		$items = array_slice( array_values( array_unique( array_merge( array( $product_id ), $items ) ) ), 0, self::MAX );
		return $this->put( $user_id, $items );
	}

	/**
	 * Remove a product.
	 *
	 * @param int $user_id    User id.
	 * @param int $product_id Product id.
	 * @return int[] Updated list.
	 */
	public function remove( int $user_id, int $product_id ): array {
		return $this->put( $user_id, array_values( array_diff( $this->get( $user_id ), array( $product_id ) ) ) );
	}

	/**
	 * Merge a guest's local list into the account; existing saves keep priority order.
	 *
	 * @param int   $user_id User id.
	 * @param int[] $ids     Guest product ids.
	 * @return int[] Updated list.
	 */
	public function merge( int $user_id, array $ids ): array {
		$items = $this->get( $user_id );
		foreach ( array_slice( array_reverse( $ids ), 0, self::MAX ) as $id ) {
			$id = (int) $id;
			if ( ! in_array( $id, $items, true ) && $this->is_saveable( $id ) ) {
				array_unshift( $items, $id );
			}
		}
		return $this->put( $user_id, array_slice( $items, 0, self::MAX ) );
	}

	/**
	 * Only published, visible products can be saved.
	 *
	 * @param int $product_id Product id.
	 */
	private function is_saveable( int $product_id ): bool {
		$product = $product_id > 0 ? wc_get_product( $product_id ) : false;
		return $product instanceof \WC_Product && 'publish' === $product->get_status() && $product->is_visible();
	}

	/**
	 * Persist a list without autoloading it.
	 *
	 * @param int   $user_id User id.
	 * @param int[] $items   Product ids.
	 * @return int[]
	 */
	private function put( int $user_id, array $items ): array {
		update_user_meta( $user_id, self::META, $items );
		return $items;
	}
}
