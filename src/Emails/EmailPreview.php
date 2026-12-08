<?php
/**
 * Admin screen: WooCommerce → Engine emails. Preview each engine email and send a test to yourself.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Email preview and test-send page.
 */
final class EmailPreview {

	private const SLUG   = 'wub-engine-emails';
	private const ACTION = 'wub_engine_email_test';
	private const CAP    = 'manage_woocommerce';

	/**
	 * Hook the page and the test-send handler.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_test' ) );
	}

	/**
	 * Add the WooCommerce submenu.
	 */
	public function add_page(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Engine emails', 'wub-commerce-engine' ),
			__( 'Engine emails', 'wub-commerce-engine' ),
			self::CAP,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Send a test copy to the signed-in admin only. The recipient is never taken from the request.
	 */
	public function handle_test(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wub-commerce-engine' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$template = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( (string) $_POST['template'] ) ) : '';
		$product  = wc_get_product( isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0 );
		$user     = wp_get_current_user();

		$sent = $product instanceof \WC_Product
			&& isset( EmailTemplates::all()[ $template ] )
			&& EmailTemplates::send( $template, $user->user_email, $product, __( '[Test] ', 'wub-commerce-engine' ) );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => self::SLUG,
					'template' => $template,
					'product'  => $product instanceof \WC_Product ? $product->get_id() : 0,
					'sent'     => $sent ? '1' : '0',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the page.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$templates = EmailTemplates::all();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only selection, nothing is changed.
		$template = isset( $_GET['template'] ) ? sanitize_key( wp_unslash( (string) $_GET['template'] ) ) : '';
		$product  = isset( $_GET['product'] ) ? wc_get_product( absint( $_GET['product'] ) ) : false;
		$sent     = isset( $_GET['sent'] ) ? sanitize_key( wp_unslash( (string) $_GET['sent'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $templates[ $template ] ) ) {
			$template = (string) array_key_first( $templates );
		}
		if ( ! $product instanceof \WC_Product ) {
			$product = $this->sample_product();
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Engine emails', 'wub-commerce-engine' ) . '</h1>';

		if ( '1' === $sent ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Test email sent to your account address.', 'wub-commerce-engine' ) . '</p></div>';
		} elseif ( '0' === $sent ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The test email could not be sent. Check the mail setup of your site.', 'wub-commerce-engine' ) . '</p></div>';
		}

		$message = $product instanceof \WC_Product ? EmailTemplates::message( $template, $product ) : null;
		if ( null === $message || ! $product instanceof \WC_Product ) {
			echo '<p>' . esc_html__( 'Add a published product to preview emails.', 'wub-commerce-engine' ) . '</p></div>';
			return;
		}

		echo '<p>' . esc_html__( 'Previews use a real product from your store and the same code that sends the live email.', 'wub-commerce-engine' ) . '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><p>';
		echo '<label>' . esc_html__( 'Email', 'wub-commerce-engine' ) . ' <select name="template">';
		foreach ( $templates as $id => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $id ), selected( $id, $template, false ), esc_html( $label ) );
		}
		echo '</select></label> <label>' . esc_html__( 'Product ID', 'wub-commerce-engine' ) . ' <input type="number" min="1" name="product" value="' . esc_attr( (string) $product->get_id() ) . '" class="small-text"></label> ';
		submit_button( __( 'Preview', 'wub-commerce-engine' ), 'secondary', '', false );
		echo '</p></form>';

		echo '<p><strong>' . esc_html__( 'Subject:', 'wub-commerce-engine' ) . '</strong> ' . esc_html( $message['subject'] ) . '</p>';
		// Sandboxed with no permissions: the email HTML cannot run script or navigate the admin.
		echo '<iframe title="' . esc_attr__( 'Email preview', 'wub-commerce-engine' ) . '" sandbox="" srcdoc="' . esc_attr( $message['html'] ) . '" style="width:100%;max-width:720px;height:560px;border:1px solid #c3c4c7;background:#fff"></iframe>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="template" value="' . esc_attr( $template ) . '"><input type="hidden" name="product" value="' . esc_attr( (string) $product->get_id() ) . '">';
		submit_button( __( 'Send a test to my email', 'wub-commerce-engine' ) );
		echo '</form></div>';
	}

	/**
	 * Most recent published product, used when none is chosen.
	 */
	private function sample_product(): ?\WC_Product {
		$ids     = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => 1,
				'return' => 'ids',
			)
		);
		$product = $ids ? wc_get_product( (int) $ids[0] ) : false;
		return $product instanceof \WC_Product ? $product : null;
	}
}
