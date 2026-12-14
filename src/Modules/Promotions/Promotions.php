<?php
/**
 * Promotions: sale countdown, announcement ticker and coupon popup.
 *
 * Everything shown comes from real data. The countdown reads the product's scheduled sale end
 * date, the ticker shows content the merchant wrote (optionally within a date window), and the
 * popup only offers a coupon that exists, has not expired and still has uses left. Nothing resets
 * or is invented: when the data says the promotion is over, the block renders nothing.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Promotions;

use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Promotions module.
 */
final class Promotions extends AbstractModule {

	private const HANDLE = 'wub-engine-promotions';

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
		return 'promotions';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Promotions', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Sale countdown from real sale dates, announcement ticker and a coupon popup, as blocks.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when promotions.js changes.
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
	 * Hook the blocks. Assets are queued by the blocks that render, so pages without them load nothing.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Register the three blocks.
	 */
	public function register_blocks(): void {
		register_block_type( WUB_ENGINE_DIR . 'blocks/countdown', array( 'render_callback' => array( $this, 'render_countdown' ) ) );
		register_block_type( WUB_ENGINE_DIR . 'blocks/announcement-ticker', array( 'render_callback' => array( $this, 'render_ticker' ) ) );
		register_block_type( WUB_ENGINE_DIR . 'blocks/promo-popup', array( 'render_callback' => array( $this, 'render_popup' ) ) );
	}

	/**
	 * Sale countdown. Renders only while the product is on sale with a future end date.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param string              $content    Unused.
	 * @param \WP_Block           $block      Block instance, for the post context.
	 */
	public function render_countdown( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content );
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}

		$product_id = ! empty( $attributes['productId'] ) ? (int) $attributes['productId'] : (int) ( $block->context['postId'] ?? 0 );
		$product    = $product_id ? wc_get_product( $product_id ) : false;
		if ( ! $product instanceof \WC_Product || ! $product->is_on_sale() ) {
			return '';
		}

		$ends = $product->get_date_on_sale_to();
		if ( ! $ends || $ends->getTimestamp() <= time() ) {
			return '';
		}

		$this->queue();

		$label = isset( $attributes['label'] ) && '' !== $attributes['label'] ? (string) $attributes['label'] : __( 'Sale ends in', 'wub-commerce-engine' );

		return sprintf(
			'<div %1$s data-end="%2$s" role="timer" aria-label="%3$s"><span class="wub-cd__label">%3$s</span> <time class="wub-cd__time" datetime="%2$s">%4$s</time></div>',
			get_block_wrapper_attributes( array( 'class' => 'wub-cd' ) ),
			esc_attr( gmdate( 'c', $ends->getTimestamp() ) ),
			esc_html( $label ),
			esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ends->getTimestamp() ) )
		);
	}

	/**
	 * Announcement ticker. Messages are merchant content, optionally limited to a date window.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public function render_ticker( array $attributes ): string {
		$now  = time();
		$from = $this->parse_time( $attributes['startsAt'] ?? '' );
		$to   = $this->parse_time( $attributes['endsAt'] ?? '' );
		if ( ( null !== $from && $now < $from ) || ( null !== $to && $now >= $to ) ) {
			return '';
		}

		$lines = preg_split( '/\r\n|\r|\n/', (string) ( $attributes['messages'] ?? '' ) );
		$lines = array_values( array_filter( array_map( 'trim', false === $lines ? array() : $lines ), static fn( string $line ): bool => '' !== $line ) );
		if ( ! $lines ) {
			return '';
		}

		$this->queue();

		$items = '';
		foreach ( $lines as $line ) {
			$items .= '<li>' . esc_html( $line ) . '</li>';
		}

		return sprintf(
			'<section %1$s aria-label="%2$s"><ul class="wub-tk__list">%3$s</ul><button type="button" class="wub-tk__pause" aria-pressed="false" hidden>%4$s</button></section>',
			get_block_wrapper_attributes( array( 'class' => 'wub-tk' ) ),
			esc_attr__( 'Announcements', 'wub-commerce-engine' ),
			$items,
			esc_html__( 'Pause announcements', 'wub-commerce-engine' )
		);
	}

	/**
	 * Coupon popup. Skipped on cart and checkout, and when the coupon cannot be used.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public function render_popup( array $attributes ): string {
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
			return '';
		}
		if ( ! function_exists( 'wc_format_coupon_code' ) ) {
			return '';
		}

		$code = isset( $attributes['couponCode'] ) ? wc_format_coupon_code( (string) $attributes['couponCode'] ) : '';
		if ( '' === $code || ! $this->coupon_usable( $code ) ) {
			return '';
		}

		$this->queue();

		$heading = isset( $attributes['heading'] ) ? (string) $attributes['heading'] : '';
		$text    = isset( $attributes['text'] ) ? (string) $attributes['text'] : '';
		$delay   = max( 0, min( 120, (int) ( $attributes['delay'] ?? 8 ) ) );
		$days    = max( 1, min( 365, (int) ( $attributes['hideDays'] ?? 7 ) ) );

		return sprintf(
			'<dialog %1$s data-delay="%2$d" data-days="%3$d" data-key="%4$s" aria-labelledby="%5$s"><h2 id="%5$s" class="wub-pop__title">%6$s</h2><p class="wub-pop__text">%7$s</p><p class="wub-pop__code"><code>%8$s</code> <button type="button" class="wub-pop__copy">%9$s</button></p><button type="button" class="wub-pop__close">%10$s</button></dialog>',
			get_block_wrapper_attributes( array( 'class' => 'wub-pop' ) ),
			$delay,
			$days,
			esc_attr( substr( md5( $code ), 0, 10 ) ),
			esc_attr( wp_unique_id( 'wub-pop-title-' ) ),
			esc_html( $heading ),
			esc_html( $text ),
			esc_html( $code ),
			esc_html__( 'Copy code', 'wub-commerce-engine' ),
			esc_html__( 'No thanks', 'wub-commerce-engine' )
		);
	}

	/**
	 * Whether a coupon exists, is published, has not expired and has uses left.
	 *
	 * @param string $code Formatted coupon code.
	 */
	private function coupon_usable( string $code ): bool {
		$coupon = new \WC_Coupon( $code );
		if ( ! $coupon->get_id() || 'publish' !== get_post_status( $coupon->get_id() ) ) {
			return false;
		}
		$expires = $coupon->get_date_expires();
		if ( $expires && $expires->getTimestamp() <= time() ) {
			return false;
		}
		$limit = $coupon->get_usage_limit();
		return ! ( $limit > 0 && $coupon->get_usage_count() >= $limit );
	}

	/**
	 * Parse a site-time date string to a timestamp. Empty or invalid gives null.
	 *
	 * @param mixed $value Raw attribute.
	 */
	private function parse_time( $value ): ?int {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return null;
		}
		try {
			return ( new \DateTimeImmutable( $value, wp_timezone() ) )->getTimestamp();
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Queue the script and stylesheet once per request.
	 */
	private function queue(): void {
		if ( $this->queued ) {
			return;
		}
		$this->queued = true;

		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/promotions/promotions.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/promotions/promotions.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}
}
