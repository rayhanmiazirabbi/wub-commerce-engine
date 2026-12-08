<?php
/**
 * Product questions and answers.
 *
 * Questions are comments of type wub_question, held for moderation. A moderator answers by
 * replying in the normal Comments screen; any approved reply to a question counts as an answer
 * and is stored as type wub_answer. Both types are kept out of the WooCommerce reviews list.
 * Privacy export and erasure are handled by WordPress core, which already covers comments.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\ProductQA;

use WubEngine\API\QuestionRoute;
use WubEngine\API\RateLimiter;
use WubEngine\API\SearchRoute;
use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Product Q&A module.
 */
final class ProductQA extends AbstractModule {

	public const QUESTION = 'wub_question';
	public const ANSWER   = 'wub_answer';

	private const HANDLE   = 'wub-engine-product-qa';
	private const PER_PAGE = 10;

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
		return 'product-qa';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Product Q&A', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Shoppers ask questions on a product; approved questions and the answers you reply with are listed under it.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when product-qa.js changes.
	 */
	public function js_weight_kb(): float {
		return 0.6;
	}

	/**
	 * Hook everything. Assets are queued by the block, so pages without it load nothing.
	 */
	public function register(): void {
		( new QuestionRoute( new RateLimiter( 'product-question', 5, 600 ) ) )->register();

		if ( is_admin() ) {
			( new QuestionsPage() )->register();
		}

		add_action( 'init', array( $this, 'register_block' ) );
		add_filter( 'preprocess_comment', array( $this, 'tag_answer' ) );
		add_filter( 'comments_template_query_args', array( $this, 'hide_from_reviews' ) );
	}

	/**
	 * Register the block.
	 */
	public function register_block(): void {
		register_block_type( WUB_ENGINE_DIR . 'blocks/product-qa', array( 'render_callback' => array( $this, 'render_block' ) ) );
	}

	/**
	 * Mark a moderator's reply to a question as an answer.
	 *
	 * @param array<string,mixed> $data Comment data.
	 * @return array<string,mixed>
	 */
	public function tag_answer( array $data ): array {
		$parent = (int) ( $data['comment_parent'] ?? 0 );
		if ( $parent && self::QUESTION === get_comment_type( $parent ) ) {
			$data['comment_type'] = self::ANSWER;
		}
		return $data;
	}

	/**
	 * Keep questions and answers out of the product reviews list.
	 *
	 * @param array<string,mixed> $args Comment query args.
	 * @return array<string,mixed>
	 */
	public function hide_from_reviews( array $args ): array {
		$not_in               = isset( $args['type__not_in'] ) ? (array) $args['type__not_in'] : array();
		$args['type__not_in'] = array_merge( $not_in, array( self::QUESTION, self::ANSWER ) );
		return $args;
	}

	/**
	 * Question list and form.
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

		$this->queue();

		$title     = isset( $attributes['title'] ) && '' !== $attributes['title'] ? (string) $attributes['title'] : __( 'Questions and answers', 'wub-commerce-engine' );
		$questions = get_comments(
			array(
				'post_id' => $product->get_id(),
				'type'    => self::QUESTION,
				'status'  => 'approve',
				'number'  => self::PER_PAGE,
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			)
		);

		// One query for every answer on the page, not one per question.
		$answers = array();
		if ( $questions ) {
			foreach ( get_comments(
				array(
					'parent__in' => wp_list_pluck( $questions, 'comment_ID' ),
					'status'     => 'approve',
					'orderby'    => 'comment_date_gmt',
					'order'      => 'ASC',
				)
			) as $answer ) {
				$answers[ (int) $answer->comment_parent ][] = $answer;
			}
		}

		$list = '';
		foreach ( $questions as $question ) {
			$list .= '<li class="wub-qa__item"><p class="wub-qa__question"><strong>' . esc_html__( 'Q:', 'wub-commerce-engine' ) . '</strong> ' . esc_html( $question->comment_content ) . '</p>';
			foreach ( $answers[ (int) $question->comment_ID ] ?? array() as $answer ) {
				$list .= '<p class="wub-qa__answer"><strong>' . esc_html__( 'A:', 'wub-commerce-engine' ) . '</strong> ' . esc_html( $answer->comment_content ) . '</p>';
			}
			$list .= '</li>';
		}
		if ( '' === $list ) {
			$list = '<li class="wub-qa__empty">' . esc_html__( 'No questions yet. Be the first to ask.', 'wub-commerce-engine' ) . '</li>';
		}

		return sprintf(
			'<section %1$s><h2 class="wub-qa__title">%2$s</h2><ul class="wub-qa__list">%3$s</ul><form class="wub-qa__form" novalidate><input type="hidden" name="product_id" value="%4$d"><label class="wub-qa__label">%5$s <input type="text" name="name" autocomplete="name" required></label><label class="wub-qa__label">%6$s <input type="email" name="email" autocomplete="email" required></label><label class="wub-qa__label">%7$s <textarea name="question" rows="3" maxlength="1000" required></textarea></label><div class="wub-qa__trap" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div><button type="submit" class="wub-qa__submit">%8$s</button><p class="wub-qa__status" role="status"></p></form></section>',
			get_block_wrapper_attributes( array( 'class' => 'wub-qa' ) ),
			esc_html( $title ),
			$list,
			$product->get_id(),
			esc_html__( 'Name', 'wub-commerce-engine' ),
			esc_html__( 'Email (never shown)', 'wub-commerce-engine' ),
			esc_html__( 'Your question', 'wub-commerce-engine' ),
			esc_html__( 'Ask', 'wub-commerce-engine' )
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

		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/product-qa/product-qa.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/product-qa/product-qa.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubProductQA = ' . wp_json_encode(
				array(
					'endpoint' => esc_url_raw( rest_url( SearchRoute::NAMESPACE_ . '/questions' ) ),
					'i18n'     => array(
						'sending' => __( 'Sending…', 'wub-commerce-engine' ),
						'error'   => __( 'Something went wrong. Please try again.', 'wub-commerce-engine' ),
						'missing' => __( 'Enter your name, a valid email address and your question.', 'wub-commerce-engine' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
