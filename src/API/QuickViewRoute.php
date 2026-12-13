<?php
/**
 * REST route: GET /wub-engine/v1/quick-view?id=12
 *
 * Public catalogue data for one product, as plain text. The client renders every field with
 * textContent, never as markup.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\API;

use WubEngine\Search\ProductRow;

defined( 'ABSPATH' ) || exit;

/**
 * Quick view endpoint.
 */
final class QuickViewRoute {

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
			'/quick-view',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true', // Public catalogue data only.
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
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

		$product = wc_get_product( (int) $request->get_param( 'id' ) );
		if ( ! $product instanceof \WC_Product || 'publish' !== $product->get_status() || ! $product->is_visible() ) {
			return new \WP_Error( 'wub_engine_not_found', __( 'Product not found.', 'wub-commerce-engine' ), array( 'status' => 404 ) );
		}

		$image_id = $product->get_image_id();
		$row      = ProductRow::from( $product );
		$row      = array_merge(
			$row,
			array(
				'price_html'    => wp_kses(
					$product->get_price_html(),
					array(
						'span' => array( 'class' => true ),
						'bdi'  => array(),
						'del'  => array( 'aria-hidden' => true ),
						'ins'  => array(),
					)
				),
				'image'         => $image_id ? (string) wp_get_attachment_image_url( (int) $image_id, 'woocommerce_single' ) : '',
				'excerpt'       => wp_strip_all_tags( $product->get_short_description() ),
				'rating'        => (float) $product->get_average_rating(),
				'rating_count'  => (int) $product->get_rating_count(),
				'can_quick_add' => self::can_quick_add( $product ),
			)
		);

		$response = new \WP_REST_Response( $row );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Whether a product can go straight to the cart without choosing options.
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function can_quick_add( \WC_Product $product ): bool {
		return $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock() && ! $product->is_sold_individually();
	}
}
