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
use WubEngine\Search\Adapters\Meilisearch;
use WubEngine\Search\ExternalSearch;

defined( 'ABSPATH' ) || exit;

/**
 * Cart extras module.
 */
final class CartExtras extends AbstractModule {

	private const HANDLE = 'wub-engine-cart-extras';

	private const SUMMARY_HANDLE = 'wub-engine-cart-summary';

	private const DRAWER_MODULE = 'wub-engine/cart-drawer';

	/**
	 * Coupon code exactly as the shopper typed it, for the current Store API request.
	 *
	 * @var string
	 */
	private string $typed_coupon = '';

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
		add_filter( 'render_block_woocommerce/filled-mini-cart-contents-block', array( $this, 'drawer_progress' ) );
		add_filter( 'render_block_woocommerce/mini-cart-footer-block', array( $this, 'drawer_continue_link' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'remember_coupon_code' ), 10, 3 );
		add_filter( 'woocommerce_coupon_error', array( $this, 'keep_coupon_case' ), 10, 3 );
		add_filter( 'script_module_data_' . self::DRAWER_MODULE, array( $this, 'drawer_data' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_drawer_module' ) );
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
		$this->queue_summary();
	}

	/**
	 * Queue the script when the mini-cart renders, so undo works from the drawer on any page.
	 *
	 * @param string $content Rendered mini-cart block.
	 */
	public function queue_for_mini_cart( string $content ): string {
		$this->queue();
		// The cart and checkout pages swap the drawer for a placeholder, so they have nothing for the module to do.
		if ( ! ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) ) {
			wp_enqueue_script_module( self::DRAWER_MODULE );
		}
		return $content;
	}

	/**
	 * Register the drawer script module (enqueued when the mini-cart renders).
	 */
	public function register_drawer_module(): void {
		wp_register_script_module(
			self::DRAWER_MODULE,
			WUB_ENGINE_URL . 'assets/cart-extras/drawer.js',
			array( '@wordpress/interactivity' ),
			self::asset_version( 'drawer.js' )
		);
	}

	/**
	 * Settings for the drawer module.
	 *
	 * @return array<string,mixed>
	 */
	public function drawer_data(): array {
		return array(
			'inclTax' => function_exists( 'WC' ) && did_action( 'woocommerce_cart_loaded_from_session' ) ? WC()->cart->display_prices_including_tax() : false,
			'i18n'    => array(
				'free' => __( 'You have free shipping.', 'wub-commerce-engine' ),
				/* translators: %s: formatted amount */
				'more' => __( 'Add %s more to get free shipping.', 'wub-commerce-engine' ),
			),
		);
	}

	/**
	 * Put the free shipping progress bar at the top of the drawer, above the items.
	 * Nothing is added unless a real minimum-spend free shipping rule applies.
	 *
	 * @param string $content Filled mini-cart contents block.
	 */
	public function drawer_progress( string $content ): string {
		$bar = $this->progress_html( 'class="wub-fs wub-fs--drawer"' );
		if ( '' === $bar ) {
			return $content;
		}
		$marker = '<div data-block-name="woocommerce/mini-cart-items-block"';
		$at     = strpos( $content, $marker );
		return false === $at ? $content : substr_replace( $content, $bar, $at, 0 );
	}

	/**
	 * "Continue shopping" under the drawer buttons. It closes the drawer, then follows the link.
	 *
	 * @param string $content Mini-cart footer block.
	 */
	public function drawer_continue_link( string $content ): string {
		$end = strrpos( $content, '</div>' );
		if ( false === $end || ! function_exists( 'wc_get_page_permalink' ) ) {
			return $content;
		}
		$link = sprintf(
			'<a class="wub-continue" href="%1$s" data-wp-on--click="woocommerce/mini-cart::actions.closeDrawer">%2$s</a>',
			esc_url( wc_get_page_permalink( 'shop' ) ),
			esc_html__( 'Continue shopping', 'wub-commerce-engine' )
		);
		return substr_replace( $content, $link, $end, 0 );
	}

	/**
	 * Remember the coupon code as typed. WooCommerce lowercases codes before it reports errors.
	 *
	 * @param mixed        $response Response so far.
	 * @param array<mixed> $handler  Route handler.
	 * @param mixed        $request  Request (a WP_REST_Request from the REST dispatcher).
	 * @return mixed
	 */
	public function remember_coupon_code( $response, $handler, $request ) {
		unset( $handler );
		if ( $request instanceof \WP_REST_Request && str_ends_with( $request->get_route(), '/cart/apply-coupon' ) ) {
			$this->typed_coupon = trim( wp_strip_all_tags( (string) $request->get_param( 'code' ) ) );
		}
		return $response;
	}

	/**
	 * Show the coupon code with the shopper's own capitalisation in error messages.
	 *
	 * @param mixed $error      Error message.
	 * @param mixed $error_code Error code.
	 * @param mixed $coupon     Coupon object.
	 * @return mixed
	 */
	public function keep_coupon_case( $error, $error_code, $coupon ) {
		unset( $error_code );
		if ( '' === $this->typed_coupon || ! is_string( $error ) || ! $coupon instanceof \WC_Coupon ) {
			return $error;
		}
		$code = $coupon->get_code();
		// Only restore the case when it is the same code the shopper typed, just capitalised differently.
		if ( '' === $code || 0 !== strcasecmp( $code, $this->typed_coupon ) ) {
			return $error;
		}
		return str_replace( $code, $this->typed_coupon, $error );
	}

	/**
	 * Free shipping progress. Renders nothing unless a minimum-spend free shipping method applies.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public function render_progress( array $attributes ): string {
		unset( $attributes );
		return $this->progress_html( get_block_wrapper_attributes( array( 'class' => 'wub-fs' ) ) );
	}

	/**
	 * Progress markup for a wrapper's attributes. Empty unless a minimum-spend free shipping rule applies.
	 *
	 * @param string $wrapper_attributes Attribute string for the wrapper element.
	 */
	private function progress_html( string $wrapper_attributes ): string {
		$rule = $this->free_shipping_rule();
		if ( null === $rule ) {
			return '';
		}

		$this->queue();

		$decimals  = wc_get_price_decimals();
		$remaining = max( 0.0, $rule['threshold'] - $this->qualifying_total( $rule ) );

		return sprintf(
			'<div %1$s data-threshold="%2$s" data-ignore-discounts="%3$s"><p class="wub-fs__text" aria-live="polite">%4$s</p><progress class="wub-fs__bar" max="%2$s" value="%5$s" aria-label="%6$s"></progress></div>',
			$wrapper_attributes,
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
		if ( ! function_exists( 'WC' ) || ! did_action( 'woocommerce_cart_loaded_from_session' ) ) {
			return '';
		}

		$limit = isset( $attributes['limit'] ) ? max( 1, min( 8, (int) $attributes['limit'] ) ) : 4;
		$title = isset( $attributes['title'] ) && '' !== $attributes['title'] ? (string) $attributes['title'] : __( 'You may also like', 'wub-commerce-engine' );

		$items = '';
		$ids   = WC()->cart->get_cross_sells();
		if ( count( $ids ) < $limit && $this->settings->is_enabled( 'instant-search' ) ) {
			$adapter = ExternalSearch::adapter();
			$in_cart = array_column( WC()->cart->get_cart(), 'product_id' );
			if ( $adapter instanceof Meilisearch && $in_cart ) {
				$matches = $adapter->similar( (int) end( $in_cart ), $limit + 4 ) ?? array();
				$ids     = array_unique( array_merge( $ids, array_diff( $matches, $in_cart ) ) );
			}
		}
		foreach ( array_slice( $ids, 0, $limit ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product || 'publish' !== $product->get_status() || ! $product->is_visible() || ! $product->is_in_stock() ) {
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
		if ( ! function_exists( 'WC' ) || ! did_action( 'woocommerce_cart_loaded_from_session' ) || ! class_exists( '\WC_Shipping_Zones' ) ) {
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
	 * Cache-busting version for a cart extras asset: the file's modification time.
	 *
	 * @param string $file File name inside assets/cart-extras.
	 */
	private static function asset_version( string $file ): string {
		$time = @filemtime( WUB_ENGINE_DIR . 'assets/cart-extras/' . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing file falls back to the plugin version.
		return false === $time ? WUB_ENGINE_VERSION : WUB_ENGINE_VERSION . '.' . $time;
	}

	/**
	 * Cart page only: subtotal and savings rows, label tweaks and header count. Needs the cart blocks' scripts.
	 */
	private function queue_summary(): void {
		if ( ! wp_script_is( self::SUMMARY_HANDLE, 'registered' ) ) {
			wp_register_script(
				self::SUMMARY_HANDLE,
				WUB_ENGINE_URL . 'assets/cart-extras/cart-summary.js',
				array( 'wp-plugins', 'wp-element', 'wp-data', 'wp-hooks', 'wp-i18n', 'wc-blocks-checkout', 'wc-blocks-data-store' ),
				self::asset_version( 'cart-summary.js' ),
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);
		}
		// The coupon label filter must exist before the Cart block renders.
		$frontend = wp_scripts()->query( 'wc-cart-block-frontend', 'registered' );
		if ( $frontend && ! in_array( self::SUMMARY_HANDLE, $frontend->deps, true ) ) {
			$frontend->deps[] = self::SUMMARY_HANDLE;
		}

		wp_enqueue_script( self::SUMMARY_HANDLE );

		// The Cart block shows two placeholder rows while it loads. A one-line cart would collapse to one row, so show one.
		if ( function_exists( 'WC' ) && did_action( 'woocommerce_cart_loaded_from_session' ) && 1 === count( WC()->cart->get_cart() ) ) {
			wp_add_inline_style( self::HANDLE, '.wc-block-cart-items__row:not([data-cart-item-key]) ~ .wc-block-cart-items__row:not([data-cart-item-key]){display:none}' );
		}
		wp_add_inline_script(
			self::SUMMARY_HANDLE,
			'window.wubCartSummary = ' . wp_json_encode(
				array(
					'inclTax' => function_exists( 'WC' ) && did_action( 'woocommerce_cart_loaded_from_session' ) ? WC()->cart->display_prices_including_tax() : false,
					'i18n'    => array(
						'couponLabel' => __( 'Have a coupon?', 'wub-commerce-engine' ),
						'subtotal'    => __( 'Subtotal', 'wub-commerce-engine' ),
						'saved'       => __( 'You save', 'wub-commerce-engine' ),
						'shipping'    => __( 'Shipping', 'wub-commerce-engine' ),
						'cart'        => __( 'Cart', 'wub-commerce-engine' ),
						/* translators: %d: number of items in the cart. */
						'cartCount'   => __( 'Cart, %d items', 'wub-commerce-engine' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Queue the script and stylesheet once per request.
	 */
	private function queue(): void {
		if ( $this->queued ) {
			return;
		}
		$this->queued = true;

		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/cart-extras/cart-extras.css', array(), self::asset_version( 'cart-extras.css' ) );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/cart-extras/cart-extras.js',
			array( 'wp-data' ),
			self::asset_version( 'cart-extras.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubCartExtras = ' . wp_json_encode(
				array(
					'inclTax' => function_exists( 'WC' ) && did_action( 'woocommerce_cart_loaded_from_session' ) ? WC()->cart->display_prices_including_tax() : false,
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
