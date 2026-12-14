<?php
/**
 * Checkout editor: field controls and custom fields for the WooCommerce Checkout block.
 *
 * Never replaces checkout. Core controls go through the same options and locale filters
 * WooCommerce reads, and custom fields use the Additional Checkout Fields API, so WooCommerce
 * stores them on the order (HPOS-safe), shows them in admin, emails, My Account and the Store
 * API, and handles privacy export and erasure for them.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\CheckoutEditor;

use Automattic\WooCommerce\Blocks\Assets\AssetDataRegistry;
use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;
use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout editor module.
 */
final class CheckoutEditor extends AbstractModule {

	/** Stand-in that lets an order without email pass WooCommerce validation. Never kept or mailed. */
	public const PLACEHOLDER_EMAIL = 'no-email@checkout.invalid';

	/**
	 * Configuration, lazily read.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $config = null;

	/**
	 * Skip the default address field override (the admin screen reads stock labels).
	 *
	 * @var bool
	 */
	public static bool $bypass = false;

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'checkout-editor';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Checkout editor', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Reorder, rename, hide or require checkout fields, set per-country rules, and add custom fields with validation and conditions to the Checkout block.', 'wub-commerce-engine' );
	}

	/**
	 * Hook everything. Fields render through the Checkout block; the only front-end output is one
	 * inline style line on checkout while the country field is hidden.
	 */
	public function register(): void {
		foreach ( CheckoutConfig::CONTROLS as $key ) {
			add_filter( 'pre_option_woocommerce_checkout_' . $key . '_field', fn() => $this->control( $key ) );
		}
		add_filter( 'woocommerce_default_address_fields', array( $this, 'default_fields' ), 20 );
		add_filter( 'woocommerce_get_country_locale', array( $this, 'country_locale' ), 20 );
		add_action( 'woocommerce_init', array( $this, 'register_fields' ) );

		// Before WooCommerce (priority 10) registers the same setting, which it then skips.
		add_action( 'woocommerce_blocks_checkout_enqueue_data', array( $this, 'block_default_fields' ), 5 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'fill_missing' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'clear_placeholder_email' ), 1 );
		add_filter( 'woocommerce_billing_fields', array( $this, 'classic_billing_fields' ), 20 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'classic_posted_data' ), 20 );
		add_action( 'woocommerce_store_api_cart_update_customer_from_request', array( $this, 'customer_country' ), 20 );
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( $this, 'customer_country' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'hide_country_style' ), 20 );

		add_filter( 'render_block_woocommerce/checkout-order-note-block', array( $this, 'order_notes_block' ) );
		add_filter( 'woocommerce_enable_order_notes_field', array( $this, 'order_notes_classic' ), 20 );
		// After CheckoutTweaks::link_terms() (priority 10): its plain-text replace must not touch our attribute.
		add_filter( 'render_block_woocommerce/checkout-terms-block', array( $this, 'terms_block' ), 20 );
		add_filter( 'woocommerce_get_terms_and_conditions_checkbox_text', array( $this, 'terms_classic' ), 20 );

		( new CheckoutEditorRest( new CheckoutConfig() ) )->register();
		if ( is_admin() ) {
			( new CheckoutEditorPage( new CheckoutConfig() ) )->register();
		}
	}

	/**
	 * Saved configuration.
	 *
	 * @return array<string,mixed>
	 */
	private function config(): array {
		return $this->config ??= ( new CheckoutConfig() )->get();
	}

	/**
	 * Value for a WooCommerce hidden / optional / required option, or false to use the saved one.
	 *
	 * @param string $key Control key.
	 * @return string|false
	 */
	private function control( string $key ) {
		$value = $this->config()['core'][ $key ]['visibility'] ?? '';
		return is_string( $value ) && '' !== $value ? $value : false;
	}

	/**
	 * Apply core field settings to the default address fields.
	 *
	 * @param mixed $fields Default address fields.
	 * @return mixed
	 */
	public function default_fields( $fields ) {
		return is_array( $fields ) && ! self::$bypass ? CheckoutRules::apply_defaults( $fields, $this->config() ) : $fields;
	}

	/**
	 * Apply core field settings and country rules to every country the store sells or ships to.
	 *
	 * @param mixed $locale Country locale rules.
	 * @return mixed
	 */
	public function country_locale( $locale ) {
		if ( ! is_array( $locale ) ) {
			return $locale;
		}
		$countries = array();
		if ( function_exists( 'WC' ) ) {
			$countries = array_keys( array_merge( (array) WC()->countries->get_allowed_countries(), (array) WC()->countries->get_shipping_countries() ) );
		}
		return CheckoutRules::apply_locale( $locale, $this->config(), array_map( 'strval', $countries ), self::optional_format() );
	}

	/**
	 * Translated "(optional)" label format, matching WooCommerce's wording.
	 */
	private static function optional_format(): string {
		/* translators: %s: field label. */
		return __( '%s (optional)', 'wub-commerce-engine' );
	}

	/**
	 * Register the Checkout block's `defaultFields` setting with core field settings applied.
	 * WooCommerce registers it at priority 10 and skips keys that already exist. This is the
	 * only way to change email and country, which the block does not read from the locale.
	 */
	public function block_default_fields(): void {
		$overrides = CheckoutRules::overrides( $this->config() );
		if ( ! $overrides || ! class_exists( Package::class ) ) {
			return;
		}
		try {
			$container = Package::container();
			$fields    = $container->get( CheckoutFields::class );
			$registry  = $container->get( AssetDataRegistry::class );
			if ( $registry->exists( 'defaultFields' ) ) {
				return;
			}
			$defaults = array_merge( $fields->get_core_fields(), $fields->get_additional_fields() );
			$registry->add( 'defaultFields', CheckoutRules::block_default_fields( $defaults, $this->config(), self::optional_format() ) );
		} catch ( \Throwable $e ) {
			// WooCommerce internals changed: fall back to stock fields rather than break checkout.
			unset( $e );
		}
	}

	/**
	 * Whether the country field is hidden (store country used).
	 */
	private function country_hidden(): bool {
		return 'hidden' === ( $this->config()['core']['country']['visibility'] ?? '' ) && function_exists( 'WC' );
	}

	/**
	 * Keep the cart customer on the store country while the field is hidden, so shipping rates
	 * and taxes shown at checkout match the order.
	 *
	 * @param mixed $customer Cart customer (WC_Customer).
	 */
	public function customer_country( $customer ): void {
		if ( ! $customer instanceof \WC_Customer || ! $this->country_hidden() ) {
			return;
		}
		$base = (string) WC()->countries->get_base_country();
		$customer->set_billing_country( $base );
		$customer->set_shipping_country( $base );
	}

	/**
	 * The Checkout block always renders the country select, even when the field is marked
	 * hidden, so hide it visually on the checkout page. The value stays the store country.
	 */
	public function hide_country_style(): void {
		if ( ! $this->country_hidden() || ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		wp_register_style( 'wub-engine-checkout-editor', false, array(), WUB_ENGINE_VERSION );
		wp_enqueue_style( 'wub-engine-checkout-editor' );
		wp_add_inline_style( 'wub-engine-checkout-editor', '.wc-block-checkout .wc-block-components-address-form__country{display:none!important}' );
	}

	/**
	 * Whether email can be left out at checkout.
	 */
	private function email_optional(): bool {
		return in_array( $this->config()['core']['email']['visibility'] ?? '', array( 'hidden', 'optional' ), true );
	}

	/**
	 * Fill fields the shopper could not or did not fill, before WooCommerce validates the order:
	 * the store country when the country field is hidden, and a reserved placeholder email when
	 * email is hidden or optional (WooCommerce always requires one). The placeholder uses the
	 * reserved .invalid domain and is removed again once the order passes validation.
	 *
	 * @param mixed            $order   Draft order (WC_Order).
	 * @param \WP_REST_Request $request Checkout request.
	 */
	public function fill_missing( $order, $request = null ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$changed = false;

		if ( $this->country_hidden() ) {
			// The shopper cannot choose, so always the store country, whatever the browser sent.
			$base = (string) WC()->countries->get_base_country();
			if ( $base !== $order->get_billing_country() ) {
				$order->set_billing_country( $base );
				$changed = true;
			}
			if ( $order->needs_shipping_address() && $base !== $order->get_shipping_country() ) {
				$order->set_shipping_country( $base );
				$changed = true;
			}
		}

		if ( $this->email_optional() && '' === trim( (string) $order->get_billing_email() ) ) {
			$user  = $order->get_customer_id() ? get_userdata( $order->get_customer_id() ) : false;
			$wants = $request instanceof \WP_REST_Request && filter_var( $request['create_account'] ?? false, FILTER_VALIDATE_BOOLEAN );
			if ( $user && is_email( $user->user_email ) ) {
				// Signed-in shoppers have a real address on their account.
				$order->set_billing_email( $user->user_email );
				$changed = true;
			} elseif ( ! $wants ) {
				// No placeholder when an account is being created: WooCommerce's "email required" error is right then.
				$order->set_billing_email( self::PLACEHOLDER_EMAIL );
				$changed = true;
			}
		}

		if ( $changed ) {
			$order->save();
		}
	}

	/**
	 * Remove the placeholder email after validation, so no email is ever sent to it and the
	 * order shows no email address.
	 *
	 * @param mixed $order Order (WC_Order).
	 */
	public function clear_placeholder_email( $order ): void {
		if ( ! $order instanceof \WC_Order || self::PLACEHOLDER_EMAIL !== $order->get_billing_email() ) {
			return;
		}
		$order->set_billing_email( '' );
		$order->save();
		if ( function_exists( 'WC' ) && self::PLACEHOLDER_EMAIL === WC()->customer->get_billing_email() ) {
			WC()->customer->set_billing_email( '' );
			WC()->customer->save();
		}
	}

	/**
	 * Classic checkout: email visibility and wording.
	 *
	 * @param mixed $fields Billing fields.
	 * @return mixed
	 */
	public function classic_billing_fields( $fields ) {
		$email = $this->config()['core']['email'] ?? array();
		if ( ! is_array( $fields ) || ! isset( $fields['billing_email'] ) ) {
			return $fields;
		}
		if ( 'hidden' === ( $email['visibility'] ?? '' ) ) {
			unset( $fields['billing_email'] );
			return $fields;
		}
		if ( '' !== ( $email['visibility'] ?? '' ) ) {
			$fields['billing_email']['required'] = 'required' === $email['visibility'];
		}
		foreach ( array( 'label', 'placeholder' ) as $attr ) {
			if ( '' !== ( $email[ $attr ] ?? '' ) ) {
				$fields['billing_email'][ $attr ] = $email[ $attr ];
			}
		}
		return $fields;
	}

	/**
	 * Classic checkout: use the store country when the country field is hidden.
	 *
	 * @param mixed $data Posted checkout data.
	 * @return mixed
	 */
	public function classic_posted_data( $data ) {
		if ( ! is_array( $data ) || ! $this->country_hidden() ) {
			return $data;
		}
		foreach ( array( 'billing_country', 'shipping_country' ) as $key ) {
			$data[ $key ] = (string) WC()->countries->get_base_country();
		}
		return $data;
	}

	/**
	 * Register the custom fields with WooCommerce.
	 */
	public function register_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;

		foreach ( (array) ( $this->config()['fields'] ?? array() ) as $field ) {
			$args = CheckoutRules::field_args( $field, $decimals );
			if ( 'text' === $field['type'] && ( '' !== $field['pattern'] || null !== $field['min_length'] || null !== $field['max_length'] ) ) {
				$args['validate_callback'] = static fn( $value ) => self::validate_text( $value, $field );
			}
			try {
				woocommerce_register_additional_checkout_field( $args );
			} catch ( \Throwable $e ) {
				// A bad field must never break checkout. The admin page reports registration problems.
				unset( $e );
			}
		}
	}

	/**
	 * Server-side text validation. Messages name the field so the error summary makes sense.
	 *
	 * @param mixed               $value Submitted value.
	 * @param array<string,mixed> $field Sanitised field.
	 * @return true|\WP_Error
	 */
	private static function validate_text( $value, array $field ) {
		$error = CheckoutRules::text_error( $value, $field );
		if ( null === $error ) {
			return true;
		}
		if ( '' !== $field['error_message'] ) {
			$message = $field['error_message'];
		} elseif ( 'min' === $error ) {
			/* translators: 1: field label, 2: minimum number of characters. */
			$message = sprintf( __( '%1$s must be at least %2$d characters.', 'wub-commerce-engine' ), $field['label'], (int) $field['min_length'] );
		} elseif ( 'max' === $error ) {
			/* translators: 1: field label, 2: maximum number of characters. */
			$message = sprintf( __( '%1$s must be %2$d characters or fewer.', 'wub-commerce-engine' ), $field['label'], (int) $field['max_length'] );
		} else {
			/* translators: %s: field label. */
			$message = sprintf( __( '%s is not in the expected format.', 'wub-commerce-engine' ), $field['label'] );
		}
		return new \WP_Error( 'wub_engine_invalid_field', $message );
	}

	/**
	 * Remove the order notes block when notes are switched off.
	 *
	 * @param mixed $content Block HTML.
	 * @return mixed
	 */
	public function order_notes_block( $content ) {
		return 'hidden' === $this->config()['order_notes'] ? '' : $content;
	}

	/**
	 * Classic checkout: order notes on or off.
	 *
	 * @param mixed $enabled Current state.
	 * @return mixed
	 */
	public function order_notes_classic( $enabled ) {
		return match ( $this->config()['order_notes'] ) {
			'hidden' => false,
			'shown'  => true,
			default  => $enabled,
		};
	}

	/**
	 * Terms text and checkbox on the Checkout block. The block reads its attributes from the
	 * data attributes of its saved wrapper.
	 *
	 * @param mixed $content Block HTML.
	 * @return mixed
	 */
	public function terms_block( $content ) {
		$terms = $this->config()['terms'];
		if ( ! is_string( $content ) || ( '' === $terms['text'] && '' === $terms['checkbox'] ) || ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return $content;
		}
		$html = new \WP_HTML_Tag_Processor( $content );
		if ( ! $html->next_tag() ) {
			return $content;
		}
		if ( '' !== $terms['text'] ) {
			$html->set_attribute( 'data-text', self::terms_text( $terms['text'] ) );
		}
		if ( '' !== $terms['checkbox'] ) {
			$html->set_attribute( 'data-checkbox', 'yes' === $terms['checkbox'] ? 'true' : 'false' );
		}
		return $html->get_updated_html();
	}

	/**
	 * Classic checkout terms checkbox text.
	 *
	 * @param mixed $text Current text.
	 * @return mixed
	 */
	public function terms_classic( $text ) {
		$custom = $this->config()['terms']['text'];
		return '' === $custom ? $text : self::terms_text( $custom );
	}

	/**
	 * Terms text with [terms] and [privacy] replaced by links to the pages set in WooCommerce
	 * and WordPress settings.
	 *
	 * @param string $text Sanitised text.
	 */
	public static function terms_text( string $text ): string {
		$link = static fn( string $url, string $label ): string => '' === $url ? esc_html( $label ) : sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $url ), esc_html( $label ) );

		if ( str_contains( $text, '[terms]' ) ) {
			$terms_id = function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;
			$url      = $terms_id ? (string) get_permalink( $terms_id ) : '';
			$text     = str_replace( '[terms]', $link( $url, __( 'Terms and Conditions', 'wub-commerce-engine' ) ), $text );
		}
		if ( str_contains( $text, '[privacy]' ) ) {
			$url  = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';
			$text = str_replace( '[privacy]', $link( $url, __( 'Privacy Policy', 'wub-commerce-engine' ) ), $text );
		}
		return $text;
	}
}
