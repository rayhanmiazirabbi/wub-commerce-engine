<?php
/**
 * Wishlist: guests save in their browser, customers save to their account, and a guest list merges at login.
 *
 * Button and list state are filled in by JavaScript, so full-page caches never serve one
 * visitor's wishlist to another.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Wishlist;

use WubEngine\API\RateLimiter;
use WubEngine\API\SearchRoute;
use WubEngine\API\WishlistRoute;
use WubEngine\Account\AccountTab;
use WubEngine\Core\AbstractModule;
use WubEngine\Core\UtilityPage;

defined( 'ABSPATH' ) || exit;

/**
 * Wishlist module.
 */
final class Wishlist extends AbstractModule {

	private const HANDLE = 'wub-engine-wishlist';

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
		return 'wishlist';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Wishlist', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Save-for-later button and list. Guests save in their browser; saves move to the account at login.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when wishlist.js changes.
	 */
	public function js_weight_kb(): float {
		return 1.8;
	}

	/**
	 * Whether the Optimised preset enables it.
	 */
	public function optimised_default(): bool {
		return false;
	}

	/**
	 * Rebuild account endpoints.
	 */
	public function activate(): void {
		AccountTab::flag_flush();
	}

	/**
	 * Rebuild account endpoints.
	 */
	public function deactivate(): void {
		AccountTab::flag_flush();
	}

	/**
	 * Assets are queued by whatever renders a button or list, never globally.
	 */
	public function should_load_assets(): bool {
		return false;
	}

	/**
	 * Hook the routes, blocks and the classic single-product button.
	 */
	public function register(): void {
		( new WishlistRoute( new WishlistStore(), new RateLimiter( 'wishlist', 30, 10 ) ) )->register();
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'init', array( $this, 'ensure_page' ), 20 );
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'echo_button' ) );
		( new AccountTab(
			'wishlist',
			fn() => __( 'Wishlist', 'wub-commerce-engine' ),
			fn() => print wp_kses_post( $this->render_list_block( array() ) )
		) )->register();
	}

	/**
	 * Register the button and list blocks.
	 */
	public function register_blocks(): void {
		register_block_type(
			WUB_ENGINE_DIR . 'blocks/wishlist-button',
			array( 'render_callback' => array( $this, 'render_button_block' ) )
		);
		register_block_type(
			WUB_ENGINE_DIR . 'blocks/wishlist-link',
			array( 'render_callback' => array( $this, 'render_link_block' ) )
		);
		register_block_type(
			WUB_ENGINE_DIR . 'blocks/wishlist',
			array( 'render_callback' => array( $this, 'render_list_block' ) )
		);
	}

	/**
	 * Make sure a Wishlist page exists for the header link to point at.
	 */
	public function ensure_page(): void {
		if ( ! get_option( 'wub_engine_page_wishlist' ) ) {
			UtilityPage::ensure( 'wishlist', __( 'Wishlist', 'wub-commerce-engine' ), '<!-- wp:wub-engine/wishlist /-->' );
		}
	}

	/**
	 * Header icon with a live count of saved products.
	 */
	public function render_link_block(): string {
		$this->queue();
		$url = UtilityPage::url( 'wishlist' );
		if ( '' === $url ) {
			return '';
		}

		return sprintf(
			'<a %1$s href="%2$s" title="%3$s"><svg aria-hidden="true" focusable="false" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20.5s-7.5-4.6-9.2-9.4C1.7 7.8 3.600 4.500 7 4.500c2 0 3.500 1.100 5 3 1.500-1.900 3-3 5-3 3.400 0 5.300 3.300 4.200 6.600-1.700 4.800-9.200 9.400-9.200 9.400z"/></svg><span class="screen-reader-text">%3$s</span><span class="wub-hdr-count" data-wub-count="wishlist" hidden></span></a>',
			get_block_wrapper_attributes( array( 'class' => 'wub-hdr-link wub-hdr-link--wishlist' ) ),
			esc_url( $url ),
			esc_attr__( 'Wishlist', 'wub-commerce-engine' )
		);
	}

	/**
	 * Output the button inside the classic add-to-cart form.
	 */
	public function echo_button(): void {
		global $product;
		if ( $product instanceof \WC_Product ) {
			echo $this->button( $product->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in button().
		}
	}

	/**
	 * Button block: uses the product from the surrounding template.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param string              $content    Inner content.
	 * @param \WP_Block           $block      Block instance.
	 */
	public function render_button_block( array $attributes, string $content, \WP_Block $block ): string {
		unset( $attributes, $content );
		$id = (int) ( $block->context['postId'] ?? get_the_ID() );
		return $id > 0 && 'product' === get_post_type( $id ) ? $this->button( $id ) : '';
	}

	/**
	 * List block shell, filled by the script.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public function render_list_block( array $attributes ): string {
		unset( $attributes );
		$this->queue();

		return sprintf(
			'<div %1$s><div class="wub-wl__empty" hidden><h2 class="wub-wl__empty-title">%2$s</h2><p>%3$s</p>%4$s</div><ul class="wub-wl__list"></ul></div>',
			get_block_wrapper_attributes( array( 'class' => 'wub-wl' ) ),
			esc_html__( 'Your wishlist is empty', 'wub-commerce-engine' ),
			esc_html__( 'Save products with the heart button to find them here.', 'wub-commerce-engine' ),
			\WubEngine\Core\EmptyState::shop_link()
		);
	}

	/**
	 * Button markup.
	 *
	 * @param int $product_id Product id.
	 */
	private function button( int $product_id ): string {
		$this->queue();

		return sprintf(
			'<button type="button" class="wub-wl-btn" data-product-id="%1$d" data-label-add="%2$s" data-label-remove="%3$s" aria-pressed="false"><span class="wub-wl-btn__label">%2$s</span></button>',
			$product_id,
			esc_attr__( 'Add to wishlist', 'wub-commerce-engine' ),
			esc_attr__( 'Remove from wishlist', 'wub-commerce-engine' )
		);
	}

	/**
	 * Queue assets once per request.
	 */
	private function queue(): void {
		if ( $this->queued ) {
			return;
		}
		$this->queued = true;

		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/wishlist/wishlist.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/wishlist/wishlist.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubWishlist = ' . wp_json_encode(
				array(
					'endpoint' => esc_url_raw( rest_url( SearchRoute::NAMESPACE_ . '/wishlist' ) ),
					'loggedIn' => is_user_logged_in(),
					'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
					'i18n'     => array(
						'remove' => __( 'Remove', 'wub-commerce-engine' ),
						'error'  => __( 'Could not update your wishlist. Try again.', 'wub-commerce-engine' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
