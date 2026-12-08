<?php
/**
 * Checkout editor configuration: storage, defaults and sanitising.
 *
 * One non-autoloaded option. Everything read from it has passed through sanitize(), and the
 * module only applies it while enabled, so switching the module off restores stock checkout.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\CheckoutEditor;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout editor settings.
 */
final class CheckoutConfig {

	public const OPTION = 'wub_engine_checkout_editor';

	public const MAX_FIELDS = 10;

	/** Core controls WooCommerce stores as hidden / optional / required. */
	public const CONTROLS = array( 'phone', 'company', 'address_2' );

	/** Address fields whose label and placeholder can be changed. */
	public const LABELLED = array( 'company', 'address_1', 'address_2', 'city', 'state', 'postcode' );

	public const TYPES     = array( 'text', 'select', 'checkbox' );
	public const LOCATIONS = array( 'contact', 'address', 'order' );

	/**
	 * Saved, sanitised configuration.
	 *
	 * @return array<string,mixed>
	 */
	public function get(): array {
		$raw = get_option( self::OPTION, array() );
		return $this->sanitize( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Save a configuration.
	 *
	 * @param array<string,mixed> $config Raw configuration.
	 */
	public function save( array $config ): void {
		update_option( self::OPTION, $this->sanitize( $config ), false );
	}

	/**
	 * The phone-first preset for cash-on-delivery markets: phone required, company and
	 * apartment line hidden. Other saved settings are kept.
	 *
	 * @return array<string,mixed>
	 */
	public function phone_first(): array {
		return array_merge(
			$this->get(),
			array(
				'phone'     => 'required',
				'company'   => 'hidden',
				'address_2' => 'hidden',
			)
		);
	}

	/**
	 * Clean a configuration. Unknown keys and invalid values are dropped.
	 *
	 * @param array<string,mixed> $raw Raw configuration.
	 * @return array<string,mixed>
	 */
	public function sanitize( array $raw ): array {
		$clean = array();

		foreach ( self::CONTROLS as $key ) {
			$value = isset( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
			if ( in_array( $value, array( 'hidden', 'optional', 'required' ), true ) ) {
				$clean[ $key ] = $value;
			}
		}

		$labels = array();
		foreach ( self::LABELLED as $key ) {
			$label       = isset( $raw['labels'][ $key ]['label'] ) ? sanitize_text_field( (string) $raw['labels'][ $key ]['label'] ) : '';
			$placeholder = isset( $raw['labels'][ $key ]['placeholder'] ) ? sanitize_text_field( (string) $raw['labels'][ $key ]['placeholder'] ) : '';
			if ( '' !== $label || '' !== $placeholder ) {
				$labels[ $key ] = array(
					'label'       => $label,
					'placeholder' => $placeholder,
				);
			}
		}
		$clean['labels'] = $labels;

		$countries = array();
		$list      = $raw['postcode_optional'] ?? array();
		if ( is_string( $list ) ) {
			$list = preg_split( '/[\s,]+/', $list );
			$list = false === $list ? array() : $list;
		}
		foreach ( (array) $list as $code ) {
			$code = strtoupper( sanitize_text_field( (string) $code ) );
			if ( 1 === preg_match( '/^[A-Z]{2}$/', $code ) ) {
				$countries[ $code ] = $code;
			}
		}
		$clean['postcode_optional'] = array_values( $countries );

		$fields = array();
		$seen   = array();
		foreach ( (array) ( $raw['fields'] ?? array() ) as $field ) {
			$field = $this->sanitize_field( is_array( $field ) ? $field : array() );
			if ( $field && ! isset( $seen[ $field['id'] ] ) && count( $fields ) < self::MAX_FIELDS ) {
				$seen[ $field['id'] ] = true;
				$fields[]             = $field;
			}
		}
		$clean['fields'] = $fields;

		return $clean;
	}

	/**
	 * Clean one custom field. Returns an empty array when it is unusable.
	 *
	 * @param array<string,mixed> $field Raw field.
	 * @return array<string,mixed>
	 */
	private function sanitize_field( array $field ): array {
		$slug  = sanitize_key( (string) ( $field['slug'] ?? '' ) );
		$label = sanitize_text_field( (string) ( $field['label'] ?? '' ) );
		$type  = (string) ( $field['type'] ?? 'text' );
		$where = (string) ( $field['location'] ?? 'order' );
		if ( '' === $slug || '' === $label || ! in_array( $type, self::TYPES, true ) || ! in_array( $where, self::LOCATIONS, true ) ) {
			return array();
		}

		$options = array();
		if ( 'select' === $type ) {
			$parts = is_array( $field['options'] ?? null ) ? $field['options'] : explode( ',', (string) ( $field['options'] ?? '' ) );
			foreach ( $parts as $part ) {
				$part = sanitize_text_field( (string) $part );
				if ( '' !== $part ) {
					$options[ $part ] = $part;
				}
			}
			if ( ! $options ) {
				return array();
			}
		}

		return array(
			'slug'     => $slug,
			'id'       => 'wub/' . $slug,
			'label'    => $label,
			'type'     => $type,
			'location' => $where,
			'required' => ! empty( $field['required'] ),
			'options'  => array_values( $options ),
		);
	}
}
