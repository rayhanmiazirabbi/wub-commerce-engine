<?php
/**
 * Plugin Name:       WUB Commerce Engine
 * Description:       Optional commerce modules for the WUB Shop theme, each switchable and loaded only when needed.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Requires Plugins:  woocommerce
 * Update URI:        https://github.com/rayhanmiazirabbi/wub-commerce-engine
 * Author:            WUB
 * License:           GPL-2.0-or-later
 * Text Domain:       wub-commerce-engine
 *
 * @package WubEngine
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'WUB_ENGINE_VERSION', '0.1.0' );
define( 'WUB_ENGINE_FILE', __FILE__ );
define( 'WUB_ENGINE_DIR', plugin_dir_path( __FILE__ ) );
define( 'WUB_ENGINE_URL', plugin_dir_url( __FILE__ ) );

// Dependency-free PSR-4 autoloader so the plugin runs without `composer install`.
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'WubEngine\\';
		if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
			return;
		}
		$path = WUB_ENGINE_DIR . 'src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

/*
 * Updates from GitHub releases through Dashboard → Updates, matching `Update URI`
 * above. Only in wp-admin, cron and WP-CLI, and only the updater classes from
 * vendor/: Composer's full autoloader eagerly includes files the rest of the
 * plugin loads on demand.
 */
if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	spl_autoload_register(
		static function ( string $class_name ): void {
			$prefix = 'WubUpdater\\V1\\';
			if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
				return;
			}
			$path = WUB_ENGINE_DIR . 'vendor/wub/updater/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}
	);
	if ( class_exists( \WubUpdater\V1\Updater::class ) ) {
		\WubUpdater\V1\Updater::boot(
			\WubUpdater\V1\Package::plugin( plugin_basename( WUB_ENGINE_FILE ), WUB_ENGINE_VERSION, 'rayhanmiazirabbi/wub-commerce-engine' )
		);
	}
}

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WUB_ENGINE_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		\WubEngine\Core\Plugin::instance()->boot();
	}
);
