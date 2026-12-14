<?php
/**
 * Quick view, quick add, sticky add to cart and buy now.
 *
 * Quick view and quick add read genuine catalogue data and use WooCommerce's own add-to-cart
 * endpoint. Buy now is a second submit button on the normal product form that redirects to
 * checkout after WooCommerce has added the item.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\QuickBuy;

use WubEngine\API\QuickViewRoute;
use WubEngine\API\RateLimiter;
use WubEngine\API\SearchRoute;
use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Quick buy module.
 */
final class QuickBuy extends AbstractModule {

	private const HANDLE    = 'wub-engine-quick-buy';
	private const BUY_QUERY = 'wub-buy-now';

	/**
	 * Whether assets are already queued for this request.
	 *
	 * @var bool
	 */
	private bool $queued = false;

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'quick-buy';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Quick buy', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Quick view and quick add on product cards, a sticky add to cart bar and a buy now button on product pages.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when quick-buy.js changes.
	 */
	public function js_weight_kb(): float {
		return 3.9;
	}

	/**
	 * Whether the Optimised preset enables it.
	 */
	public function optimised_default(): bool {
		return false;
	}

	/**
	 * Product pages need the sticky bar and buy now. Card buttons queue the script themselves.
	 */
	public function should_load_assets(): bool {
		return function_exists( 'is_product' ) && is_product();
	}

	/**
	 * Hook the route, block, product page additions and assets.
	 */
	public function register(): void {
		( new QuickViewRoute( new RateLimiter( 'quick-view', 30, 10 ) ) )->register();
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'woocommerce_after_shop_loop_item', array( $this, 'echo_card_buttons' ), 15 );
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'echo_buy_now' ), 12 );
		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'redirect_buy_now' ) );
		add_action( 'wp_footer', array( $this, 'echo_sticky_bar' ) );
		$this->hook_assets();
	}

	/**
	 * Register the card button block.
	 */
	public function register_block(): void {
		register_block_type(
			WUB_ENGINE_DIR . 'blocks/quick-view-button',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);
	}

	/**
	 * Queue assets on product pages.
	 */
	protected function enqueue_assets(): void {
		$this->queue();
	}

	/**
	 * Card buttons for classic loops.
	 */
	public function echo_card_buttons(): void {
		global $product;
		if ( $product instanceof \WC_Product ) {
			echo $this->card_buttons( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in card_buttons().
		}
	}

	/**
	 * Card button block: uses the product from the surrounding template.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param string              $content    Inner content.
	 * @param \WP_Block           $block      Block instance.
	 */
	public function render_block( array $attributes, string $content, \WP_Block $block ): string {
		unset( $attributes, $content );
		$id      = (int) ( $block->context['postId'] ?? get_the_ID() );
		$product = $id > 0 ? wc_get_product( $id ) : false;
		return $product instanceof \WC_Product ? $this->card_buttons( $product ) : '';
	}

	/**
	 * Output Buy now beside Add to cart for simple and variable products.
	 *
	 * The class single_add_to_cart_button lets WooCommerce's variation script keep the
	 * button disabled until options are chosen.
	 */
	public function echo_buy_now(): void {
		global $product;
		if ( ! $product instanceof \WC_Product || ! $product->is_type( array( 'simple', 'variable' ) ) || ! $product->is_purchasable() ) {
			return;
		}

		printf(
			'<button type="submit" name="add-to-cart" value="%1$d" formaction="%2$s" class="single_add_to_cart_button button wub-buy-now">%3$s</button>',
			(int) $product->get_id(),
			esc_url( add_query_arg( self::BUY_QUERY, '1', $product->get_permalink() ) ),
			esc_html__( 'Buy now', 'wub-commerce-engine' )
		);
	}

	/**
	 * Send the shopper to checkout when Buy now added the item.
	 *
	 * @param string $url Default redirect.
	 */
	public function redirect_buy_now( string $url ): string {
		// Not a state change: WooCommerce already added the item. Only the destination differs.
		if ( isset( $_GET[ self::BUY_QUERY ] ) && '1' === $_GET[ self::BUY_QUERY ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return wc_get_checkout_url();
		}
		return $url;
	}

	/**
	 * Sticky bar shell. The script shows it once the real button scrolls out of view.
	 */
	public function echo_sticky_bar(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product instanceof \WC_Product || ! $product->is_purchasable() || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return;
		}
		$this->queue();

		printf(
			'<div class="wub-sticky" hidden><div class="wub-sticky__info"><span class="wub-sticky__title">%1$s</span><span class="wub-sticky__price">%2$s</span></div><button type="button" class="wub-sticky__btn button">%3$s</button></div>',
			esc_html( wp_strip_all_tags( $product->get_name() ) ),
			wp_kses_post( $product->get_price_html() ),
			esc_html( $product->is_type( 'variable' ) ? __( 'Choose options', 'wub-commerce-engine' ) : __( 'Add to cart', 'wub-commerce-engine' ) )
		);
	}

	/**
	 * Quick view and quick add buttons for one product.
	 *
	 * @param \WC_Product $product Product.
	 */
	private function card_buttons( \WC_Product $product ): string {
		$this->queue();

		if ( 'publish' !== $product->get_status() || ! $product->is_visible() || post_password_required( $product->get_id() ) ) {
			return '';
		}

		$preview            = QuickViewRoute::preview( $product );
		$preview['excerpt'] = wp_trim_words( $preview['excerpt'], 60 );
		$html               = sprintf(
			'<button type="button" class="wub-qv-btn" data-product-id="%1$d" data-preview="%4$s" aria-haspopup="dialog">%2$s<span class="screen-reader-text"> %3$s</span></button>',
			(int) $product->get_id(),
			esc_html__( 'Quick view', 'wub-commerce-engine' ),
			esc_html( $preview['title'] ),
			esc_attr( (string) wp_json_encode( $preview, JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) )
		);

		if ( $preview['can_quick_add'] ) {
			$html .= sprintf(
				'<button type="button" class="wub-qa-btn" data-product-id="%1$d">%2$s<span class="screen-reader-text"> %3$s</span></button>',
				(int) $product->get_id(),
				esc_html__( 'Quick add', 'wub-commerce-engine' ),
				esc_html( wp_strip_all_tags( $product->get_name() ) )
			);
		}

		return '<div class="wub-qb">' . $html . '</div>';
	}

	/**
	 * Queue assets once per request.
	 */
	private function queue(): void {
		if ( $this->queued ) {
			return;
		}
		$this->queued = true;

		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/quick-buy/quick-buy.css', array(), WUB_ENGINE_VERSION . '.3' );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/quick-buy/quick-buy.js',
			array(),
			WUB_ENGINE_VERSION . '.3',
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubQuickBuy = ' . wp_json_encode(
				array(
					'endpoint' => esc_url_raw( rest_url( SearchRoute::NAMESPACE_ . '/quick-view' ) ),
					'matchUrl' => esc_url_raw( \WC_AJAX::get_endpoint( 'get_variation' ) ),
					'addUrl'   => class_exists( '\WC_AJAX' ) ? esc_url_raw( \WC_AJAX::get_endpoint( 'add_to_cart' ) ) : '',
					'i18n'     => array(
						'sku'      => __( 'SKU', 'wub-commerce-engine' ),
						'quantity' => __( 'Quantity', 'wub-commerce-engine' ),
						'less'     => __( 'Decrease quantity', 'wub-commerce-engine' ),
						'more'     => __( 'Increase quantity', 'wub-commerce-engine' ),
						'close'    => __( 'Close', 'wub-commerce-engine' ),
						'add'      => __( 'Add to cart', 'wub-commerce-engine' ),
						'adding'   => __( 'AddingÃ¢â‚¬Â¦', 'wub-commerce-engine' ),
						'loading'  => __( 'LoadingÃ¢â‚¬Â¦', 'wub-commerce-engine' ),
						'added'    => __( 'Added to cart', 'wub-commerce-engine' ),
						'details'  => __( 'View full details', 'wub-commerce-engine' ),
						'choose'   => __( 'Choose an option', 'wub-commerce-engine' ),
						'noMatch'  => __( 'This combination is unavailable. Please choose another option.', 'wub-commerce-engine' ),
						'options'  => __( 'Choose options', 'wub-commerce-engine' ),
						'soldOut'  => __( 'Out of stock', 'wub-commerce-engine' ),
						'failed'   => __( 'Could not add this product. Open the product page to continue.', 'wub-commerce-engine' ),
						'loadFail' => __( 'Could not load this product.', 'wub-commerce-engine' ),
						/* translators: 1: average rating out of 5, 2: number of reviews. */
						'rating'   => __( '%1$s out of 5 (%2$s reviews)', 'wub-commerce-engine' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
