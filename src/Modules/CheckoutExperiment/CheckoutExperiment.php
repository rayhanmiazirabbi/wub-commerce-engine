<?php
/**
 * Checkout layout experiment.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\CheckoutExperiment;

use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/** Compare one and two columns per shopping session. Record the layout on orders and emit WooCommerce webhook actions. */
final class CheckoutExperiment extends AbstractModule {

	/** Module ID. */
	public function id(): string {
		return 'checkout-experiment';
	}

	/** Module label. */
	public function label(): string {
		return __( 'Checkout layout experiment', 'wub-commerce-engine' );
	}

	/** Module description. */
	public function description(): string {
		return __( 'Compare one and two columns per shopping session. Record the layout on orders and emit WooCommerce webhook actions.', 'wub-commerce-engine' );
	}

	private const KEY = 'wub_checkout_layout_v1';

	/** Limit assignment to shoppers who actually reach checkout. */
	public function register(): void {
		add_filter( 'wub_shop_checkout_layout', array( $this, 'assign' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $this, 'record' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'record' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'converted' ), 10, 4 );
	}

	/**
	 * Assign once per WooCommerce session. No extra visitor cookie.
	 *
	 * @param string $layout Merchant default.
	 */
	public function assign( string $layout ): string {
		$session = WC()->session;
		if ( WC()->cart->is_empty() || is_checkout_pay_page() || ! apply_filters( 'wub_engine_experiment_eligible', true ) ) {
			return $layout;
		}
		$variant = $session->get( self::KEY );
		if ( ! in_array( $variant, array( 'one-column', 'two-column' ), true ) ) {
			$variant = wp_rand( 0, 1 ) ? 'one-column' : 'two-column';
			$session->set( self::KEY, $variant );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce action webhooks require the woocommerce_ prefix.
			do_action( 'woocommerce_wub_layout_exposure', $variant );
		}
		return $variant;
	}

	/**
	 * Persist only the assigned variant via CRUD.
	 *
	 * @param \WC_Order $order Checkout order.
	 */
	public function record( \WC_Order $order ): void {
		$layout = WC()->session->get( self::KEY );
		if ( in_array( $layout, array( 'one-column', 'two-column' ), true ) && apply_filters( 'wub_engine_experiment_eligible', true ) ) {
			$order->update_meta_data( '_' . self::KEY, $layout );
		}
	}

	/**
	 * Emit one conversion per order when it reaches a paid status.
	 *
	 * @param int       $id    Order ID.
	 * @param string    $from  Old status.
	 * @param string    $to    New status.
	 * @param \WC_Order $order Saved order.
	 */
	public function converted( int $id, string $from, string $to, \WC_Order $order ): void {
		$layout = $order->get_meta( '_' . self::KEY );
		if ( ! $layout || ! $order->is_paid() || $order->get_meta( '_wub_layout_converted' ) ) {
			return;
		}
		$order->update_meta_data( '_wub_layout_converted', 'yes' );
		$order->save_meta_data();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce action webhooks require the woocommerce_ prefix.
		do_action( 'woocommerce_wub_layout_conversion', $layout, $id );
	}
}
