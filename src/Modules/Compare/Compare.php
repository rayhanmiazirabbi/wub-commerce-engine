<?php
/**
 * Product comparison: pick up to four products, compare them side by side.
 *
 * The selection is kept in the visitor's browser; the server only supplies product data.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Compare;

use WubEngine\API\CompareRoute;
use WubEngine\API\RateLimiter;
use WubEngine\API\SearchRoute;
use WubEngine\Core\AbstractModule;
use WubEngine\Core\UtilityPage;

defined( 'ABSPATH' ) || exit;

/**
 * Compare module.
 */
final class Compare extends AbstractModule {

	private const HANDLE = 'wub-engine-compare';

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
		return 'compare';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Product comparison', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Compare up to four products side by side by price, rating, stock and specifications.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when compare.js changes.
	 */
	public function js_weight_kb(): float {
		return 2.0;
	}

	/**
	 * Whether the Optimised preset enables it.
	 */
	public function optimised_default(): bool {
		return false;
	}

	/**
	 * Assets are queued by whatever renders a button or table, never globally.
	 */
	public function should_load_assets(): bool {
		return false;
	}

	/**
	 * Hook the route, blocks and the classic single-product button.
	 */
	public function register(): void {
		( new CompareRoute( new CompareData(), new RateLimiter( 'compare', 20, 10 ) ) )->register();
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'init', array( $this, 'ensure_page' ), 20 );
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'echo_button' ), 11 );
	}

	/**
	 * Register the button and table blocks.
	 */
	public function register_blocks(): void {
		register_block_type(
			WUB_ENGINE_DIR . 'blocks/compare-button',
			array( 'render_callback' => array( $this, 'render_button_block' ) )
		);
		register_block_type(
			WUB_ENGINE_DIR . 'blocks/compare-link',
			array( 'render_callback' => array( $this, 'render_link_block' ) )
		);
		register_block_type(
			WUB_ENGINE_DIR . 'blocks/compare',
			array( 'render_callback' => array( $this, 'render_table_block' ) )
		);
	}

	/**
	 * Output the button inside the classic add-to-cart form.
	 */
	/**
	 * Make sure a Compare page exists for the header link to point at.
	 */
	public function ensure_page(): void {
		if ( ! get_option( 'wub_engine_page_compare' ) ) {
			UtilityPage::ensure( 'compare', __( 'Compare', 'wub-commerce-engine' ), '<!-- wp:wub-engine/compare /-->' );
		}
	}

	/**
	 * Header icon with a live count of products being compared.
	 */
	public function render_link_block(): string {
		$this->queue();
		$url = UtilityPage::url( 'compare' );
		if ( '' === $url ) {
			return '';
		}

		return sprintf(
			'<a %1$s href="%2$s" title="%3$s"><svg aria-hidden="true" focusable="false" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 4 3 8l4 4M3 8h14M17 20l4-4-4-4M21 16H7"/></svg><span class="screen-reader-text">%3$s</span><span class="wub-hdr-count" data-wub-count="compare" hidden></span></a>',
			get_block_wrapper_attributes( array( 'class' => 'wub-hdr-link wub-hdr-link--compare' ) ),
			esc_url( $url ),
			esc_attr__( 'Compare products', 'wub-commerce-engine' )
		);
	}

	/**
	 * Print the compare button for the current loop product.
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
	 * Table block shell, filled by the script.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public function render_table_block( array $attributes ): string {
		unset( $attributes );
		$this->queue();

		return sprintf(
			'<div %1$s><div class="wub-cmp__empty" hidden><h2 class="wub-cmp__empty-title">%2$s</h2><p>%3$s</p>%4$s</div><div class="wub-cmp__scroll" role="region" tabindex="0" aria-label="%5$s" hidden></div></div>',
			get_block_wrapper_attributes( array( 'class' => 'wub-cmp' ) ),
			esc_html__( 'Nothing to compare yet', 'wub-commerce-engine' ),
			esc_html__( 'Use the compare button on products to add up to four.', 'wub-commerce-engine' ),
			\WubEngine\Core\EmptyState::shop_link(),
			esc_attr__( 'Product comparison', 'wub-commerce-engine' )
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
			'<button type="button" class="wub-cmp-btn" data-product-id="%1$d" data-label-add="%2$s" data-label-remove="%3$s" aria-pressed="false"><span class="wub-cmp-btn__label">%2$s</span></button>',
			$product_id,
			esc_attr__( 'Compare', 'wub-commerce-engine' ),
			esc_attr__( 'Remove from comparison', 'wub-commerce-engine' )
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

		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/compare/compare.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/compare/compare.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubCompare = ' . wp_json_encode(
				array(
					'endpoint' => esc_url_raw( rest_url( SearchRoute::NAMESPACE_ . '/compare' ) ),
					'max'      => CompareRoute::MAX_IDS,
					'i18n'     => array(
						'full'         => __( 'You can compare up to 4 products. Remove one to add another.', 'wub-commerce-engine' ),
						'remove'       => __( 'Remove', 'wub-commerce-engine' ),
						'price'        => __( 'Price', 'wub-commerce-engine' ),
						'rating'       => __( 'Rating', 'wub-commerce-engine' ),
						'availability' => __( 'Availability', 'wub-commerce-engine' ),
						'sku'          => __( 'SKU', 'wub-commerce-engine' ),
						'inStock'      => __( 'In stock', 'wub-commerce-engine' ),
						'outOfStock'   => __( 'Out of stock', 'wub-commerce-engine' ),
						/* translators: 1: average rating out of 5, 2: number of reviews. */
						'ratingValue'  => __( '%1$s out of 5 (%2$s reviews)', 'wub-commerce-engine' ),
						'noRating'     => __( 'No reviews yet', 'wub-commerce-engine' ),
						'added'        => __( 'Added to comparison', 'wub-commerce-engine' ),
						'removed'      => __( 'Removed from comparison', 'wub-commerce-engine' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
