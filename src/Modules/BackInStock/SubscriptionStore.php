<?php
/**
 * Back-in-stock subscriptions: one custom table, one row per email and product.
 *
 * Rows are deleted as soon as the shopper has been told, so only people still waiting are stored.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\BackInStock;

defined( 'ABSPATH' ) || exit;

/**
 * Subscription table access.
 */
final class SubscriptionStore {

	/**
	 * Table name with the site prefix.
	 */
	public function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'wub_stock_subscriptions';
	}

	/**
	 * Create or upgrade the table.
	 */
	public function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = $this->table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				product_id bigint(20) unsigned NOT NULL,
				variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
				email varchar(190) NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_gmt datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY subscriber (email,product_id,variation_id),
				KEY target (product_id,variation_id)
			) {$charset};"
		);
	}

	/**
	 * Add a subscription. Repeating one is a no-op.
	 *
	 * @param int    $product_id   Product id.
	 * @param int    $variation_id Variation id, or 0.
	 * @param string $email        Sanitised email.
	 * @param int    $user_id      Account id, or 0 for guests.
	 * @return bool False when the row could not be stored.
	 */
	public function add( int $product_id, int $variation_id, string $email, int $user_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . $this->table() . ' (product_id, variation_id, email, user_id, created_gmt) VALUES (%d, %d, %s, %d, %s)', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
				$product_id,
				$variation_id,
				strtolower( $email ),
				$user_id,
				gmdate( 'Y-m-d H:i:s' )
			)
		);
		return false !== $result;
	}

	/**
	 * A batch of subscriptions waiting on one product or variation.
	 *
	 * @param int $product_id   Product id (the variation id when $variation_id is set, see below).
	 * @param int $variation_id Variation id, or 0 for a simple product.
	 * @param int $limit        Maximum rows.
	 * @return array<int,object{id:string,email:string,product_id:string,variation_id:string}>
	 */
	public function waiting( int $product_id, int $variation_id, int $limit ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, email, product_id, variation_id FROM ' . $this->table() . ' WHERE product_id = %d AND variation_id = %d ORDER BY id ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
				$product_id,
				$variation_id,
				$limit
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete one subscription.
	 *
	 * @param int $id Row id.
	 */
	public function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
	}

	/**
	 * Every subscription for an email, for privacy export and erasure.
	 *
	 * @param string $email Email address.
	 * @return array<int,object{id:string,product_id:string,variation_id:string,created_gmt:string}>
	 */
	public function for_email( string $email ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, product_id, variation_id, created_gmt FROM ' . $this->table() . ' WHERE email = %s', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
				strtolower( $email )
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete every subscription for an email.
	 *
	 * @param string $email Email address.
	 * @return int Rows removed.
	 */
	public function delete_for_email( string $email ): int {
		global $wpdb;
		return (int) $wpdb->delete( $this->table(), array( 'email' => strtolower( $email ) ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
	}

	/**
	 * Subscriptions made while signed in to an account, newest first.
	 *
	 * Matched on the account id only, so registering with someone else's email address shows nothing.
	 *
	 * @param int $user_id Account id.
	 * @return array<int,object{id:string,product_id:string,variation_id:string,created_gmt:string}>
	 */
	public function for_user( int $user_id ): array {
		global $wpdb;
		if ( $user_id < 1 ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, product_id, variation_id, created_gmt FROM ' . $this->table() . ' WHERE user_id = %d ORDER BY id DESC LIMIT 100', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
				$user_id
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete one subscription, only if it belongs to the account.
	 *
	 * @param int $id      Row id.
	 * @param int $user_id Account id.
	 * @return bool Whether a row was removed.
	 */
	public function delete_for_user( int $id, int $user_id ): bool {
		global $wpdb;
		if ( $user_id < 1 ) {
			return false;
		}
		return (int) $wpdb->delete( $this->table(), array( 'id' => $id, 'user_id' => $user_id ), array( '%d', '%d' ) ) > 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
	}
}
