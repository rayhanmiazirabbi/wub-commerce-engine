<?php
/**
 * Installable store with an offline shell and opt-in account alerts.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\StoreApp;

use WubEngine\Core\AbstractModule;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

defined( 'ABSPATH' ) || exit;

/** No cached pages, account details or checkout requests. */
final class StoreApp extends AbstractModule {

	private const OPTION = 'wub_engine_push';

	/** Module ID. */
	public function id(): string {
		return 'store-app';
	}

	/** Module name. */
	public function label(): string {
		return __( 'Store app', 'wub-commerce-engine' );
	}

	/** Module requirements. */
	public function description(): string {
		return __( 'Installable storefront and offline fallback. Optional account alerts require Web Push and VAPID keys.', 'wub-commerce-engine' );
	}

	/** Hook the manifest and service worker under the store URL. */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'resource' ), 0 );
		add_action( 'wp_head', array( $this, 'manifest' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'scripts' ) );
		if ( ! defined( 'WUB_ENGINE_VAPID' ) || ! is_array( WUB_ENGINE_VAPID ) || empty( WUB_ENGINE_VAPID['publicKey'] ) || empty( WUB_ENGINE_VAPID['privateKey'] ) || empty( WUB_ENGINE_VAPID['subject'] ) ) {
			return;
		}
		$autoload = WUB_ENGINE_DIR . 'vendor/autoload.php';
		if ( is_readable( $autoload ) ) {
			require_once $autoload;
		}
		if ( class_exists( WebPush::class ) ) {
			add_action( 'woocommerce_account_dashboard', array( $this, 'button' ) );
			add_action( 'wp_ajax_wub_engine_push', array( $this, 'subscribe' ) );
			add_action( 'woocommerce_order_status_changed', array( $this, 'order' ), 10, 4 );
			add_action( 'wub_engine_stock_notified', array( $this, 'schedule' ) );
			add_action( 'wub_engine_send_push', array( $this, 'send' ) );
		}
	}

	/** Link the manifest. */
	public function manifest(): void {
		printf( '<link rel="manifest" href="%s">', esc_url( home_url( '/?wub_app=manifest' ) ) );
	}

	/** Register on secure origins only, with a first-party scope. */
	public function scripts(): void {
		wp_enqueue_script( 'wub-engine-app', WUB_ENGINE_URL . 'assets/store-app/app.js', array(), WUB_ENGINE_VERSION, true );
		wp_add_inline_script(
			'wub-engine-app',
			'window.wubStoreApp=' . wp_json_encode(
				array(
					'worker' => home_url( '/?wub_app=worker' ),
					'scope'  => home_url( '/' ),
				)
			) . ';',
			'before'
		);
	}

	/** Public read-only resources. */
	public function resource(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public resource selector.
		$type = isset( $_GET['wub_app'] ) && is_string( $_GET['wub_app'] ) ? sanitize_key( $_GET['wub_app'] ) : '';
		if ( 'manifest' === $type ) {
			$icons = array();
			foreach ( array( 192, 512 ) as $size ) {
				$url = get_site_icon_url( $size );
				if ( $url ) {
					$icons[] = array(
						'src'   => $url,
						'sizes' => $size . 'x' . $size,
					);
				}
			}
			wp_send_json(
				array(
					'name'      => get_bloginfo( 'name' ),
					'start_url' => home_url( '/' ),
					'scope'     => home_url( '/' ),
					'display'   => 'standalone',
					'icons'     => $icons,
				)
			);
		}
		if ( 'worker' === $type ) {
			nocache_headers();
			header( 'Content-Type: application/javascript; charset=utf-8' );
			$config = array(
				'offline' => esc_html__( 'You are offline. Reconnect and reload this page.', 'wub-commerce-engine' ),
				'title'   => get_bloginfo( 'name' ),
				'alert'   => __( 'There is a new update for your account.', 'wub-commerce-engine' ),
				'account' => wc_get_page_permalink( 'myaccount' ),
			);
			echo 'const store = ' . wp_json_encode( $config, JSON_HEX_TAG ) . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON for JS.
			readfile( WUB_ENGINE_DIR . 'assets/store-app/worker.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Static script.
			exit;
		}
	}

	/** The private dashboard is excluded from page caches. */
	public function button(): void {
		printf(
			'<button type="button" hidden data-wub-push="%s" data-endpoint="%s" data-nonce="%s" data-disable="%s">%s</button>',
			esc_attr( constant( 'WUB_ENGINE_VAPID' )['publicKey'] ),
			esc_url( admin_url( 'admin-ajax.php' ) ),
			esc_attr( wp_create_nonce( self::OPTION ) ),
			esc_attr__( 'Disable account notifications', 'wub-commerce-engine' ),
			esc_html__( 'Enable order and stock notifications on this device', 'wub-commerce-engine' )
		);
	}

	/** Save only the current account's subscription on this site. */
	public function subscribe(): void {
		check_ajax_referer( self::OPTION, 'nonce' );
		$user = get_current_user_id();
		if ( ! current_user_can( 'read' ) || ! isset( $_POST['subscription'] ) || ! is_string( $_POST['subscription'] ) ) {
			wp_send_json_error( null, 403 );
		}
		$value = sanitize_text_field( wp_unslash( $_POST['subscription'] ) );
		if ( '' === $value ) {
			delete_user_option( $user, self::OPTION );
			wp_send_json_success();
		}
		$sub = json_decode( substr( $value, 0, 4096 ), true );
		$url = $sub['endpoint'] ?? '';
		if ( ! is_string( $url ) || ! preg_match( '~^https://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com|[a-z0-9-]+\.notify\.windows\.com)/[a-zA-Z0-9_:./?=&%-]+$~D', $url ) ) {
			wp_send_json_error( null, 400 );
		}
		foreach ( array(
			'p256dh' => 87,
			'auth'   => 22,
		) as $key => $length ) {
			$token = $sub['keys'][ $key ] ?? '';
			if ( ! is_string( $token ) || strlen( $token ) !== $length || ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $token ) ) {
				wp_send_json_error( null, 400 );
			}
		}
		update_user_option(
			$user,
			self::OPTION,
			array(
				'endpoint'        => $url,
				'contentEncoding' => 'aes128gcm',
				'keys'            => array_intersect_key( $sub['keys'], array_flip( array( 'p256dh', 'auth' ) ) ),
			)
		);
		wp_send_json_success();
	}

	/**
	 * Queue order updates outside checkout.
	 *
	 * @param int       $id    Order ID.
	 * @param string    $from  Old status.
	 * @param string    $to    New status.
	 * @param \WC_Order $order Updated order.
	 */
	public function order( int $id, string $from, string $to, \WC_Order $order ): void {
		if ( ! in_array( $to, array( 'checkout-draft', 'pending' ), true ) ) {
			$this->schedule( $order->get_customer_id() );
		}
	}

	/**
	 * Only enqueue opted-in customers.
	 *
	 * @param int $user Account ID.
	 */
	public function schedule( int $user ): void {
		if ( $user && function_exists( 'as_enqueue_async_action' ) && get_user_option( self::OPTION, $user ) ) {
			as_enqueue_async_action( 'wub_engine_send_push', array( $user ), 'wub-engine' );
		}
	}

	/**
	 * Recheck consent at delivery and remove expired endpoints.
	 *
	 * @param int $user Account ID.
	 */
	public function send( int $user ): void {
		$sub = get_user_option( self::OPTION, $user );
		if ( ! is_array( $sub ) ) {
			return;
		}
		$client = new WebPush( array( 'VAPID' => constant( 'WUB_ENGINE_VAPID' ) ) );
		$report = $client->sendOneNotification( Subscription::create( $sub ), 'update' );
		if ( $report->isSubscriptionExpired() && get_user_option( self::OPTION, $user ) === $sub ) {
			delete_user_option( $user, self::OPTION );
		}
	}
}
