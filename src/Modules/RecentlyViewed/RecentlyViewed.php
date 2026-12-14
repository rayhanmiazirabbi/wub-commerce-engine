<?php
/**
 * Recently viewed products: remembered in the browser, shown by a block.
 *
 * Nothing is tracked server-side. The list lives in localStorage and only product ids
 * are sent to the endpoint that renders them.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\RecentlyViewed;

use WubEngine\API\RateLimiter;
use WubEngine\API\RecentlyViewedRoute;
use WubEngine\Account\AccountTab;
use WubEngine\API\SearchRoute;
use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Recently viewed module.
 */
final class RecentlyViewed extends AbstractModule {

	private const HANDLE = 'wub-engine-recently-viewed';

	/**
	 * Whether the script is already queued for this request.
	 *
	 * @var bool
	 */
	private bool $queued = false;

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'recently-viewed';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Recently viewed', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Remembers products a shopper viewed, in their own browser, and shows them with a block.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when recently-viewed.js changes.
	 */
	public function js_weight_kb(): float {
		return 1.0;
	}

	/**
	 * Whether the Optimised preset enables it.
	 */
	public function optimised_default(): bool {
		return true;
	}

	/**
	 * Rebuild account endpoints.
	 */
	public function activate(): void {
		AccountTab::flag_flush();
	}

	/**
	 * Rebuild account endpoints.
	 */
	public function deactivate(): void {
		AccountTab::flag_flush();
	}

	/**
	 * Product pages record the visit. Pages that render the block queue the script themselves.
	 */
	public function should_load_assets(): bool {
		return function_exists( 'is_product' ) && is_product();
	}

	/**
	 * Hook the route, block and assets.
	 */
	public function register(): void {
		( new RecentlyViewedRoute( new RateLimiter( 'recently-viewed', 20, 10 ) ) )->register();
		add_action( 'init', array( $this, 'register_block' ) );
		$this->hook_assets();
		// History lives in the browser, so the tab is a shell the script fills, with an empty message.
		( new AccountTab(
			'recently-viewed',
			fn() => __( 'Recently viewed', 'wub-commerce-engine' ),
			fn() => print wp_kses_post(
				$this->render_block(
					array(
						'title'     => '',
						'limit'     => RecentlyViewedRoute::MAX_IDS,
						'emptyText' => __( 'Products you view will show up here, on this device.', 'wub-commerce-engine' ),
					)
				)
			)
		) )->register();
	}

	/**
	 * Register the block.
	 */
	public function register_block(): void {
		register_block_type(
			WUB_ENGINE_DIR . 'blocks/recently-viewed',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);
	}

	/**
	 * Enqueue on product pages so the visit is recorded.
	 */
	protected function enqueue_assets(): void {
		$this->queue();
	}

	/**
	 * Render the block shell. The script fills it, so an empty history leaves it hidden.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public function render_block( array $attributes ): string {
		$this->queue();

		$title = isset( $attributes['title'] ) ? (string) $attributes['title'] : __( 'Recently viewed', 'wub-commerce-engine' );
		$limit = isset( $attributes['limit'] ) ? max( 1, min( RecentlyViewedRoute::MAX_IDS, (int) $attributes['limit'] ) ) : 6;

		$empty = isset( $attributes['emptyText'] ) ? sprintf( '<p class="wub-rv__none" hidden>%s</p>', esc_html( (string) $attributes['emptyText'] ) ) : '';
		$head  = '' !== $title ? sprintf( '<h2 class="wub-rv__title">%s</h2>', esc_html( $title ) ) : '';

		return sprintf(
			'<section %1$s hidden>%2$s%3$s<ul class="wub-rv__list"></ul></section>',
			get_block_wrapper_attributes(
				array(
					'class'      => 'wub-rv',
					'data-limit' => (string) $limit,
				)
			),
			$head,
			$empty
		);
	}

	/**
	 * Queue the script and stylesheet once per request.
	 */
	private function queue(): void {
		if ( $this->queued ) {
			return;
		}
		$this->queued = true;

		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/recently-viewed/recently-viewed.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/recently-viewed/recently-viewed.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubRecentlyViewed = ' . wp_json_encode(
				array(
					'endpoint'  => esc_url_raw( rest_url( SearchRoute::NAMESPACE_ . '/recently-viewed' ) ),
					'productId' => function_exists( 'is_product' ) && is_product() ? get_queried_object_id() : 0,
					'max'       => RecentlyViewedRoute::MAX_IDS,
				)
			) . ';',
			'before'
		);
	}
}
