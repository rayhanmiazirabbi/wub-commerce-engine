<?php
/**
 * REST route: GET /wub-engine/v1/compare?ids=3,9
 *
 * The comparison list lives in the browser; this only turns ids into display rows and specs.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\API;

use WubEngine\Modules\Compare\CompareData;

defined( 'ABSPATH' ) || exit;

/**
 * Comparison endpoint.
 */
final class CompareRoute {

	public const MAX_IDS = 4;

	/**
	 * Constructor.
	 *
	 * @param CompareData $data    Row builder.
	 * @param RateLimiter $limiter Rate limiter.
	 */
	public function __construct( private CompareData $data, private RateLimiter $limiter ) {}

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
			'/compare',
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

		$ids  = array_slice( array_values( array_unique( array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'ids' ) ) ) ) ) ), 0, self::MAX_IDS );
		$rows = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof \WC_Product && 'publish' === $product->get_status() && $product->is_visible() ) {
				$rows[] = $this->data->row( $product );
			}
		}

		$response = new \WP_REST_Response( array( 'results' => $rows ) );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}
}
