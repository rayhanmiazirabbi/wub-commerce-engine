<?php
/**
 * REST route: GET /wub-engine/v1/quick-view?id=12
 *
 * Public catalogue data with sanitised WooCommerce price markup.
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
		if ( ! $product instanceof \WC_Product || 'publish' !== $product->get_status() || ! $product->is_visible() || post_password_required( $product->get_id() ) ) {
			return new \WP_Error( 'wub_engine_not_found', __( 'Product not found.', 'wub-commerce-engine' ), array( 'status' => 404 ) );
		}

		$response = new \WP_REST_Response( self::preview( $product ) + ProductRow::from( $product ) );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Shared public preview for card markup and legacy requests.
	 *
	 * @param \WC_Product $product Visible product.
	 * @return array<string,mixed>
	 */
	public static function preview( \WC_Product $product ): array {
		$image_id = $product->get_image_id();

		return array(
			'id'            => $product->get_id(),
			'title'         => wp_strip_all_tags( $product->get_name() ),
			'url'           => $product->get_permalink(),
			'sku'           => $product->get_sku(),
			'in_stock'      => $product->is_in_stock(),
			'options'       => $product instanceof \WC_Product_Variable ? self::options( $product ) : array(),
			'max_qty'       => $product->get_max_purchase_quantity(),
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
		);
	}

	/**
	 * Include option labels and values without loading every variation on the shop page.
	 *
	 * @param \WC_Product_Variable $product Variable product.
	 * @return array<int,array<string,mixed>>
	 */
	private static function options( \WC_Product_Variable $product ): array {
		$fields = array();
		foreach ( $product->get_variation_attributes() as $name => $values ) {
			$choices = array();
			if ( taxonomy_exists( $name ) ) {
				foreach ( wc_get_product_terms( $product->get_id(), $name ) as $term ) {
					if ( in_array( $term->slug, $values, true ) ) {
						$choices[] = array( $term->slug, $term->name );
					}
				}
			} else {
				foreach ( $values as $value ) {
					$choices[] = array( $value, $value );
				}
			}

			$fields[] = array(
				'name'    => wc_variation_attribute_name( $name ),
				'label'   => wc_attribute_label( $name, $product ),
				'default' => $product->get_variation_default_attribute( $name ),
				'choices' => $choices,
			);
		}
		return $fields;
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
