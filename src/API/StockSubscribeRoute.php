<?php
/**
 * REST route: POST /wub-engine/v1/stock-subscribe
 *
 * Public, so it is rate limited, honeypot-guarded and only accepts products that are really
 * out of stock. The reply is the same whether or not the email was already subscribed.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\API;

use WubEngine\Modules\BackInStock\SubscriptionStore;

defined( 'ABSPATH' ) || exit;

/**
 * Back-in-stock subscribe endpoint.
 */
final class StockSubscribeRoute {

	/**
	 * Constructor.
	 *
	 * @param SubscriptionStore $store   Subscription table.
	 * @param RateLimiter       $limiter Rate limiter.
	 */
	public function __construct( private SubscriptionStore $store, private RateLimiter $limiter ) {}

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
			'/stock-subscribe',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true', // Public sign-up form, guarded below.
				'args'                => array(
					'product_id'   => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'variation_id' => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'email'        => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_email',
					),
					'website'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Store a subscription.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( \WP_REST_Request $request ) {
		if ( ! $this->limiter->allow() ) {
			return new \WP_Error( 'wub_engine_rate_limited', __( 'Too many requests. Try again shortly.', 'wub-commerce-engine' ), array( 'status' => 429 ) );
		}

		$ok = new \WP_REST_Response( array( 'message' => __( 'Thanks. We will email you once, when it is back in stock.', 'wub-commerce-engine' ) ) );
		$ok->header( 'Cache-Control', 'private, no-store' );

		// The honeypot field is hidden from people; a filled one is a bot. Pretend success.
		if ( '' !== (string) $request->get_param( 'website' ) ) {
			return $ok;
		}

		$email = (string) $request->get_param( 'email' );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'wub_engine_bad_email', __( 'Enter a valid email address.', 'wub-commerce-engine' ), array( 'status' => 400 ) );
		}

		$product_id   = (int) $request->get_param( 'product_id' );
		$variation_id = (int) $request->get_param( 'variation_id' );
		if ( ! $this->is_waitable( $product_id, $variation_id ) ) {
			return new \WP_Error( 'wub_engine_not_out_of_stock', __( 'This product is not out of stock.', 'wub-commerce-engine' ), array( 'status' => 400 ) );
		}

		if ( ! $this->store->add( $product_id, $variation_id, $email, get_current_user_id() ) ) {
			return new \WP_Error( 'wub_engine_store_failed', __( 'Could not save your request. Please try again.', 'wub-commerce-engine' ), array( 'status' => 500 ) );
		}
		return $ok;
	}

	/**
	 * Whether a product or variation is public and out of stock.
	 *
	 * @param int $product_id   Product id.
	 * @param int $variation_id Variation id, or 0.
	 */
	private function is_waitable( int $product_id, int $variation_id ): bool {
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof \WC_Product || 'publish' !== $product->get_status() || ! $product->is_visible() ) {
			return false;
		}
		if ( $variation_id ) {
			$variation = wc_get_product( $variation_id );
			return $product->is_type( 'variable' )
				&& $variation instanceof \WC_Product_Variation
				&& $variation->get_parent_id() === $product_id
				&& 'outofstock' === $variation->get_stock_status();
		}
		return $product->is_type( 'simple' ) && 'outofstock' === $product->get_stock_status();
	}
}
