<?php
/**
 * Advanced reviews: rating breakdown and "helpful" votes.
 *
 * The breakdown block reads WooCommerce's own rating counts, so it only ever shows real
 * reviews. Helpful votes are counted per approved review; nothing is seeded or inflated.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Reviews;

use WubEngine\API\RateLimiter;
use WubEngine\API\ReviewHelpfulRoute;
use WubEngine\API\SearchRoute;
use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Reviews module.
 */
final class Reviews extends AbstractModule {

	public const HELPFUL = '_wub_helpful_count';
	public const VOTERS  = '_wub_helpful_voters';

	private const HANDLE = 'wub-engine-reviews';

	/**
	 * Whether the script is already queued for this request.
	 *
	 * @var bool
	 */
	private bool $queued = false;

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'reviews';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Advanced reviews', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Rating breakdown bars from real review counts, a helpful vote on each review, photo uploads, and sorting and filtering of the review list.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when reviews.js changes.
	 */
	public function js_weight_kb(): float {
		return 0.5;
	}

	/**
	 * Hook everything. Assets are queued when a block or vote button renders.
	 */
	public function register(): void {
		( new ReviewHelpfulRoute( new RateLimiter( 'review-helpful', 20, 600 ) ) )->register();

		( new ReviewPhotos() )->register();
		( new ReviewFilters() )->register();

		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'woocommerce_review_after_comment_text', array( $this, 'render_vote' ), 20 );
	}

	/**
	 * Register the block.
	 */
	public function register_block(): void {
		register_block_type( WUB_ENGINE_DIR . 'blocks/review-summary', array( 'render_callback' => array( $this, 'render_summary' ) ) );
	}

	/**
	 * Rating breakdown. Renders nothing until the product has a real review.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param string              $content    Unused.
	 * @param \WP_Block           $block      Block instance, for the post context.
	 */
	public function render_summary( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content );
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$product_id = ! empty( $attributes['productId'] ) ? (int) $attributes['productId'] : (int) ( $block->context['postId'] ?? 0 );
		$product    = $product_id ? wc_get_product( $product_id ) : false;
		if ( ! $product instanceof \WC_Product ) {
			return '';
		}

		$counts = array_map( 'intval', (array) $product->get_rating_counts() );
		$total  = array_sum( $counts );
		if ( $total < 1 ) {
			return '';
		}

		$this->queue_style();

		$rows = '';
		for ( $star = 5; $star >= 1; --$star ) {
			$n     = $counts[ $star ] ?? 0;
			$pct   = (int) round( $n / $total * 100 );
			$rows .= sprintf(
				'<li class="wub-rev__row"><span class="wub-rev__label">%1$s</span><span class="wub-rev__bar" aria-hidden="true"><span style="inline-size:%2$d%%"></span></span><span class="wub-rev__n">%3$d</span></li>',
				/* translators: %d: number of stars */
				esc_html( sprintf( _n( '%d star', '%d stars', $star, 'wub-commerce-engine' ), $star ) ),
				$pct,
				$n
			);
		}

		return sprintf(
			'<section %1$s><p class="wub-rev__avg"><strong>%2$s</strong> %3$s</p><ul class="wub-rev__rows">%4$s</ul></section>',
			get_block_wrapper_attributes( array( 'class' => 'wub-rev' ) ),
			esc_html( number_format_i18n( (float) $product->get_average_rating(), 1 ) ),
			/* translators: %s: number of reviews */
			esc_html( sprintf( _n( 'out of 5, from %s review', 'out of 5, from %s reviews', $total, 'wub-commerce-engine' ), number_format_i18n( $total ) ) ),
			$rows
		);
	}

	/**
	 * Print the helpful button under a review.
	 *
	 * @param \WP_Comment $comment Review.
	 */
	public function render_vote( $comment ): void {
		if ( '1' !== $comment->comment_approved ) {
			return;
		}
		$this->queue();
		$count = (int) get_comment_meta( (int) $comment->comment_ID, self::HELPFUL, true );
		$text  = '';
		if ( $count > 0 ) {
			/* translators: %s: vote count */
			$text = sprintf( _n( '%s person found this helpful', '%s people found this helpful', $count, 'wub-commerce-engine' ), number_format_i18n( $count ) );
		}

		printf(
			'<p class="wub-rev__vote"><button type="button" class="wub-rev__helpful" data-comment="%1$d">%2$s</button> <span class="wub-rev__count" role="status">%3$s</span></p>',
			(int) $comment->comment_ID,
			esc_html__( 'Helpful', 'wub-commerce-engine' ),
			esc_html( $text )
		);
	}

	/**
	 * Enqueue the stylesheet (WordPress de-duplicates repeat calls).
	 */
	private function queue_style(): void {
		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/reviews/reviews.css', array(), WUB_ENGINE_VERSION );
	}

	/**
	 * Queue the script and stylesheet once per request.
	 */
	private function queue(): void {
		if ( $this->queued ) {
			return;
		}
		$this->queued = true;

		$this->queue_style();
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/reviews/reviews.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubReviews = ' . wp_json_encode(
				array(
					'endpoint' => esc_url_raw( rest_url( SearchRoute::NAMESPACE_ . '/review-helpful' ) ),
					'i18n'     => array(
						'one'   => __( '1 person found this helpful', 'wub-commerce-engine' ),
						/* translators: %d: vote count */
						'many'  => __( '%d people found this helpful', 'wub-commerce-engine' ),
						'error' => __( 'Could not save your vote.', 'wub-commerce-engine' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
