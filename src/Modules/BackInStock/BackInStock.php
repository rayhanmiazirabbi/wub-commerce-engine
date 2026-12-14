<?php
/**
 * Back-in-stock notifications.
 *
 * Shoppers leave an email on an out-of-stock product. When WooCommerce reports the product is
 * in stock again, one email goes out through an Action Scheduler job (batched, outside the
 * request that changed the stock) and the subscription is deleted. Emails are only sent if the
 * product is genuinely in stock at send time.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\BackInStock;

use WubEngine\Account\AccountTab;
use WubEngine\API\RateLimiter;
use WubEngine\API\SearchRoute;
use WubEngine\API\StockSubscribeRoute;
use WubEngine\Core\AbstractModule;
use WubEngine\Emails\EmailTemplates;

defined( 'ABSPATH' ) || exit;

/**
 * Back-in-stock module.
 */
final class BackInStock extends AbstractModule {

	private const HANDLE = 'wub-engine-back-in-stock';
	private const JOB    = 'wub_engine_bis_notify';
	private const BATCH  = 25;
	private const UNSUB  = 'wub_engine_stock_unsubscribe';

	/**
	 * Whether the assets are already queued for this request.
	 *
	 * @var bool
	 */
	private bool $queued = false;

	/**
	 * Subscription table.
	 *
	 * @var SubscriptionStore|null
	 */
	private ?SubscriptionStore $store = null;

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'back-in-stock';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Back in stock', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Lets shoppers ask for one email when an out-of-stock product returns, sent from a background job.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when back-in-stock.js changes.
	 */
	public function js_weight_kb(): float {
		return 0.6;
	}

	/**
	 * Whether the Optimised preset enables it.
	 */
	public function optimised_default(): bool {
		return true;
	}

	/**
	 * Create the table.
	 */
	public function activate(): void {
		$this->store()->install();
		AccountTab::flag_flush();
	}

	/**
	 * Stop pending notification jobs. Waiting subscriptions are kept for when it is switched back on.
	 */
	public function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::JOB );
		}
		wp_clear_scheduled_hook( self::JOB );
		AccountTab::flag_flush();
	}

	/**
	 * Hook everything. Assets are queued by the block, so pages without it load nothing.
	 */
	public function register(): void {
		( new StockSubscribeRoute( $this->store(), new RateLimiter( 'stock-subscribe', 5, 600 ) ) )->register();

		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'woocommerce_product_set_stock_status', array( $this, 'on_stock_status' ), 10, 2 );
		add_action( 'woocommerce_variation_set_stock_status', array( $this, 'on_stock_status' ), 10, 2 );
		add_action( self::JOB, array( $this, 'send_batch' ), 10, 2 );
		add_action( 'admin_post_' . self::UNSUB, array( $this, 'handle_unsubscribe' ) );
		( new AccountTab( 'stock-alerts', fn() => __( 'Stock alerts', 'wub-commerce-engine' ), array( $this, 'render_account_tab' ) ) )->register();
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
	}

	/**
	 * Register the block.
	 */
	public function register_block(): void {
		register_block_type( WUB_ENGINE_DIR . 'blocks/back-in-stock', array( 'render_callback' => array( $this, 'render_block' ) ) );
	}

	/**
	 * Queue a notification job when something comes back in stock.
	 *
	 * Variations notify on their own id: a subscription row for a variation stores the parent as
	 * product_id and the variation as variation_id, so the job resolves both.
	 *
	 * @param int    $id     Product or variation id.
	 * @param string $status New stock status.
	 */
	public function on_stock_status( $id, $status ): void {
		if ( 'instock' !== $status ) {
			return;
		}
		$product = wc_get_product( (int) $id );
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$variation_id = $product instanceof \WC_Product_Variation ? $product->get_id() : 0;
		$product_id   = $variation_id ? $product->get_parent_id() : $product->get_id();

		if ( ! $this->store()->waiting( $product_id, $variation_id, 1 ) ) {
			return;
		}
		if ( function_exists( 'as_enqueue_async_action' ) && ! ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::JOB, array( $product_id, $variation_id ), 'wub-engine' ) ) ) {
			as_enqueue_async_action( self::JOB, array( $product_id, $variation_id ), 'wub-engine' );
		} elseif ( ! function_exists( 'as_enqueue_async_action' ) ) {
			wp_schedule_single_event( time(), self::JOB, array( $product_id, $variation_id ) );
		}
	}

	/**
	 * Send one batch of emails, then queue another if more are waiting.
	 *
	 * @param int $product_id   Product id.
	 * @param int $variation_id Variation id, or 0.
	 */
	public function send_batch( $product_id, $variation_id ): void {
		$product_id   = (int) $product_id;
		$variation_id = (int) $variation_id;

		$target = wc_get_product( $variation_id ? $variation_id : $product_id );
		// Stock may have run out again before the job ran. Keep the subscriptions and wait.
		if ( ! $target instanceof \WC_Product || 'instock' !== $target->get_stock_status() || 'publish' !== get_post_status( $product_id ) ) {
			return;
		}

		$rows = $this->store()->waiting( $product_id, $variation_id, self::BATCH );
		foreach ( $rows as $row ) {
			if ( $this->send_email( $row->email, $target ) ) {
				$this->store()->delete( (int) $row->id );
				do_action( 'wub_engine_stock_notified', (int) $row->user_id, $product_id );
			}
		}

		if ( count( $rows ) === self::BATCH ) {
			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( self::JOB, array( $product_id, $variation_id ), 'wub-engine' );
			} else {
				wp_schedule_single_event( time() + 60, self::JOB, array( $product_id, $variation_id ) );
			}
		}
	}

	/**
	 * Send the notification through WooCommerce's mailer so it uses the store's email styling.
	 *
	 * @param string      $to      Recipient.
	 * @param \WC_Product $product Product or variation that is back.
	 */
	private function send_email( string $to, \WC_Product $product ): bool {
		return EmailTemplates::send( EmailTemplates::BACK_IN_STOCK, $to, $product );
	}

	/**
	 * Account tab: the signed-in customer's waiting back-in-stock requests, each with a remove button.
	 */
	public function render_account_tab(): void {
		$rows = $this->store()->for_user( get_current_user_id() );
		if ( ! $rows ) {
			echo '<div class="woocommerce-info">' . esc_html__( 'You are not waiting on any out-of-stock products. Use "Email me when it is back" on a product to add one.', 'wub-commerce-engine' ) . '</div>';
			return;
		}

		echo '<p>' . esc_html__( 'We email you once when each of these is back in stock, then remove the request.', 'wub-commerce-engine' ) . '</p><ul class="wub-stock-alerts">';
		foreach ( $rows as $row ) {
			$product = wc_get_product( (int) ( $row->variation_id ? $row->variation_id : $row->product_id ) );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$name = $product->get_name();
			if ( $product instanceof \WC_Product_Variation ) {
				$name = get_the_title( (int) $row->product_id ) . ' (' . wp_strip_all_tags( wc_get_formatted_variation( $product, true, false ) ) . ')';
			}
			echo '<li class="wub-stock-alerts__item"><a href="' . esc_url( $product->get_permalink() ) . '">' . esc_html( $name ) . '</a>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( self::UNSUB . $row->id );
			printf(
				'<input type="hidden" name="action" value="%1$s"><input type="hidden" name="subscription" value="%2$d"><button type="submit" class="button" aria-label="%4$s">%3$s</button>',
				esc_attr( self::UNSUB ),
				(int) $row->id,
				esc_html__( 'Remove', 'wub-commerce-engine' ),
				/* translators: %s: product name */
				esc_attr( sprintf( __( 'Remove stock alert for %s', 'wub-commerce-engine' ), $name ) )
			);
			echo '</form></li>';
		}
		echo '</ul>';
	}

	/**
	 * Remove one of the signed-in customer's requests.
	 */
	public function handle_unsubscribe(): void {
		$id = isset( $_POST['subscription'] ) ? absint( $_POST['subscription'] ) : 0;
		check_admin_referer( self::UNSUB . $id );
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Please log in first.', 'wub-commerce-engine' ), 403 );
		}
		$this->store()->delete_for_user( $id, get_current_user_id() );
		wp_safe_redirect( wc_get_endpoint_url( 'stock-alerts', '', wc_get_page_permalink( 'myaccount' ) ) );
		exit;
	}

	/**
	 * Sign-up form. Renders only for a product (or variation) that is really out of stock.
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

		$picker = '';
		if ( $product->is_type( 'variable' ) ) {
			$options = '';
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child instanceof \WC_Product_Variation && 'outofstock' === $child->get_stock_status() ) {
					$options .= sprintf( '<option value="%1$d">%2$s</option>', $child_id, esc_html( wp_strip_all_tags( wc_get_formatted_variation( $child, true, false ) ) ) );
				}
			}
			if ( '' === $options ) {
				return '';
			}
			$picker = sprintf(
				'<label class="wub-bis__label">%1$s <select name="variation_id" required>%2$s</select></label>',
				esc_html__( 'Option', 'wub-commerce-engine' ),
				$options
			);
		} elseif ( ! $product->is_type( 'simple' ) || 'outofstock' !== $product->get_stock_status() ) {
			return '';
		}

		$this->queue();

		$title = isset( $attributes['title'] ) && '' !== $attributes['title'] ? (string) $attributes['title'] : __( 'Email me when it is back', 'wub-commerce-engine' );

		return sprintf(
			'<section %1$s><h2 class="wub-bis__title">%2$s</h2><form class="wub-bis__form" novalidate><input type="hidden" name="product_id" value="%3$d">%4$s<label class="wub-bis__label">%5$s <input type="email" name="email" autocomplete="email" required></label><div class="wub-bis__trap" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div><button type="submit" class="wub-bis__submit">%6$s</button><p class="wub-bis__status" role="status"></p></form></section>',
			get_block_wrapper_attributes( array( 'class' => 'wub-bis' ) ),
			esc_html( $title ),
			$product->get_id(),
			$picker,
			esc_html__( 'Email address', 'wub-commerce-engine' ),
			esc_html__( 'Notify me', 'wub-commerce-engine' )
		);
	}

	/**
	 * Register the privacy exporter.
	 *
	 * @param array<string,mixed> $exporters Existing exporters.
	 * @return array<string,mixed>
	 */
	public function add_exporter( array $exporters ): array {
		$exporters['wub-engine-stock'] = array(
			'exporter_friendly_name' => __( 'Back-in-stock requests', 'wub-commerce-engine' ),
			'callback'               => array( $this, 'export_data' ),
		);
		return $exporters;
	}

	/**
	 * Register the privacy eraser.
	 *
	 * @param array<string,mixed> $erasers Existing erasers.
	 * @return array<string,mixed>
	 */
	public function add_eraser( array $erasers ): array {
		$erasers['wub-engine-stock'] = array(
			'eraser_friendly_name' => __( 'Back-in-stock requests', 'wub-commerce-engine' ),
			'callback'             => array( $this, 'erase_data' ),
		);
		return $erasers;
	}

	/**
	 * Privacy export callback.
	 *
	 * @param string $email Email address.
	 * @return array{data:array<int,array<string,mixed>>,done:bool}
	 */
	public function export_data( $email ): array {
		$data = array();
		foreach ( $this->store()->for_email( (string) $email ) as $row ) {
			$data[] = array(
				'group_id'    => 'wub-engine-stock',
				'group_label' => __( 'Back-in-stock requests', 'wub-commerce-engine' ),
				'item_id'     => 'wub-engine-stock-' . $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Product', 'wub-commerce-engine' ),
						'value' => get_the_title( (int) $row->product_id ),
					),
					array(
						'name'  => __( 'Requested', 'wub-commerce-engine' ),
						'value' => $row->created_gmt,
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Privacy erasure callback.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed:bool,items_retained:bool,messages:array<int,string>,done:bool}
	 */
	public function erase_data( $email ): array {
		return array(
			'items_removed'  => $this->store()->delete_for_email( (string) $email ) > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Lazily built store.
	 */
	private function store(): SubscriptionStore {
		return $this->store ??= new SubscriptionStore();
	}

	/**
	 * Queue the script and stylesheet once per request.
	 */
	private function queue(): void {
		if ( $this->queued ) {
			return;
		}
		$this->queued = true;

		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/back-in-stock/back-in-stock.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/back-in-stock/back-in-stock.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubBackInStock = ' . wp_json_encode(
				array(
					'endpoint' => esc_url_raw( rest_url( SearchRoute::NAMESPACE_ . '/stock-subscribe' ) ),
					'i18n'     => array(
						'sending' => __( 'Sending…', 'wub-commerce-engine' ),
						'error'   => __( 'Something went wrong. Please try again.', 'wub-commerce-engine' ),
						'email'   => __( 'Enter a valid email address.', 'wub-commerce-engine' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
