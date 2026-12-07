<?php
/**
 * Cart extras: free shipping progress, cart recommendations and undo removal.
 *
 * The free shipping threshold is read from the shipping zone that matches the customer's cart,
 * so the bar only exists when a real minimum-spend free shipping method does. Recommendations
 * are the products the merchant set as cross-sells on items in the cart. Undo puts back an item
 * the shopper just removed from the Cart block or the mini-cart.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\CartExtras;

use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Cart extras module.
 */
final class CartExtras extends AbstractModule {

	private const HANDLE = 'wub-engine-cart-extras';

	/**
	 * Whether the assets are already queued for this request.
	 *
	 * @var bool
	 */
	private bool $queued = false;

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'cart-extras';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Cart extras', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Free shipping progress from real shipping rules, cross-sell recommendations and undo for removed cart items.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when cart-extras.js changes.
	 */
	public function js_weight_kb(): float {
		return 1.5;
	}

	/**
	 * Whether the Optimised preset enables it.
	 */
	public function optimised_default(): bool {
		return true;
	}

	/**
	 * Undo is useful on the cart page. Blocks and the mini-cart queue the script themselves elsewhere.
	 */
	public function should_load_assets(): bool {
		return function_exists( 'is_cart' ) && is_cart();
	}

	/**
	 * Hook blocks and assets.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_filter( 'render_block_woocommerce/mini-cart', array( $this, 'queue_for_mini_cart' ) );
		$this->hook_assets();
	}

	/**
	 * Register the blocks.
	 */
	public function register_blocks(): void {
		register_block_type( WUB_ENGINE_DIR . 'blocks/free-shipping-progress', array( 'render_callback' => array( $this, 'render_progress' ) ) );
		register_block_type( WUB_ENGINE_DIR . 'blocks/cart-recommendations', array( 'render_callback' => array( $this, 'render_recommendations' ) ) );
	}

	/**
	 * Enqueue on the cart page.
	 */
	protected function enqueue_assets(): void {
		$this->queue();
	}

	/**
	 * Queue the script when the mini-cart renders, so undo works from the drawer on any page.
	 *
	 * @param string $content Rendered mini-cart block.
	 */
	public function queue_for_mini_cart( string $content ): string {
		$this->queue();
		return $content;
	}

	/**
	 * Free shipping progress. Renders nothing unless a minimum-spend free shipping method applies.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public function render_progress( array $attributes ): string {
		unset( $attributes );
		$rule = $this->free_shipping_rule();
		if ( null === $rule ) {
			return '';
		}

		$this->queue();

		$decimals  = wc_get_price_decimals();
		$remaining = max( 0.0, $rule['threshold'] - $this->qualifying_total( $rule ) );

		return sprintf(
			'<div %1$s data-threshold="%2$s" data-ignore-discounts="%3$s"><p class="wub-fs__text" aria-live="polite">%4$s</p><progress class="wub-fs__bar" max="%2$s" value="%5$s" aria-label="%6$s"></progress></div>',
			get_block_wrapper_attributes( array( 'class' => 'wub-fs' ) ),
			esc_attr( (string) $rule['threshold'] ),
			$rule['ignore_discounts'] ? '1' : '0',
			wp_kses_post( $this->message( $remaining ) ),
			esc_attr( (string) round( min( $rule['threshold'], $rule['threshold'] - $remaining ), $decimals ) ),
			esc_attr__( 'Progress towards free shipping', 'wub-commerce-engine' )
		);
	}

	/**
	 * Cross-sell recommendations for the current cart. Renders nothing when there are none.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public function render_recommendations( array $attributes ): string {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return '';
		}

		$limit = isset( $attributes['limit'] ) ? max( 1, min( 8, (int) $attributes['limit'] ) ) : 4;
		$title = isset( $attributes['title'] ) && '' !== $attributes['title'] ? (string) $attributes['title'] : __( 'You may also like', 'wub-commerce-engine' );

		$items = '';
		foreach ( array_slice( WC()->cart->get_cross_sells(), 0, $limit ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product || ! $product->is_visible() ) {
				continue;
			}
			$items .= sprintf(
				'<li class="wub-recs__item"><a class="wub-recs__link" href="%1$s">%2$s<span class="wub-recs__name">%3$s</span></a><span class="wub-recs__price">%4$s</span></li>',
				esc_url( $product->get_permalink() ),
				wp_kses_post( $product->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy' ) ) ),
				esc_html( $product->get_name() ),
				wp_kses_post( $product->get_price_html() )
			);
		}
		if ( '' === $items ) {
			return '';
		}

		$this->queue();

		return sprintf(
			'<section %1$s><h2 class="wub-recs__title">%2$s</h2><ul class="wub-recs__list">%3$s</ul></section>',
			get_block_wrapper_attributes( array( 'class' => 'wub-recs' ) ),
			esc_html( $title ),
			$items
		);
	}

	/**
	 * The lowest minimum-spend free shipping rule for the cart's shipping zone.
	 *
	 * @return array{threshold:float,ignore_discounts:bool}|null Null when free shipping needs no spend or does not apply.
	 */
	private function free_shipping_rule(): ?array {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! class_exists( '\WC_Shipping_Zones' ) ) {
			return null;
		}
		$packages = WC()->cart->get_shipping_packages();
		$package  = reset( $packages );
		if ( ! $package ) {
			return null;
		}

		$best = null;
		foreach ( \WC_Shipping_Zones::get_zone_matching_package( $package )->get_shipping_methods( true ) as $method ) {
			if ( 'free_shipping' !== $method->id ) {
				continue;
			}
			// Free with no spend needed: there is nothing to progress towards.
			if ( ! in_array( $method->requires, array( 'min_amount', 'either', 'both' ), true ) ) {
				return null;
			}
			$min = (float) $method->min_amount;
			if ( $min > 0 && ( null === $best || $min < $best['threshold'] ) ) {
				$best = array(
					'threshold'        => $min,
					'ignore_discounts' => 'yes' === $method->ignore_discounts,
				);
			}
		}
		return $best;
	}

	/**
	 * Cart amount counted towards the threshold, computed as WooCommerce's free shipping method does.
	 *
	 * @param array{threshold:float,ignore_discounts:bool} $rule Free shipping rule.
	 */
	private function qualifying_total( array $rule ): float {
		$cart  = WC()->cart;
		$total = (float) $cart->get_displayed_subtotal();
		if ( ! $rule['ignore_discounts'] ) {
			$total -= (float) $cart->get_discount_total();
			if ( $cart->display_prices_including_tax() ) {
				$total -= (float) $cart->get_discount_tax();
			}
		}
		return round( $total, wc_get_price_decimals() );
	}

	/**
	 * Progress message for a remaining amount.
	 *
	 * @param float $remaining Amount still to spend.
	 */
	private function message( float $remaining ): string {
		if ( $remaining <= 0 ) {
			return esc_html__( 'You have free shipping.', 'wub-commerce-engine' );
		}
		/* translators: %s: formatted amount */
		return sprintf( esc_html__( 'Add %s more to get free shipping.', 'wub-commerce-engine' ), wc_price( $remaining ) );
	}

	/**
	 * Queue the script and stylesheet once per request.
	 */
	private function queue(): void {
		if ( $this->queued ) {
			return;
		}
		$this->queued = true;

		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/cart-extras/cart-extras.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/cart-extras/cart-extras.js',
			array( 'wp-data' ),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubCartExtras = ' . wp_json_encode(
				array(
					'inclTax' => function_exists( 'WC' ) && WC()->cart ? WC()->cart->display_prices_including_tax() : false,
					'i18n'    => array(
						'removed'  => __( 'Removed from cart:', 'wub-commerce-engine' ),
						'undo'     => __( 'Undo', 'wub-commerce-engine' ),
						'restored' => __( 'Item restored.', 'wub-commerce-engine' ),
						'free'     => __( 'You have free shipping.', 'wub-commerce-engine' ),
						/* translators: %s: formatted amount */
						'more'     => __( 'Add %s more to get free shipping.', 'wub-commerce-engine' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
