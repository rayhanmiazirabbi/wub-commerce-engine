<?php
/**
 * REST route: GET /wub-engine/v1/search?q=term
 *
 * Public by design (it returns only what the storefront already shows), so protection is
 * input limits, a rate limit and a short-TTL cache rather than authentication.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\API;

use WubEngine\Search\ProductSearch;

defined( 'ABSPATH' ) || exit;

/**
 * Instant search endpoint.
 */
final class SearchRoute {

	public const NAMESPACE_ = 'wub-engine/v1';

	/**
	 * Constructor.
	 *
	 * @param ProductSearch $search  Search backend.
	 * @param RateLimiter   $limiter Rate limiter.
	 */
	public function __construct( private ProductSearch $search, private RateLimiter $limiter ) {}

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
			self::NAMESPACE_,
			'/search',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true', // Public catalogue data only.
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static fn( $value ): bool => is_string( $value ),
					),
				),
			)
		);
	}

	/**
	 * Answer a search request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( \WP_REST_Request $request ) {
		if ( ! $this->limiter->allow() ) {
			$error = new \WP_Error( 'wub_engine_rate_limited', __( 'Too many searches. Try again shortly.', 'wub-commerce-engine' ), array( 'status' => 429 ) );
			return $error;
		}

		$response = new \WP_REST_Response( array( 'results' => $this->search->search( (string) $request->get_param( 'q' ) ) ) );
		$response->header( 'Cache-Control', 'public, max-age=60' );
		return $response;
	}
}
