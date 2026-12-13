<?php
/**
 * REST route: POST /wub-engine/v1/questions
 *
 * Public, so it is rate limited, honeypot-guarded and only accepts public products. Questions
 * are stored unapproved and appear only after a moderator approves them.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\API;

use WubEngine\Modules\ProductQA\ProductQA;

defined( 'ABSPATH' ) || exit;

/**
 * Ask-a-question endpoint.
 */
final class QuestionRoute {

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
			'/questions',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true', // Public form, guarded below.
				'args'                => array(
					'product_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'name'       => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'email'      => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_email',
					),
					'question'   => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'website'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Store a question.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( \WP_REST_Request $request ) {
		if ( ! $this->limiter->allow() ) {
			return new \WP_Error( 'wub_engine_rate_limited', __( 'Too many requests. Try again shortly.', 'wub-commerce-engine' ), array( 'status' => 429 ) );
		}

		$ok = new \WP_REST_Response( array( 'message' => __( 'Thanks. Your question will appear once a moderator has approved it.', 'wub-commerce-engine' ) ) );
		$ok->header( 'Cache-Control', 'private, no-store' );

		// The honeypot is hidden from people; a filled one is a bot. Pretend success.
		if ( '' !== (string) $request->get_param( 'website' ) ) {
			return $ok;
		}

		$name     = trim( (string) $request->get_param( 'name' ) );
		$email    = (string) $request->get_param( 'email' );
		$question = trim( (string) $request->get_param( 'question' ) );
		if ( '' === $name || ! is_email( $email ) || '' === $question ) {
			return new \WP_Error( 'wub_engine_bad_question', __( 'Enter your name, a valid email address and your question.', 'wub-commerce-engine' ), array( 'status' => 400 ) );
		}
		if ( mb_strlen( $name ) > 100 ) {
			return new \WP_Error( 'wub_engine_name_long', __( 'Please keep your name under 100 characters.', 'wub-commerce-engine' ), array( 'status' => 400 ) );
		}
		if ( mb_strlen( $question ) > 1000 ) {
			return new \WP_Error( 'wub_engine_question_long', __( 'Please keep your question under 1000 characters.', 'wub-commerce-engine' ), array( 'status' => 400 ) );
		}

		$product = wc_get_product( (int) $request->get_param( 'product_id' ) );
		if ( ! $product instanceof \WC_Product || 'publish' !== $product->get_status() || ! $product->is_visible() ) {
			return new \WP_Error( 'wub_engine_bad_product', __( 'This product cannot take questions.', 'wub-commerce-engine' ), array( 'status' => 400 ) );
		}

		$id = wp_insert_comment(
			array(
				'comment_post_ID'      => $product->get_id(),
				'comment_type'         => ProductQA::QUESTION,
				'comment_approved'     => 0,
				'comment_author'       => $name,
				'comment_author_email' => $email,
				'comment_content'      => $question,
				'user_id'              => get_current_user_id(),
			)
		);
		if ( ! $id ) {
			return new \WP_Error( 'wub_engine_store_failed', __( 'Could not save your question. Please try again.', 'wub-commerce-engine' ), array( 'status' => 500 ) );
		}

		/**
		 * Fires after a product question is stored, awaiting moderation.
		 *
		 * @param int $id Comment id.
		 */
		do_action( 'wub_engine_question_created', (int) $id );

		return $ok;
	}
}
