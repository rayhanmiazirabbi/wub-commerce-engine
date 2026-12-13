<?php
/**
 * Instant search: product suggestions under the storefront's product search form.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\InstantSearch;

use WubEngine\API\RateLimiter;
use WubEngine\API\SearchRoute;
use WubEngine\Core\AbstractModule;
use WubEngine\Search\Cli;
use WubEngine\Search\ExternalSearch;
use WubEngine\Search\ProductSearch;

defined( 'ABSPATH' ) || exit;

/**
 * Instant search module.
 */
final class InstantSearch extends AbstractModule {

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'instant-search';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Instant search', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Product suggestions with thumbnails and prices while shoppers type. Searches titles, descriptions and SKUs.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when instant-search.js changes.
	 */
	public function js_weight_kb(): float {
		return 1.8;
	}

	/**
	 * Whether the Optimised preset enables it.
	 */
	public function optimised_default(): bool {
		return true;
	}

	/**
	 * The search form lives in the header, so every storefront page may need it.
	 */
	public function should_load_assets(): bool {
		return ! is_admin() && ! is_cart() && ! is_checkout();
	}

	/**
	 * Hook the REST route and assets.
	 */
	public function register(): void {
		$adapter = ExternalSearch::adapter();
		if ( null !== $adapter ) {
			ExternalSearch::hook_sync( $adapter );
		}
		Cli::register();
		( new SearchRoute( new ProductSearch( $adapter ), new RateLimiter( 'search', 20, 10 ) ) )->register();
		$this->hook_assets();
	}

	/**
	 * Enqueue storefront assets.
	 */
	protected function enqueue_assets(): void {
		wp_enqueue_style( 'wub-engine-instant-search', WUB_ENGINE_URL . 'assets/instant-search/instant-search.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			'wub-engine-instant-search',
			WUB_ENGINE_URL . 'assets/instant-search/instant-search.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			'wub-engine-instant-search',
			'window.wubInstantSearch = ' . wp_json_encode(
				array(
					'endpoint'  => esc_url_raw( rest_url( SearchRoute::NAMESPACE_ . '/search' ) ),
					'minLength' => ProductSearch::MIN_LENGTH,
					'i18n'      => array(
						'viewAll' => __( 'View all results', 'wub-commerce-engine' ),
						'none'    => __( 'No products found', 'wub-commerce-engine' ),
						'outOf'   => __( 'Out of stock', 'wub-commerce-engine' ),
						/* translators: %d: number of products found. */
						'found'   => __( '%d products found', 'wub-commerce-engine' ),
						'error'   => __( 'Search is unavailable right now', 'wub-commerce-engine' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
