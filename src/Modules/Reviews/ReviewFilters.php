<?php
/**
 * Sorting and filtering of the product review list.
 *
 * State lives in the query string (wub_rsort, wub_rstar, wub_rphotos), so it works without
 * JavaScript and can be linked to. Every value is checked against a whitelist and applied to
 * the review query through core's comments_template_query_args filter. Star counts shown in
 * the control come from WooCommerce's real rating counts.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Reviews;

defined( 'ABSPATH' ) || exit;

/**
 * Review sort and filter control.
 */
final class ReviewFilters {

	private const SORTS = array( 'recent', 'helpful', 'highest', 'lowest' );

	/**
	 * Hook everything.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_filter( 'comments_template_query_args', array( $this, 'apply' ), 20 );
	}

	/**
	 * Register the block.
	 */
	public function register_block(): void {
		register_block_type( WUB_ENGINE_DIR . 'blocks/review-filters', array( 'render_callback' => array( $this, 'render_block' ) ) );
	}

	/**
	 * Current, validated request state.
	 *
	 * @return array{sort:string,star:int,photos:bool}
	 */
	private function state(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display filter, whitelisted below.
		$sort = isset( $_GET['wub_rsort'] ) ? sanitize_key( wp_unslash( (string) $_GET['wub_rsort'] ) ) : 'recent';
		$star = isset( $_GET['wub_rstar'] ) ? absint( wp_unslash( $_GET['wub_rstar'] ) ) : 0;
		$pics = ! empty( $_GET['wub_rphotos'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return array(
			'sort'   => in_array( $sort, self::SORTS, true ) ? $sort : 'recent',
			'star'   => ( $star >= 1 && $star <= 5 ) ? $star : 0,
			'photos' => $pics,
		);
	}

	/**
	 * Apply the state to the review query on a product page.
	 *
	 * @param array<string,mixed> $args Comment query args.
	 * @return array<string,mixed>
	 */
	public function apply( array $args ): array {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return $args;
		}
		$state = $this->state();
		$meta  = array();

		if ( $state['star'] ) {
			$meta[] = array(
				'key'     => 'rating',
				'value'   => $state['star'],
				'compare' => '=',
				'type'    => 'NUMERIC',
			);
		}
		if ( $state['photos'] ) {
			$meta[] = array(
				'key'     => ReviewPhotos::META,
				'compare' => 'EXISTS',
			);
		}

		$meta_key = array(
			'helpful' => Reviews::HELPFUL,
			'highest' => 'rating',
			'lowest'  => 'rating',
		)[ $state['sort'] ] ?? '';
		if ( '' !== $meta_key ) {
			$this->sort_by_meta( $meta_key, 'lowest' === $state['sort'] ? 'ASC' : 'DESC' );
		}

		if ( $meta ) {
			$existing           = ! empty( $args['meta_query'] ) ? array( $args['meta_query'] ) : array();
			$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $existing, $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded to one product's reviews.
		}

		return $args;
	}

	/**
	 * Order the next review query by a numeric comment meta value, newest first on ties.
	 *
	 * A correlated subquery keeps reviews that lack the meta (they sort last) and leaves
	 * replies alone, which a meta_query orderby would drop.
	 *
	 * @param string $key       Meta key.
	 * @param string $direction ASC or DESC.
	 */
	private function sort_by_meta( string $key, string $direction ): void {
		$once = function ( array $clauses ) use ( $key, $direction, &$once ): array {
			remove_filter( 'comments_clauses', $once );
			global $wpdb;
			$clauses['orderby'] = $wpdb->prepare(
				"(SELECT CAST(cm.meta_value AS DECIMAL(10,2)) FROM {$wpdb->commentmeta} cm WHERE cm.comment_id = {$wpdb->comments}.comment_ID AND cm.meta_key = %s LIMIT 1) {$direction}, {$wpdb->comments}.comment_date_gmt DESC, {$wpdb->comments}.comment_ID DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and a fixed ASC/DESC literal.
				$key
			);
			return $clauses;
		};
		add_filter( 'comments_clauses', $once );
	}

	/**
	 * Sort and filter form. Renders nothing until the product has a real review.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param string              $content    Unused.
	 * @param \WP_Block           $block      Block instance, for the post context.
	 */
	public function render_block( array $attributes, string $content, \WP_Block $block ): string {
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
		if ( array_sum( $counts ) < 1 && ! $product->get_review_count() ) {
			return '';
		}

		$state = $this->state();

		$sorts        = array(
			'recent'  => __( 'Most recent', 'wub-commerce-engine' ),
			'helpful' => __( 'Most helpful', 'wub-commerce-engine' ),
			'highest' => __( 'Highest rating', 'wub-commerce-engine' ),
			'lowest'  => __( 'Lowest rating', 'wub-commerce-engine' ),
		);
		$sort_options = '';
		foreach ( $sorts as $value => $label ) {
			$sort_options .= sprintf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $state['sort'], $value, false ), esc_html( $label ) );
		}

		$star_options = sprintf( '<option value="0">%s</option>', esc_html__( 'All ratings', 'wub-commerce-engine' ) );
		for ( $star = 5; $star >= 1; --$star ) {
			$star_options .= sprintf(
				'<option value="%1$d"%2$s>%3$s</option>',
				$star,
				selected( $state['star'], $star, false ),
				/* translators: 1: stars, 2: number of reviews */
				esc_html( sprintf( __( '%1$d stars (%2$d)', 'wub-commerce-engine' ), $star, $counts[ $star ] ?? 0 ) )
			);
		}

		wp_enqueue_style( 'wub-engine-reviews', WUB_ENGINE_URL . 'assets/reviews/reviews.css', array(), WUB_ENGINE_VERSION );

		return sprintf(
			'<form %1$s method="get" action="%2$s"><label>%3$s <select name="wub_rsort">%4$s</select></label><label>%5$s <select name="wub_rstar">%6$s</select></label><label class="wub-revf__check"><input type="checkbox" name="wub_rphotos" value="1"%7$s> %8$s</label><button type="submit">%9$s</button></form>',
			get_block_wrapper_attributes( array( 'class' => 'wub-revf' ) ),
			esc_url( $product->get_permalink() . '#reviews' ),
			esc_html__( 'Sort by', 'wub-commerce-engine' ),
			$sort_options,
			esc_html__( 'Show', 'wub-commerce-engine' ),
			$star_options,
			checked( $state['photos'], true, false ),
			esc_html__( 'With photos only', 'wub-commerce-engine' ),
			esc_html__( 'Apply', 'wub-commerce-engine' )
		);
	}
}
