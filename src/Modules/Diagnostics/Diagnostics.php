<?php
/**
 * Performance diagnostics: sampled response time, memory, queries, asset weight, slow REST routes and
 * a cache check. Admin only, off by default, about 1 % sampling, no overhead when disabled.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Diagnostics;

use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Diagnostics module.
 */
final class Diagnostics extends AbstractModule {

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'diagnostics';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Performance diagnostics', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Admin-only dashboard under WooCommerce: sampled response time, memory, queries, asset weight, slow REST routes and a page-cache check. Samples about 1% of visits and keeps 24 hours.', 'wub-commerce-engine' );
	}

	/**
	 * Hook sampling and the admin page.
	 */
	public function register(): void {
		$store = new SampleStore();
		( new Sampler( $store ) )->register();
		if ( is_admin() ) {
			( new DiagnosticsPage( $store ) )->register();
		}
	}

	/**
	 * Remove stored samples when switched off.
	 */
	public function deactivate(): void {
		( new SampleStore() )->purge();
		delete_transient( DiagnosticsPage::CHECK );
	}
}
