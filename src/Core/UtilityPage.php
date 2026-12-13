<?php
/**
 * Front-end pages that host a module's block (Wishlist, Compare).
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Creates one published page per key on first use and remembers its ID, so the
 * header links and empty states always have somewhere to point.
 */
final class UtilityPage {

	/**
	 * Option name holding the page ID.
	 *
	 * @param string $key Page key.
	 */
	private static function option( string $key ): string {
		return 'wub_engine_page_' . $key;
	}

	/**
	 * Page ID, creating the page when it does not exist.
	 *
	 * @param string $key     Page key, e.g. `wishlist`.
	 * @param string $title   Page title.
	 * @param string $content Block markup for the page body.
	 */
	public static function ensure( string $key, string $title, string $content ): int {
		$id = (int) get_option( self::option( $key ) );
		if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
			return $id;
		}

		$id = (int) wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_name'    => $key,
				'post_content' => $content,
			)
		);
		if ( $id > 0 ) {
			update_option( self::option( $key ), $id, false );
		}
		return $id;
	}

	/**
	 * Permalink of the page, or an empty string if it has not been created.
	 *
	 * @param string $key Page key.
	 */
	public static function url( string $key ): string {
		$id = (int) get_option( self::option( $key ) );
		return $id > 0 && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}
}
