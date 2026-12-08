<?php
/**
 * Checkout editor: field controls and custom fields for the WooCommerce Checkout block.
 *
 * Never replaces checkout. Core controls go through the same options and filters WooCommerce
 * reads, and custom fields use the Additional Checkout Fields API, so WooCommerce stores them
 * on the order, shows them in admin, emails and the Store API, and handles privacy for them.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\CheckoutEditor;

use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout editor module.
 */
final class CheckoutEditor extends AbstractModule {

	/**
	 * Configuration, lazily read.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $config = null;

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
		return __( 'Hide or require phone, company and address line 2, rename address fields, and add custom fields to the Checkout block.', 'wub-commerce-engine' );
	}

	/**
	 * Hook everything. No front-end assets: fields render through the Checkout block.
	 */
	public function register(): void {
		foreach ( CheckoutConfig::CONTROLS as $key ) {
			add_filter( 'pre_option_woocommerce_checkout_' . $key . '_field', fn() => $this->control( $key ) );
		}
		add_filter( 'woocommerce_default_address_fields', array( $this, 'address_labels' ) );
		add_filter( 'woocommerce_get_country_locale', array( $this, 'country_rules' ) );
		add_action( 'woocommerce_init', array( $this, 'register_fields' ) );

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
		$value = $this->config()[ $key ] ?? '';
		return is_string( $value ) && '' !== $value ? $value : false;
	}

	/**
	 * Apply label and placeholder overrides.
	 *
	 * @param array<string,array<string,mixed>> $fields Default address fields.
	 * @return array<string,array<string,mixed>>
	 */
	public function address_labels( $fields ): array {
		$fields = (array) $fields;
		foreach ( (array) ( $this->config()['labels'] ?? array() ) as $key => $text ) {
			if ( ! isset( $fields[ $key ] ) ) {
				continue;
			}
			if ( '' !== $text['label'] ) {
				$fields[ $key ]['label'] = $text['label'];
			}
			if ( '' !== $text['placeholder'] ) {
				$fields[ $key ]['placeholder'] = $text['placeholder'];
			}
		}
		return $fields;
	}

	/**
	 * Make the postcode optional for the chosen countries.
	 *
	 * @param array<string,array<string,mixed>> $locale Country locale rules.
	 * @return array<string,array<string,mixed>>
	 */
	public function country_rules( $locale ): array {
		$locale = (array) $locale;
		// The Checkout block reads labels from the locale, which overrides the default fields.
		foreach ( (array) ( $this->config()['labels'] ?? array() ) as $key => $text ) {
			foreach ( array_keys( $locale ) as $code ) {
				foreach ( array( 'label', 'placeholder' ) as $attr ) {
					if ( '' !== $text[ $attr ] ) {
						$locale[ $code ][ $key ][ $attr ] = $text[ $attr ];
					}
				}
			}
		}
		foreach ( (array) ( $this->config()['postcode_optional'] ?? array() ) as $code ) {
			$locale[ $code ]['postcode']['required'] = false;
		}
		return $locale;
	}

	/**
	 * Register the custom fields with WooCommerce.
	 */
	public function register_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		foreach ( (array) ( $this->config()['fields'] ?? array() ) as $field ) {
			$args = array(
				'id'       => $field['id'],
				'label'    => $field['label'],
				'location' => $field['location'],
				'type'     => $field['type'],
				'required' => $field['required'],
			);
			if ( 'select' === $field['type'] ) {
				$args['options'] = array_map(
					static fn( string $option ): array => array(
						'value' => $option,
						'label' => $option,
					),
					$field['options']
				);
			}
			try {
				woocommerce_register_additional_checkout_field( $args );
			} catch ( \Exception $e ) {
				// A bad field must never break checkout. The admin page reports registration problems.
				unset( $e );
			}
		}
	}
}
