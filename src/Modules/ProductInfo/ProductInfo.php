<?php
/**
 * Product information blocks: size guide and specifications.
 *
 * Specifications come from the product's own attributes, weight and dimensions. The size guide is
 * merchant-written content (any blocks, such as a table) shown in a native dialog, and can be
 * limited to products in chosen categories. Both render nothing when there is nothing to show.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\ProductInfo;

use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Product info module.
 */
final class ProductInfo extends AbstractModule {

	private const HANDLE = 'wub-engine-product-info';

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
		return 'product-info';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Product information', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Size guide dialog and a specifications table built from product attributes, as blocks.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when product-info.js changes.
	 */
	public function js_weight_kb(): float {
		return 0.5;
	}

	/**
	 * Whether the Optimised preset enables it.
	 */
	public function optimised_default(): bool {
		return true;
	}

	/**
	 * Hook the blocks. The size guide queues its assets only when it renders.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Register the blocks.
	 */
	public function register_blocks(): void {
		register_block_type( WUB_ENGINE_DIR . 'blocks/size-guide', array( 'render_callback' => array( $this, 'render_size_guide' ) ) );
		register_block_type( WUB_ENGINE_DIR . 'blocks/specifications', array( 'render_callback' => array( $this, 'render_specifications' ) ) );
	}

	/**
	 * Size guide button and dialog. The inner blocks are the guide itself.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param string              $content    Rendered inner blocks.
	 * @param \WP_Block           $block      Block instance, for the post context.
	 */
	public function render_size_guide( array $attributes, string $content, \WP_Block $block ): string {
		if ( '' === trim( $content ) ) {
			return '';
		}

		$product_id = (int) ( $block->context['postId'] ?? 0 );
		$slugs      = isset( $attributes['categories'] ) && is_array( $attributes['categories'] ) ? array_filter( array_map( 'sanitize_title', $attributes['categories'] ) ) : array();
		if ( $slugs && ( ! $product_id || ! has_term( $slugs, 'product_cat', $product_id ) ) ) {
			return '';
		}

		$this->queue();

		$label = isset( $attributes['label'] ) && '' !== $attributes['label'] ? (string) $attributes['label'] : __( 'Size guide', 'wub-commerce-engine' );
		$id    = wp_unique_id( 'wub-sg-title-' );

		return sprintf(
			'<div %1$s><button type="button" class="wub-sg__open">%2$s</button><dialog class="wub-sg__dialog" aria-labelledby="%3$s"><h2 id="%3$s" class="wub-sg__title">%2$s</h2><div class="wub-sg__body">%4$s</div><button type="button" class="wub-sg__close">%5$s</button></dialog></div>',
			get_block_wrapper_attributes( array( 'class' => 'wub-sg' ) ),
			esc_html( $label ),
			esc_attr( $id ),
			$content, // Inner blocks, already escaped by their own renderers.
			esc_html__( 'Close', 'wub-commerce-engine' )
		);
	}

	/**
	 * Specifications table from the product's attributes, weight and dimensions.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param string              $content    Unused.
	 * @param \WP_Block           $block      Block instance, for the post context.
	 */
	public function render_specifications( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content );
		if ( ! function_exists( 'wc_get_product' ) || ! function_exists( 'wc_display_product_attributes' ) ) {
			return '';
		}

		$product_id = ! empty( $attributes['productId'] ) ? (int) $attributes['productId'] : (int) ( $block->context['postId'] ?? 0 );
		$product    = $product_id ? wc_get_product( $product_id ) : false;
		if ( ! $product instanceof \WC_Product ) {
			return '';
		}

		ob_start();
		wc_display_product_attributes( $product );
		$table = trim( (string) ob_get_clean() );
		if ( '' === $table ) {
			return '';
		}

		$title = isset( $attributes['title'] ) && '' !== $attributes['title'] ? (string) $attributes['title'] : __( 'Specifications', 'wub-commerce-engine' );

		return sprintf(
			'<section %1$s><h2 class="wub-spec__title">%2$s</h2>%3$s</section>',
			get_block_wrapper_attributes( array( 'class' => 'wub-spec' ) ),
			esc_html( $title ),
			$table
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

		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/product-info/product-info.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/product-info/product-info.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}
}
