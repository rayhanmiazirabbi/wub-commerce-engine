<?php
/**
 * REST route: POST /wub-engine/v1/review-helpful
 *
 * Public, so it is rate limited and de-duplicated: one vote per account, or per hashed
 * IP and user agent for guests. Only approved product reviews accept votes.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\API;

use WubEngine\Modules\Reviews\Reviews;

defined( 'ABSPATH' ) || exit;

/**
 * Helpful-vote endpoint.
 */
final class ReviewHelpfulRoute {

	/**
	 * Most voter hashes kept per review, to bound meta size.
	 */
	private const MAX_VOTERS = 1000;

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
			'/review-helpful',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true', // Public vote, guarded below.
				'args'                => array(
					'comment_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Record a vote.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( \WP_REST_Request $request ) {
		if ( ! $this->limiter->allow() ) {
			return new \WP_Error( 'wub_engine_rate_limited', __( 'Too many requests. Try again shortly.', 'wub-commerce-engine' ), array( 'status' => 429 ) );
		}

		$comment = get_comment( (int) $request->get_param( 'comment_id' ) );
		if ( ! $comment instanceof \WP_Comment || 'review' !== $comment->comment_type || '1' !== $comment->comment_approved || 'publish' !== get_post_status( (int) $comment->comment_post_ID ) ) {
			return new \WP_Error( 'wub_engine_bad_review', __( 'This review cannot be voted on.', 'wub-commerce-engine' ), array( 'status' => 400 ) );
		}

		$id    = (int) $comment->comment_ID;
		$voter = $this->voter_hash();
		$list  = get_comment_meta( $id, Reviews::VOTERS, true );
		$list  = is_array( $list ) ? $list : array();
		$count = (int) get_comment_meta( $id, Reviews::HELPFUL, true );

		if ( ! in_array( $voter, $list, true ) ) {
			$list[] = $voter;
			update_comment_meta( $id, Reviews::VOTERS, array_slice( $list, -self::MAX_VOTERS ) );
			++$count;
			update_comment_meta( $id, Reviews::HELPFUL, $count );
		}

		$response = new \WP_REST_Response( array( 'count' => $count ) );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Salted hash identifying the voter without storing an address.
	 */
	private function voter_hash(): string {
		$user = get_current_user_id();
		if ( $user ) {
			return wp_hash( 'u' . $user );
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return wp_hash( 'g' . $ip . '|' . $ua );
	}
}
