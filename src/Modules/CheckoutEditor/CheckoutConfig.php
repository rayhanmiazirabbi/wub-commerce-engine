<?php
/**
 * Checkout editor configuration: storage, defaults, migration and sanitising.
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

	public const OPTION  = 'wub_engine_checkout_editor';
	public const VERSION = 2;

	public const MAX_FIELDS        = 20;
	public const MAX_COUNTRY_RULES = 60;
	public const MAX_OPTIONS       = 50;
	public const MAX_LIST          = 100;

	/** Core controls WooCommerce stores as the hidden / optional / required options. */
	public const CONTROLS = array( 'phone', 'company', 'address_2' );

	/** Core fields outside the address form (contact section). They have no position. */
	public const CONTACT = array( 'email' );

	/**
	 * Core fields, in WooCommerce's default order, with the visibility states each allows.
	 * Country can only be hidden (the store base country is used) or required: an optional
	 * country would leave shipping and tax without a location.
	 */
	public const CORE = array(
		'email'      => array( 'hidden', 'optional', 'required' ),
		'first_name' => array( 'hidden', 'optional', 'required' ),
		'last_name'  => array( 'hidden', 'optional', 'required' ),
		'company'    => array( 'hidden', 'optional', 'required' ),
		'country'    => array( 'hidden', 'required' ),
		'address_1'  => array( 'hidden', 'optional', 'required' ),
		'address_2'  => array( 'hidden', 'optional', 'required' ),
		'city'       => array( 'hidden', 'optional', 'required' ),
		'state'      => array( 'hidden', 'optional', 'required' ),
		'postcode'   => array( 'hidden', 'optional', 'required' ),
		'phone'      => array( 'hidden', 'optional', 'required' ),
	);

	public const TYPES     = array( 'text', 'select', 'checkbox', 'date' );
	public const LOCATIONS = array( 'contact', 'address', 'order' );

	/**
	 * Fields that have a position in the address form.
	 *
	 * @return array<int,string>
	 */
	public static function orderable(): array {
		return array_values( array_diff( array_keys( self::CORE ), self::CONTACT ) );
	}

	/**
	 * Fields a country rule can change. Email is not per-country, and hiding the country only
	 * for one country makes no sense.
	 *
	 * @return array<int,string>
	 */
	public static function country_rule_fields(): array {
		return array_values( array_diff( self::orderable(), array( 'country' ) ) );
	}

	/** Built-in presets. */
	public const PRESETS = array( 'phone-first', 'minimal', 'b2b' );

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
	 * Save a configuration and return what was stored.
	 *
	 * @param array<string,mixed> $config Raw configuration.
	 * @return array<string,mixed>
	 */
	public function save( array $config ): array {
		$clean = $this->sanitize( $config );
		update_option( self::OPTION, $clean, false );
		return $clean;
	}

	/**
	 * Empty configuration: every field follows WooCommerce.
	 *
	 * @return array<string,mixed>
	 */
	public function defaults(): array {
		return $this->sanitize( array( 'version' => self::VERSION ) );
	}

	/**
	 * A preset merged over a configuration. Custom fields and unrelated settings are kept.
	 *
	 * @param string              $preset Preset id.
	 * @param array<string,mixed> $base   Configuration to start from.
	 * @return array<string,mixed>
	 */
	public function preset( string $preset, array $base ): array {
		$changes = match ( $preset ) {
			// Cash-on-delivery markets: name, phone and street first.
			'phone-first' => array(
				'phone'     => 'required',
				'company'   => 'hidden',
				'address_2' => 'hidden',
				'last_name' => 'optional',
				'postcode'  => 'optional',
			),
			// Fewest fields WooCommerce still needs for an address.
			'minimal'     => array(
				'company'   => 'hidden',
				'address_2' => 'hidden',
				'phone'     => 'optional',
			),
			// Business buyers: company and phone required.
			'b2b'         => array(
				'company' => 'required',
				'phone'   => 'required',
			),
			default       => array(),
		};

		$config = $this->sanitize( $base );
		foreach ( $changes as $key => $visibility ) {
			$config['core'][ $key ]['visibility'] = $visibility;
		}
		if ( 'phone-first' === $preset ) {
			$order           = array_values( array_diff( $config['order'], array( 'phone' ) ) );
			$config['order'] = array_merge( array( 'first_name', 'last_name', 'phone' ), array_values( array_diff( $order, array( 'first_name', 'last_name' ) ) ) );
		}
		return $this->sanitize( $config );
	}

	/**
	 * Clean a configuration. Unknown keys and invalid values are dropped. Accepts the version 1
	 * shape (flat controls, `labels`, `postcode_optional`) and returns version 2.
	 *
	 * @param array<string,mixed> $raw Raw configuration.
	 * @return array<string,mixed>
	 */
	public function sanitize( array $raw ): array {
		$raw = $this->migrate( $raw );

		$core = array();
		foreach ( self::CORE as $key => $allowed ) {
			$in           = is_array( $raw['core'][ $key ] ?? null ) ? $raw['core'][ $key ] : array();
			$visibility   = (string) ( $in['visibility'] ?? '' );
			$core[ $key ] = array(
				'visibility'  => in_array( $visibility, $allowed, true ) ? $visibility : '',
				'label'       => self::text( $in['label'] ?? '' ),
				'placeholder' => self::text( $in['placeholder'] ?? '' ),
			);
		}

		// Field order: every core key exactly once. Unknown keys dropped, missing keys appended.
		$order = array();
		foreach ( (array) ( $raw['order'] ?? array() ) as $key ) {
			$key = is_scalar( $key ) ? (string) $key : '';
			if ( in_array( $key, self::orderable(), true ) && ! in_array( $key, $order, true ) ) {
				$order[] = $key;
			}
		}
		foreach ( self::orderable() as $key ) {
			if ( ! in_array( $key, $order, true ) ) {
				$order[] = $key;
			}
		}

		$rules = array();
		foreach ( (array) ( $raw['country_rules'] ?? array() ) as $rule ) {
			$rule    = is_array( $rule ) ? $rule : array();
			$country = self::country( $rule['country'] ?? '' );
			$field   = (string) ( $rule['field'] ?? '' );
			$state   = (string) ( $rule['rule'] ?? '' );
			if ( '' === $country || ! in_array( $field, self::country_rule_fields(), true ) || ! in_array( $state, self::CORE[ $field ], true ) ) {
				continue;
			}
			// One rule per country and field: the last one wins.
			$rules[ $country . '|' . $field ] = array(
				'country' => $country,
				'field'   => $field,
				'rule'    => $state,
			);
		}

		$fields = array();
		$ids    = array();
		foreach ( (array) ( $raw['fields'] ?? array() ) as $field ) {
			$field = $this->sanitize_field( is_array( $field ) ? $field : array() );
			if ( $field && ! isset( $ids[ $field['id'] ] ) && count( $fields ) < self::MAX_FIELDS ) {
				$ids[ $field['id'] ] = true;
				$fields[]            = $field;
			}
		}

		$terms = is_array( $raw['terms'] ?? null ) ? $raw['terms'] : array();

		return array(
			'version'       => self::VERSION,
			'core'          => $core,
			'order'         => $order,
			'country_rules' => array_slice( array_values( $rules ), 0, self::MAX_COUNTRY_RULES ),
			'fields'        => $fields,
			'order_notes'   => in_array( $raw['order_notes'] ?? '', array( 'shown', 'hidden' ), true ) ? (string) $raw['order_notes'] : '',
			'terms'         => array(
				'text'     => self::rich( $terms['text'] ?? '' ),
				'checkbox' => in_array( $terms['checkbox'] ?? '', array( 'yes', 'no' ), true ) ? (string) $terms['checkbox'] : '',
			),
		);
	}

	/**
	 * Lift a version 1 configuration into the version 2 shape. Version 2 input passes through.
	 *
	 * @param array<string,mixed> $raw Raw configuration.
	 * @return array<string,mixed>
	 */
	private function migrate( array $raw ): array {
		if ( isset( $raw['version'] ) || isset( $raw['core'] ) ) {
			return $raw;
		}

		$core = array();
		foreach ( self::CONTROLS as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$core[ $key ]['visibility'] = $raw[ $key ];
			}
		}
		foreach ( (array) ( $raw['labels'] ?? array() ) as $key => $text ) {
			if ( is_array( $text ) ) {
				$core[ $key ]['label']       = $text['label'] ?? '';
				$core[ $key ]['placeholder'] = $text['placeholder'] ?? '';
			}
		}

		$rules = array();
		foreach ( self::list( $raw['postcode_optional'] ?? array() ) as $code ) {
			$rules[] = array(
				'country' => $code,
				'field'   => 'postcode',
				'rule'    => 'optional',
			);
		}

		$fields = array();
		foreach ( (array) ( $raw['fields'] ?? array() ) as $field ) {
			if ( is_array( $field ) ) {
				$field['required'] = ! empty( $field['required'] ) ? 'yes' : 'no';
				$fields[]          = $field;
			}
		}

		return array(
			'core'          => $core,
			'country_rules' => $rules,
			'fields'        => $fields,
		);
	}

	/**
	 * Clean one custom field. Returns an empty array when it is unusable.
	 *
	 * @param array<string,mixed> $field Raw field.
	 * @return array<string,mixed>
	 */
	private function sanitize_field( array $field ): array {
		$slug  = substr( sanitize_key( is_scalar( $field['slug'] ?? '' ) ? (string) $field['slug'] : '' ), 0, 40 );
		$label = self::text( $field['label'] ?? '' );
		$type  = (string) ( $field['type'] ?? 'text' );
		$where = (string) ( $field['location'] ?? 'order' );
		if ( '' === $slug || '' === $label || ! in_array( $type, self::TYPES, true ) || ! in_array( $where, self::LOCATIONS, true ) ) {
			return array();
		}

		$options = array();
		if ( 'select' === $type ) {
			$parts = $field['options'] ?? array();
			if ( is_string( $parts ) ) {
				$parts = explode( ',', $parts );
			}
			foreach ( (array) $parts as $part ) {
				// Accept "Label" strings (version 1) and { value, label } pairs.
				$text  = self::text( is_array( $part ) ? ( $part['label'] ?? '' ) : $part );
				$value = self::text( is_array( $part ) ? ( $part['value'] ?? '' ) : $part );
				$value = '' === $value ? $text : $value;
				$text  = '' === $text ? $value : $text;
				if ( '' !== $value && ! isset( $options[ $value ] ) && count( $options ) < self::MAX_OPTIONS ) {
					$options[ $value ] = array(
						'value' => $value,
						'label' => $text,
					);
				}
			}
			if ( ! $options ) {
				return array();
			}
		}

		$required = $field['required'] ?? 'no';
		$required = true === $required ? 'yes' : ( false === $required ? 'no' : (string) $required );
		$required = in_array( $required, array( 'no', 'yes', 'conditional' ), true ) ? $required : 'no';
		if ( 'checkbox' === $type && 'conditional' === $required ) {
			// WooCommerce does not support rule-based required checkboxes.
			$required = 'yes';
		}
		$visibility = 'conditional' === ( $field['visibility'] ?? '' ) ? 'conditional' : 'always';
		$conditions = $this->sanitize_conditions( is_array( $field['conditions'] ?? null ) ? $field['conditions'] : array() );
		if ( ! CheckoutRules::has_conditions( $conditions ) ) {
			// Nothing to match: a conditional setting would never or always apply, so fall back.
			$visibility = 'always';
			$required   = 'conditional' === $required ? 'no' : $required;
		}

		$pattern = is_scalar( $field['pattern'] ?? '' ) ? trim( (string) ( $field['pattern'] ?? '' ) ) : '';
		$pattern = 'text' === $type && '' !== $pattern && self::valid_pattern( $pattern ) ? $pattern : '';
		$min_len = 'text' === $type ? self::int_or_null( $field['min_length'] ?? null, 1, 500 ) : null;
		$max_len = 'text' === $type ? self::int_or_null( $field['max_length'] ?? null, 1, 500 ) : null;
		if ( null !== $min_len && null !== $max_len && $min_len > $max_len ) {
			$max_len = null;
		}

		$date_min = 'date' === $type ? self::int_or_null( $field['date_min'] ?? null, -3650, 3650 ) : null;
		$date_max = 'date' === $type ? self::int_or_null( $field['date_max'] ?? null, -3650, 3650 ) : null;
		if ( null !== $date_min && null !== $date_max && $date_min > $date_max ) {
			$date_max = null;
		}

		return array(
			'slug'          => $slug,
			'id'            => 'wub/' . $slug,
			'label'         => $label,
			'type'          => $type,
			'location'      => $where,
			'required'      => $required,
			'visibility'    => $visibility,
			'conditions'    => $conditions,
			'placeholder'   => 'select' === $type ? self::text( $field['placeholder'] ?? '' ) : '',
			'options'       => array_values( $options ),
			'pattern'       => $pattern,
			'error_message' => self::text( $field['error_message'] ?? '' ),
			'min_length'    => $min_len,
			'max_length'    => $max_len,
			'date_min'      => $date_min,
			'date_max'      => $date_max,
			'confirmation'  => ! array_key_exists( 'confirmation', $field ) || ! empty( $field['confirmation'] ),
		);
	}

	/**
	 * Clean the display / required conditions of a custom field. All set conditions must match.
	 *
	 * @param array<string,mixed> $raw Raw conditions.
	 * @return array<string,mixed>
	 */
	private function sanitize_conditions( array $raw ): array {
		$countries = array();
		foreach ( self::list( $raw['countries'] ?? array() ) as $code ) {
			$code = self::country( $code );
			if ( '' !== $code ) {
				$countries[ $code ] = $code;
			}
		}

		$methods = array();
		foreach ( self::list( $raw['shipping_methods'] ?? array() ) as $id ) {
			$id = sanitize_key( (string) $id );
			if ( '' !== $id ) {
				$methods[ $id ] = $id;
			}
		}

		$gateways = array();
		foreach ( self::list( $raw['payment_methods'] ?? array() ) as $id ) {
			$id = (string) $id;
			if ( 1 === preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', $id ) ) {
				$gateways[ $id ] = $id;
			}
		}

		$products = array();
		foreach ( self::list( $raw['products'] ?? array() ) as $id ) {
			$id = absint( $id );
			if ( $id ) {
				$products[ $id ] = $id;
			}
		}

		$tri = static fn( $value ): string => in_array( $value, array( 'yes', 'no' ), true ) ? (string) $value : '';

		$min_total = $raw['min_total'] ?? null;
		$min_total = is_numeric( $min_total ) && (float) $min_total > 0 ? round( (float) $min_total, 2 ) : null;

		return array(
			'countries'        => array_slice( array_values( $countries ), 0, self::MAX_LIST ),
			'shipping_methods' => array_slice( array_values( $methods ), 0, self::MAX_LIST ),
			'payment_methods'  => array_slice( array_values( $gateways ), 0, self::MAX_LIST ),
			'products'         => array_slice( array_values( $products ), 0, self::MAX_LIST ),
			'needs_shipping'   => $tri( $raw['needs_shipping'] ?? '' ),
			'local_pickup'     => $tri( $raw['local_pickup'] ?? '' ),
			'min_total'        => $min_total,
		);
	}

	/**
	 * Whether a pattern compiles as a PCRE. Patterns are anchored like the HTML pattern attribute.
	 *
	 * @param string $pattern Pattern without delimiters or anchors.
	 */
	public static function valid_pattern( string $pattern ): bool {
		if ( strlen( $pattern ) > 200 ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A bad pattern must return false, not warn.
		return false !== @preg_match( self::regex( $pattern ), '' );
	}

	/**
	 * Anchored PCRE for a field pattern, matching the HTML pattern attribute semantics.
	 *
	 * @param string $pattern Pattern without delimiters or anchors.
	 */
	public static function regex( string $pattern ): string {
		return '#^(?:' . str_replace( '#', '\#', $pattern ) . ')$#u';
	}

	/**
	 * Plain single-line text.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, 200 ) : '';
	}

	/**
	 * Text that may contain links and emphasis (terms line).
	 *
	 * @param mixed $value Raw value.
	 */
	private static function rich( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$allowed = array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'em'     => array(),
		);
		return trim( wp_kses( mb_substr( (string) $value, 0, 1000 ), $allowed ) );
	}

	/**
	 * Two-letter country code, or an empty string.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function country( $value ): string {
		$code = is_scalar( $value ) ? strtoupper( trim( (string) $value ) ) : '';
		return 1 === preg_match( '/^[A-Z]{2}$/', $code ) ? $code : '';
	}

	/**
	 * List from an array or a comma / space separated string.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int,mixed>
	 */
	private static function list( $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value );
		}
		return array_values( array_filter( (array) $value, static fn( $item ): bool => is_scalar( $item ) && '' !== (string) $item ) );
	}

	/**
	 * Integer within a range, or null when blank or invalid.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $min   Lowest allowed.
	 * @param int   $max   Highest allowed.
	 */
	private static function int_or_null( $value, int $min, int $max ): ?int {
		if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		$value = (int) $value;
		return $value < $min || $value > $max ? null : $value;
	}
}
