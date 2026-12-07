<?php
/**
 * REST route: GET /wub-engine/v1/recently-viewed?ids=3,9,12
 *
 * The browser keeps the list of viewed ids in localStorage; the server stores nothing about the visitor.
 * It only turns ids into display rows, skipping anything that is no longer public.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\API;

use WubEngine\Search\ProductRow;

defined( 'ABSPATH' ) || exit;

/**
 * Recently viewed endpoint.
 */
final class RecentlyViewedRoute {

	public const MAX_IDS = 12;

	/**
	 * Constructor.
	 *
	 * @param RateLimiter $limiter Rate limiter.
	 */
	public function __construct( private RateLimiter $limiter ) {}

	/**
	 * Hook route registration.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	/**
	 * Register the route.
	 */
	public function register_route(): void {
		register_rest_route(
			SearchRoute::NAMESPACE_,
			'/recently-viewed',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true', // Public catalogue data only.
				'args'                => array(
					'ids' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Answer a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( \WP_REST_Request $request ) {
		if ( ! $this->limiter->allow() ) {
			return new \WP_Error( 'wub_engine_rate_limited', __( 'Too many requests. Try again shortly.', 'wub-commerce-engine' ), array( 'status' => 429 ) );
		}

		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'ids' ) ) ) ) ) ), 0, self::MAX_IDS );

		// Keep the visitor's order: newest first.
		$rows = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof \WC_Product && 'publish' === $product->get_status() && $product->is_visible() ) {
				$rows[] = ProductRow::from( $product );
			}
		}

		$response = new \WP_REST_Response( array( 'results' => $rows ) );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}
}
