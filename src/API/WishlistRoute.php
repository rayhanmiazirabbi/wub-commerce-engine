<?php
/**
 * REST routes for the wishlist.
 *
 *  GET  /wub-engine/v1/wishlist            Logged in: the saved list. Guests: ?ids=1,2 returns display rows only.
 *  POST /wub-engine/v1/wishlist            Logged in: {id, action: add|remove}.
 *  POST /wub-engine/v1/wishlist/merge      Logged in: {ids: []} folds a guest list into the account.
 *
 * Writes require a logged-in user and the REST nonce (core enforces it for cookie auth).
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\API;

use WubEngine\Modules\Wishlist\WishlistStore;
use WubEngine\Search\ProductRow;

defined( 'ABSPATH' ) || exit;

/**
 * Wishlist endpoints.
 */
final class WishlistRoute {

	/**
	 * Constructor.
	 *
	 * @param WishlistStore $store   Account storage.
	 * @param RateLimiter   $limiter Rate limiter.
	 */
	public function __construct( private WishlistStore $store, private RateLimiter $limiter ) {}

	/**
	 * Hook route registration.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			SearchRoute::NAMESPACE_,
			'/wishlist',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'read' ),
					'permission_callback' => '__return_true', // Guests get public catalogue rows only.
					'args'                => array(
						'ids'    => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'fields' => array(
							'type' => 'string',
							'enum' => array( 'ids', 'rows' ),
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'write' ),
					'permission_callback' => array( $this, 'can_write' ),
					'args'                => array(
						'id'     => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 1,
						),
						'action' => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'add', 'remove' ),
						),
					),
				),
			)
		);

		register_rest_route(
			SearchRoute::NAMESPACE_,
			'/wishlist/merge',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'merge' ),
				'permission_callback' => array( $this, 'can_write' ),
				'args'                => array(
					'ids' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'integer' ),
						'maxItems' => WishlistStore::MAX,
					),
				),
			)
		);
	}

	/**
	 * Writes need an account.
	 */
	public function can_write(): bool {
		return is_user_logged_in();
	}

	/**
	 * Read the list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function read( \WP_REST_Request $request ) {
		if ( ! $this->limiter->allow() ) {
			return $this->limited();
		}

		if ( is_user_logged_in() ) {
			$ids = $this->store->get( get_current_user_id() );
		} else {
			$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'ids' ) ) ) ) ) ), 0, WishlistStore::MAX );
		}

		$body = array( 'ids' => $ids );
		if ( 'ids' !== $request->get_param( 'fields' ) ) {
			$body['results'] = $this->rows( $ids );
		}

		$response = new \WP_REST_Response( $body );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Add or remove one product.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function write( \WP_REST_Request $request ) {
		if ( ! $this->limiter->allow() ) {
			return $this->limited();
		}
		$user = get_current_user_id();
		$id   = (int) $request->get_param( 'id' );
		$ids  = 'add' === $request->get_param( 'action' ) ? $this->store->add( $user, $id ) : $this->store->remove( $user, $id );

		return new \WP_REST_Response( array( 'ids' => $ids ) );
	}

	/**
	 * Fold a guest list into the account.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function merge( \WP_REST_Request $request ) {
		if ( ! $this->limiter->allow() ) {
			return $this->limited();
		}
		$ids = array_map( 'absint', (array) $request->get_param( 'ids' ) );

		return new \WP_REST_Response( array( 'ids' => $this->store->merge( get_current_user_id(), $ids ) ) );
	}

	/**
	 * Display rows for ids, in order, skipping anything no longer public.
	 *
	 * @param int[] $ids Product ids.
	 * @return array<int,array<string,mixed>>
	 */
	private function rows( array $ids ): array {
		$rows = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof \WC_Product && 'publish' === $product->get_status() && $product->is_visible() ) {
				$rows[] = ProductRow::from( $product );
			}
		}
		return $rows;
	}

	/**
	 * Rate-limit error.
	 */
	private function limited(): \WP_Error {
		return new \WP_Error( 'wub_engine_rate_limited', __( 'Too many requests. Try again shortly.', 'wub-commerce-engine' ), array( 'status' => 429 ) );
	}
}
