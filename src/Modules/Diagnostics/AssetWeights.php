<?php
/**
 * Splits the assets a page printed into theme, engine, WooCommerce, core, other plugins and third party.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Asset weight breakdown.
 */
final class AssetWeights {

	private const MAX_FILE = 1048576;

	/**
	 * Count and weigh printed scripts and styles.
	 *
	 * @return array<string,array{n:int,raw:int,gz:int}> Category => files, bytes, gzipped bytes. Third-party files have no size.
	 */
	public static function measure(): array {
		$out = array();
		foreach ( array( wp_styles(), wp_scripts() ) as $deps ) {
			foreach ( (array) $deps->done as $handle ) {
				$src = isset( $deps->registered[ $handle ] ) ? (string) $deps->registered[ $handle ]->src : '';
				if ( '' === $src ) {
					continue; // Inline-only handle.
				}
				$category           = self::category( $src );
				$out[ $category ] ??= array(
					'n'   => 0,
					'raw' => 0,
					'gz'  => 0,
				);
				++$out[ $category ]['n'];

				$path = self::local_path( $src );
				if ( null !== $path ) {
					$size = (int) filesize( $path );
					if ( $size > 0 && $size <= self::MAX_FILE ) {
						$out[ $category ]['raw'] += $size;
						$data                     = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
						$out[ $category ]['gz']  += false === $data ? 0 : strlen( (string) gzencode( $data, 6 ) );
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Category for a source URL.
	 *
	 * @param string $src Asset URL.
	 */
	public static function category( string $src ): string {
		if ( str_starts_with( $src, '//' ) || ( preg_match( '#^https?://#', $src ) && ! str_starts_with( $src, site_url() ) && ! str_starts_with( $src, content_url() ) && ! str_starts_with( $src, includes_url() ) ) ) {
			return 'third-party';
		}
		return match ( true ) {
			str_contains( $src, '/wub-commerce-engine/' ) => 'engine',
			str_contains( $src, '/plugins/woocommerce/' ) => 'woocommerce',
			str_contains( $src, '/themes/' )              => 'theme',
			str_contains( $src, '/wp-includes/' ), str_contains( $src, '/wp-admin/' ) => 'core',
			default                                       => 'other-plugins',
		};
	}

	/**
	 * Absolute path of a local asset, or null when it is not a readable file inside this install.
	 *
	 * @param string $src Asset URL.
	 */
	private static function local_path( string $src ): ?string {
		$path = null;
		if ( str_starts_with( $src, content_url() ) ) {
			$path = WP_CONTENT_DIR . substr( $src, strlen( content_url() ) );
		} elseif ( str_starts_with( $src, includes_url() ) ) {
			$path = ABSPATH . 'wp-includes' . substr( $src, strlen( includes_url() ) );
		}
		if ( null === $path ) {
			return null;
		}
		$path = strtok( $path, '?' );
		$real = false === $path ? false : realpath( $path );

		return ( false !== $real && str_starts_with( $real, (string) realpath( ABSPATH ) ) && is_file( $real ) ) ? $real : null;
	}
}
