<?php
/**
 * Product configurator and AR.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Configurator;

use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/** Offer optional text personalisation and a USDZ model preview on selected products. */
final class Configurator extends AbstractModule {

	/** Module ID. */
	public function id(): string {
		return 'configurator';
	}

	/** Module label. */
	public function label(): string {
		return __( 'Product configurator and AR', 'wub-commerce-engine' );
	}

	/** Module description. */
	public function description(): string {
		return __( 'Offer optional text personalisation and a USDZ model preview on selected products.', 'wub-commerce-engine' );
	}

	private const LABEL = '_wub_personalisation';
	private const MODEL = '_wub_usdz';

	/** Extend the native product form and checkout. */
	public function register(): void {
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render' ) );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'configure' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'summary' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'persist' ), 10, 3 );
	}

	/** Configure each product independently. */
	public function fields(): void {
		woocommerce_wp_text_input(
			array(
				'id'    => self::LABEL,
				'label' => __( 'Personalisation field label', 'wub-commerce-engine' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'    => self::MODEL,
				'type'  => 'url',
				'label' => __( 'AR model (HTTPS .usdz)', 'wub-commerce-engine' ),
			)
		);
	}

	/**
	 * WooCommerce has checked product permissions and the save nonce.
	 *
	 * @param \WC_Product $product Edited product.
	 */
	public function save( \WC_Product $product ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		foreach ( array( self::LABEL, self::MODEL ) as $key ) {
			if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
				continue;
			}
			$value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			if ( self::MODEL === $key ) {
				$value = preg_match( '~^https://.+\.usdz$~iD', $value ) ? esc_url_raw( $value, array( 'https' ) ) : '';
			}
			$product->update_meta_data( $key, $value );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/** Native AR Quick Look uses a single image inside the link. */
	public function render(): void {
		global $product;
		if ( ! $product instanceof \WC_Product || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return;
		}
		$model = $product->get_meta( self::MODEL );
		$label = $product->get_meta( self::LABEL );
		if ( $model ) {
			$title = __( 'View in your space', 'wub-commerce-engine' );
			printf( '<p><a rel="ar" href="%s" aria-label="%s">%s</a> %s</p>', esc_url( $model, array( 'https' ) ), esc_attr( $title ), wp_kses_post( $product->get_image( 'thumbnail', array( 'loading' => 'lazy' ) ) ), esc_html( $title ) );
		}
		if ( $label ) {
			printf( '<p><label>%s <input type="text" name="wub_personalisation" maxlength="80"></label></p>', esc_html( $label ) );
		}
	}

	/**
	 * WooCommerce includes these values in the line identity.
	 *
	 * @param array<string,mixed> $data Cart item data.
	 * @param int                 $id   Product ID.
	 * @return array<string,mixed>
	 */
	public function configure( array $data, int $id ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Optional input on the WooCommerce cart form.
		$text = isset( $_POST['wub_personalisation'] ) && is_string( $_POST['wub_personalisation'] ) ? sanitize_text_field( wp_unslash( $_POST['wub_personalisation'] ) ) : '';
		if ( '' !== $text ) {
			$product = wc_get_product( $id );
			if ( $product && $product->get_meta( self::LABEL ) ) {
				$data['wub_text'] = mb_substr( $text, 0, 80 );
			}
		}
		return $data;
	}

	/**
	 * Show the configured text in cart and checkout.
	 *
	 * @param array<int,mixed>    $rows Cart display rows.
	 * @param array<string,mixed> $item Cart line.
	 * @return array<int,mixed>
	 */
	public function summary( array $rows, array $item ): array {
		if ( isset( $item['wub_text'] ) ) {
			$rows[] = array(
				'key'   => __( 'Personalisation', 'wub-commerce-engine' ),
				'value' => esc_html( $item['wub_text'] ),
			);
		}
		return $rows;
	}

	/**
	 * Keep the personalisation on the purchased line.
	 *
	 * @param \WC_Order_Item_Product $line Order line.
	 * @param string                 $key  Cart key.
	 * @param array<string,mixed>    $item Cart line.
	 */
	public function persist( \WC_Order_Item_Product $line, string $key, array $item ): void {
		if ( isset( $item['wub_text'] ) ) {
			$line->add_meta_data( __( 'Personalisation', 'wub-commerce-engine' ), $item['wub_text'], true );
		}
	}
}
