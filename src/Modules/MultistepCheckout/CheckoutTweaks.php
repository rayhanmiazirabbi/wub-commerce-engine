<?php
/**
 * Server-side checkout polish for the Checkout block.
 *
 * Only filters and labels. Gateways, validation and order creation are untouched, and no store
 * option is written: every change here is a read-time filter.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\MultistepCheckout;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout block tweaks.
 */
final class CheckoutTweaks {

	private const EASYWOOPAY = 'easywoopay';

	/**
	 * Hook everything.
	 */
	public function register(): void {
		add_filter( 'woocommerce_countries_allowed_countries', array( $this, 'countries' ), 20 );
		add_filter( 'woocommerce_countries_shipping_countries', array( $this, 'countries' ), 20 );
		add_filter( 'default_option_woocommerce_checkout_phone_field', array( $this, 'phone_required' ), 20 );
		add_action( 'woocommerce_init', array( $this, 'register_area_field' ) );
		add_filter( 'woocommerce_gateway_title', array( $this, 'gateway_title' ), 20, 2 );
		add_filter( 'woocommerce_gateway_description', array( $this, 'gateway_description' ), 20, 2 );
		add_filter( 'option_woocommerce_easywoopay_settings', array( $this, 'easywoopay_block_labels' ) );
		add_filter( 'render_block_woocommerce/checkout-terms-block', array( $this, 'link_terms' ) );
		add_filter( 'render_block_woocommerce/checkout-actions-block', array( $this, 'trust_line' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'hide_vat' ), 20 );
	}

	/**
	 * Limit the country list to the store's base country when that country is Bangladesh and the
	 * store sells everywhere. Read-time filter only. Return an empty array from
	 * `wub_engine_checkout_countries` to keep the full list.
	 *
	 * @param mixed $countries Country code => name map.
	 * @return mixed
	 */
	public function countries( $countries ) {
		// @phpstan-ignore booleanNot.alwaysFalse (WC()->countries stays null until WooCommerce init runs.)
		if ( ! is_array( $countries ) || ( is_admin() && ! wp_doing_ajax() ) || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return $countries;
		}
		if ( 'BD' !== WC()->countries->get_base_country() || 'all' !== get_option( 'woocommerce_allowed_countries', 'all' ) ) {
			return $countries;
		}
		$codes = (array) apply_filters( 'wub_engine_checkout_countries', array( 'BD' ) );
		$keep  = array_intersect_key( $countries, array_flip( array_map( 'strval', $codes ) ) );
		return $keep ? $keep : $countries;
	}

	/**
	 * Phone is required unless the Checkout editor or the merchant saved a choice. Runs only when
	 * the option has no stored value, so it cannot recurse into get_option().
	 *
	 * @param mixed $default_value Default passed by the caller.
	 * @return mixed
	 */
	public function phone_required( $default_value ) {
		if ( 'hidden' === $default_value || 'optional' === $default_value || 'required' === $default_value ) {
			return $default_value;
		}
		return (string) apply_filters( 'wub_engine_checkout_phone_requirement', 'required' );
	}

	/**
	 * Optional "Area / Thana" address field, stored by WooCommerce on the order. Disable with
	 * `add_filter( 'wub_engine_checkout_area_field', '__return_false' )`.
	 */
	public function register_area_field(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) || ! apply_filters( 'wub_engine_checkout_area_field', true ) ) {
			return;
		}
		try {
			woocommerce_register_additional_checkout_field(
				array(
					'id'       => 'wub/area',
					'label'    => __( 'Area / Thana', 'wub-commerce-engine' ),
					'location' => 'address',
					'type'     => 'text',
					'required' => (bool) apply_filters( 'wub_engine_checkout_area_required', false ),
				)
			);
		} catch ( \Exception $e ) {
			// Already registered by the Checkout editor, or unsupported: never break checkout.
			unset( $e );
		}
	}

	/**
	 * Label overrides for gateways whose stock title is unclear. Label only.
	 *
	 * @return array<string,array{title:string,description:string,default_title:string}>
	 */
	private function gateway_labels(): array {
		$labels = array(
			self::EASYWOOPAY => array(
				'default_title' => 'EasyWooPay Payment',
				'title'         => __( 'Mobile payment (manual verification)', 'wub-commerce-engine' ),
				'description'   => __( 'After you place the order, choose a payment method and submit your transaction details. Your order is processed once the payment is verified.', 'wub-commerce-engine' ),
			),
		);
		return (array) apply_filters( 'wub_engine_checkout_gateway_labels', $labels );
	}

	/**
	 * Clearer title, only while the merchant still uses the plugin's default title.
	 *
	 * @param mixed  $title Title.
	 * @param string $id    Gateway id.
	 * @return mixed
	 */
	public function gateway_title( $title, $id = '' ) {
		// Translations cannot load before init; other plugins may read gateway settings earlier.
		if ( ! did_action( 'init' ) ) {
			return $title;
		}
		$labels = $this->gateway_labels();
		if ( isset( $labels[ $id ] ) && ( '' === $title || $title === $labels[ $id ]['default_title'] ) ) {
			return $labels[ $id ]['title'];
		}
		return $title;
	}

	/**
	 * Clearer description when the merchant has not written one.
	 *
	 * @param mixed  $description Description.
	 * @param string $id          Gateway id.
	 * @return mixed
	 */
	public function gateway_description( $description, $id = '' ) {
		if ( ! did_action( 'init' ) ) {
			return $description;
		}
		$labels = $this->gateway_labels();
		if ( isset( $labels[ $id ] ) && '' === trim( (string) $description ) ) {
			return $labels[ $id ]['description'];
		}
		return $description;
	}

	/**
	 * The Checkout block reads the gateway's saved settings directly, so mirror the label there.
	 * The option in the database is not changed.
	 *
	 * @param mixed $settings Gateway settings.
	 * @return mixed
	 */
	public function easywoopay_block_labels( $settings ) {
		if ( ! is_array( $settings ) || is_admin() ) {
			return $settings;
		}
		$settings['title']       = $this->gateway_title( $settings['title'] ?? '', self::EASYWOOPAY );
		$settings['description'] = $this->gateway_description( $settings['description'] ?? '', self::EASYWOOPAY );
		return $settings;
	}

	/**
	 * Turn plain "Terms and Conditions" / "Privacy Policy" text into links to the pages set in
	 * WooCommerce and WordPress settings. Skipped when the markup already has links.
	 *
	 * @param mixed $content Block HTML.
	 * @return mixed
	 */
	public function link_terms( $content ) {
		if ( ! is_string( $content ) || str_contains( $content, '<a ' ) ) {
			return $content;
		}
		$terms_id = function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;
		$terms    = $terms_id ? get_permalink( $terms_id ) : false;
		$privacy  = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
		$link     = static fn( string $url, string $text ): string => sprintf(
			'<a href="%s" target="_blank" rel="noopener">%s</a>',
			esc_url( $url ),
			esc_html( $text )
		);
		if ( $terms ) {
			$content = str_replace( 'Terms and Conditions', $link( $terms, __( 'Terms and Conditions', 'woocommerce' ) ), $content ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Reuses WooCommerce's own translation of its link label.
		}
		if ( '' !== $privacy ) {
			$content = str_replace( 'Privacy Policy', $link( $privacy, __( 'Privacy Policy', 'woocommerce' ) ), $content ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Reuses WooCommerce's own translation of its link label.
		}
		return $content;
	}

	/**
	 * One factual line under the place-order button, only when the page really is served over HTTPS.
	 *
	 * @param mixed $content Block HTML.
	 * @return mixed
	 */
	public function trust_line( $content ) {
		if ( ! is_string( $content ) || ! is_ssl() ) {
			return $content;
		}
		return $content . '<p class="wub-checkout-trust">' . esc_html__( 'This checkout page uses an encrypted (HTTPS) connection.', 'wub-commerce-engine' ) . '</p>';
	}

	/**
	 * Hide the VAT invoice fields on Bangladesh stores unless `wub_engine_checkout_show_vat` returns true.
	 */
	public function hide_vat(): void {
		// @phpstan-ignore booleanNot.alwaysFalse (WC()->countries stays null until WooCommerce init runs.)
		if ( ! function_exists( 'WC' ) || ! WC()->countries || ! wp_style_is( 'wub-engine-multistep-checkout', 'enqueued' ) ) {
			return;
		}
		$show = 'BD' !== WC()->countries->get_base_country();
		if ( apply_filters( 'wub_engine_checkout_show_vat', $show ) ) {
			return;
		}
		wp_add_inline_style(
			'wub-engine-multistep-checkout',
			':is(.wc-block-components-checkbox,.wc-block-components-text-input):has([id*="woomushak"]){display:none!important}'
		);
	}
}
