<?php
/**
 * Admin screen: WooCommerce → Checkout Editor.
 *
 * A small wp.element app (no build step) on this screen only. It saves through the
 * wub-engine/v1/checkout-editor REST route, where everything is sanitised again.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\CheckoutEditor;

use Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout editor admin page.
 */
final class CheckoutEditorPage {

	private const SLUG   = 'wub-checkout-editor';
	private const HANDLE = 'wub-engine-checkout-editor';

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Constructor.
	 *
	 * @param CheckoutConfig $config Settings.
	 */
	public function __construct( private CheckoutConfig $config ) {}

	/**
	 * Hook the page.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the submenu under WooCommerce.
	 */
	public function add_page(): void {
		$hook       = add_submenu_page(
			'woocommerce',
			__( 'Checkout Editor', 'wub-commerce-engine' ),
			__( 'Checkout Editor', 'wub-commerce-engine' ),
			'manage_woocommerce',
			self::SLUG,
			array( $this, 'render' )
		);
		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Load the editor app on this screen only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue( $hook ): void {
		if ( '' === $this->hook || $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style( self::HANDLE, WUB_ENGINE_URL . 'assets/checkout-editor/editor.css', array( 'wp-components' ), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/checkout-editor/editor.js',
			array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ),
			WUB_ENGINE_VERSION,
			true
		);
		wp_set_script_translations( self::HANDLE, 'wub-commerce-engine' );
		wp_add_inline_script( self::HANDLE, 'window.wubCheckoutEditor = ' . wp_json_encode( $this->boot_data() ) . ';', 'before' );
	}

	/**
	 * Render the mount point.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		echo '<div class="wrap wub-ce-wrap"><h1>' . esc_html__( 'Checkout Editor', 'wub-commerce-engine' ) . '</h1>';
		echo '<div id="wub-checkout-editor"><p>' . esc_html__( 'Loading…', 'wub-commerce-engine' ) . '</p></div>';
		echo '<noscript><p>' . esc_html__( 'The checkout editor needs JavaScript.', 'wub-commerce-engine' ) . '</p></noscript></div>';
	}

	/**
	 * Everything the app needs on first paint.
	 *
	 * @return array<string,mixed>
	 */
	private function boot_data(): array {
		return array(
			'config'      => $this->config->get(),
			'defaults'    => $this->config->defaults(),
			'core'        => $this->core_fields(),
			'countries'   => function_exists( 'WC' ) ? WC()->countries->get_countries() : array(),
			'shipping'    => $this->shipping_methods(),
			'payments'    => $this->gateways(),
			'currency'    => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES ) : '',
			'limits'      => array(
				'fields' => CheckoutConfig::MAX_FIELDS,
				'rules'  => CheckoutConfig::MAX_COUNTRY_RULES,
			),
			'notices'     => $this->notices(),
			'checkoutUrl' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '',
			'settingsUrl' => admin_url( 'admin.php?page=wc-settings&tab=account' ),
			'modulesUrl'  => admin_url( 'admin.php?page=wub-engine-modules' ),
			'termsPage'   => function_exists( 'wc_terms_and_conditions_page_id' ) && wc_terms_and_conditions_page_id() > 0,
			'privacyPage' => '' !== get_privacy_policy_url(),
			'pagesUrl'    => admin_url( 'admin.php?page=wc-settings&tab=advanced' ),
			'contact'     => CheckoutConfig::CONTACT,
			'ruleFields'  => CheckoutConfig::country_rule_fields(),
			'baseCountry' => function_exists( 'WC' ) ? (string) WC()->countries->get_base_country() : '',
			'sellCount'   => function_exists( 'WC' ) ? count( array_merge( (array) WC()->countries->get_allowed_countries(), (array) WC()->countries->get_shipping_countries() ) ) : 0,
			'accounts'    => 'yes' === get_option( 'woocommerce_enable_signup_and_login_from_checkout' ) || 'yes' !== get_option( 'woocommerce_enable_guest_checkout', 'yes' ),
		);
	}

	/**
	 * Core address fields with their stock labels, for the editor list and preview.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function core_fields(): array {
		// Stock wording: skip our own override filter while reading.
		CheckoutEditor::$bypass = true;
		$defaults               = function_exists( 'WC' ) ? (array) WC()->countries->get_default_address_fields() : array();
		CheckoutEditor::$bypass = false;
		$out                    = array();
		foreach ( CheckoutConfig::CORE as $key => $allowed ) {
			$out[ $key ] = array(
				'label'    => isset( $defaults[ $key ]['label'] ) ? wp_strip_all_tags( (string) $defaults[ $key ]['label'] ) : ucwords( str_replace( '_', ' ', $key ) ),
				'required' => ! empty( $defaults[ $key ]['required'] ),
				'allowed'  => $allowed,
			);
		}
		$out['phone']['label']    = __( 'Phone', 'wub-commerce-engine' );
		$out['email']['label']    = __( 'Email address', 'wub-commerce-engine' );
		$out['email']['required'] = true;
		return $out;
	}

	/**
	 * Shipping method types (flat_rate, local_pickup, …).
	 *
	 * @return array<string,string>
	 */
	private function shipping_methods(): array {
		$out = array();
		if ( function_exists( 'WC' ) ) {
			foreach ( (array) WC()->shipping()->get_shipping_methods() as $id => $method ) {
				$out[ (string) $id ] = wp_strip_all_tags( (string) $method->method_title );
			}
		}
		$out['pickup_location'] = $out['pickup_location'] ?? __( 'Local pickup', 'wub-commerce-engine' );
		// Legacy and block local pickup share a title; show the id so they can be told apart.
		$counts = array_count_values( $out );
		foreach ( $out as $id => $title ) {
			if ( $counts[ $title ] > 1 ) {
				$out[ $id ] = $title . ' (' . $id . ')';
			}
		}
		return $out;
	}

	/**
	 * Enabled payment gateways.
	 *
	 * @return array<string,string>
	 */
	private function gateways(): array {
		$out = array();
		if ( function_exists( 'WC' ) ) {
			foreach ( (array) WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
				if ( 'yes' === ( $gateway->enabled ?? 'no' ) ) {
					$out[ (string) $id ] = wp_strip_all_tags( (string) $gateway->get_title() );
				}
			}
		}
		return $out;
	}

	/**
	 * Compatibility warnings: classic checkout page and plugins not declared Checkout-block compatible.
	 *
	 * @return array<int,array{type:string,text:string}>
	 */
	private function notices(): array {
		$notices = array();

		if ( class_exists( CartCheckoutUtils::class ) && ! CartCheckoutUtils::is_checkout_block_default() ) {
			$notices[] = array(
				'type' => 'warning',
				'text' => __( 'Your checkout page uses the classic shortcode. Labels, visibility, order, order notes and terms still apply; custom fields and conditions need the Checkout block.', 'wub-commerce-engine' ),
			);
		}

		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			$notices[] = array(
				'type' => 'error',
				'text' => __( 'This WooCommerce version has no Additional Checkout Fields API. Custom fields are disabled until WooCommerce is updated.', 'wub-commerce-engine' ),
			);
		}

		$incompatible = $this->incompatible_plugins();
		if ( $incompatible ) {
			$notices[] = array(
				'type' => 'warning',
				/* translators: %s: comma-separated plugin names. */
				'text' => sprintf( __( 'Not declared compatible with the Checkout block: %s. Test checkout with these active, or switch the checkout page to the classic shortcode.', 'wub-commerce-engine' ), implode( ', ', $incompatible ) ),
			);
		}

		return $notices;
	}

	/**
	 * Active plugins that declare themselves incompatible with cart and checkout blocks.
	 *
	 * @return array<int,string>
	 */
	private function incompatible_plugins(): array {
		if ( ! function_exists( 'wc_get_container' ) || ! class_exists( \Automattic\WooCommerce\Internal\Features\FeaturesController::class ) ) {
			return array();
		}
		try {
			$controller = wc_get_container()->get( \Automattic\WooCommerce\Internal\Features\FeaturesController::class );
			$plugins    = (array) ( $controller->get_compatible_plugins_for_feature( 'cart_checkout_blocks', true )['incompatible'] ?? array() );
		} catch ( \Throwable $e ) {
			return array();
		}
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$names = array();
		foreach ( $plugins as $file ) {
			$path    = WP_PLUGIN_DIR . '/' . $file;
			$data    = is_readable( $path ) ? get_plugin_data( $path, false, false ) : array();
			$names[] = (string) ( $data['Name'] ?? $file );
		}
		return $names;
	}
}
