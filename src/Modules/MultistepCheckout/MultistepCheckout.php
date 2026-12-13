<?php
/**
 * Multistep checkout: Contact → Delivery → Payment over the WooCommerce Checkout block.
 *
 * Progressive enhancement only. The Checkout block, its validation, payment methods and
 * order creation are untouched; a small script shows one group of the existing form at a time.
 * Without JavaScript, or with the module off, the stock single-page checkout is shown.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\MultistepCheckout;

use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Multistep checkout module.
 */
final class MultistepCheckout extends AbstractModule {

	private const HANDLE = 'wub-engine-multistep-checkout';

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'multistep-checkout';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Multistep checkout', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Splits the Checkout block into Contact, Delivery and Payment steps with a progress bar. Falls back to the normal single-page checkout without JavaScript.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when multistep.js changes.
	 */
	public function js_weight_kb(): float {
		return 2.0;
	}

	/**
	 * Hook asset loading.
	 */
	public function register(): void {
		$this->hook_assets();
		( new CheckoutTweaks() )->register();
	}

	/**
	 * Only on the checkout page that uses the Checkout block, not the order-received screen.
	 */
	public function should_load_assets(): bool {
		return function_exists( 'is_checkout' )
			&& is_checkout()
			&& ! is_wc_endpoint_url( 'order-received' )
			&& has_block( 'woocommerce/checkout' );
	}

	/**
	 * Enqueue the script and stylesheet.
	 */
	protected function enqueue_assets(): void {
		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/multistep-checkout/multistep.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/multistep-checkout/multistep.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubMultistep = ' . wp_json_encode(
				array(
					'eta'   => (string) apply_filters( 'wub_engine_checkout_shipping_eta', '' ),
					'steps' => array(
						__( 'Contact', 'wub-commerce-engine' ),
						__( 'Delivery', 'wub-commerce-engine' ),
						__( 'Payment', 'wub-commerce-engine' ),
					),
					'i18n'  => array(
						'next'     => __( 'Continue', 'wub-commerce-engine' ),
						'back'     => __( 'Back', 'wub-commerce-engine' ),
						'progress' => __( 'Checkout progress', 'wub-commerce-engine' ),
						'required' => __( 'This field is required.', 'wub-commerce-engine' ),
						'edit'     => __( 'Edit', 'wub-commerce-engine' ),
						'review'   => __( 'Review your order details', 'wub-commerce-engine' ),
						'contact'  => __( 'Contact', 'wub-commerce-engine' ),
						'ship_to'  => __( 'Deliver to', 'wub-commerce-engine' ),
						'method'   => __( 'Shipping method', 'wub-commerce-engine' ),
						/* translators: 1: current step number, 2: step count, 3: step name. */
						'status'   => __( 'Step %1$s of %2$s: %3$s', 'wub-commerce-engine' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
