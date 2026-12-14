<?php
/**
 * REST endpoints for the checkout editor admin screen.
 *
 * GET  wub-engine/v1/checkout-editor         Saved configuration.
 * POST wub-engine/v1/checkout-editor         Save (body: { config }). Returns what was stored.
 * POST wub-engine/v1/checkout-editor/preset  Apply a preset to a draft (body: { preset, config }). Not saved.
 *                                            Preset "none" returns the sanitised draft.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\CheckoutEditor;

use WubEngine\API\SearchRoute;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout editor REST routes.
 */
final class CheckoutEditorRest {

	/**
	 * Constructor.
	 *
	 * @param CheckoutConfig $config Settings.
	 */
	public function __construct( private CheckoutConfig $config ) {}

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
		$permission = static fn(): bool => current_user_can( 'manage_woocommerce' );

		register_rest_route(
			SearchRoute::NAMESPACE_,
			'/checkout-editor',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn() => rest_ensure_response( $this->config->get() ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => $permission,
					'args'                => array(
						'config' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			SearchRoute::NAMESPACE_,
			'/checkout-editor/preset',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preset' ),
				'permission_callback' => $permission,
				'args'                => array(
					'preset' => array(
						'type'     => 'string',
						'required' => true,
						// "none" only sanitises the draft (used by JSON import).
						'enum'     => array_merge( CheckoutConfig::PRESETS, array( 'none' ) ),
					),
					'config' => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
	}

	/**
	 * Save a configuration. Everything passes through CheckoutConfig::sanitize().
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save( \WP_REST_Request $request ): \WP_REST_Response {
		$config = $request->get_param( 'config' );
		$saved  = $this->config->save( is_array( $config ) ? $config : array() );
		do_action( 'wub_engine_checkout_editor_saved', $saved );
		return rest_ensure_response( $saved );
	}

	/**
	 * Return a draft with a preset applied.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function preset( \WP_REST_Request $request ): \WP_REST_Response {
		$config = $request->get_param( 'config' );
		return rest_ensure_response( $this->config->preset( (string) $request->get_param( 'preset' ), is_array( $config ) ? $config : array() ) );
	}
}
