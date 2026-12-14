<?php
/**
 * Turns checkout editor settings into what WooCommerce reads: country locale entries and
 * Additional Checkout Fields registration arguments, including JSON-schema rules.
 *
 * Pure functions with no WordPress calls, so they can be smoke-tested standalone.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\CheckoutEditor;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout editor rule builder.
 */
final class CheckoutRules {

	/** Priority step between positions; WooCommerce core uses multiples of 10. The Checkout block reads priority as index. */
	private const INDEX_STEP = 10;

	/**
	 * Whether any condition is set.
	 *
	 * @param array<string,mixed> $conditions Sanitised conditions.
	 */
	public static function has_conditions( array $conditions ): bool {
		foreach ( array( 'countries', 'shipping_methods', 'payment_methods', 'products' ) as $key ) {
			if ( ! empty( $conditions[ $key ] ) ) {
				return true;
			}
		}
		return '' !== ( $conditions['needs_shipping'] ?? '' ) || '' !== ( $conditions['local_pickup'] ?? '' ) || null !== ( $conditions['min_total'] ?? null );
	}

	/**
	 * JSON schema that matches the checkout document object when every condition holds.
	 *
	 * @param array<string,mixed> $conditions Sanitised conditions.
	 * @param string              $location   Field location: contact, address or order.
	 * @param int                 $decimals   Store price decimals; cart totals are in minor units.
	 * @return array<string,mixed>
	 */
	public static function match_schema( array $conditions, string $location, int $decimals ): array {
		$cart     = array();
		$customer = array();
		$checkout = array();

		if ( ! empty( $conditions['countries'] ) ) {
			// Address fields read the address they belong to; others read the shipping address.
			$address              = 'address' === $location ? 'address' : 'shipping_address';
			$customer[ $address ] = array(
				'type'       => 'object',
				'required'   => array( 'country' ),
				'properties' => array(
					'country' => array( 'enum' => array_values( $conditions['countries'] ) ),
				),
			);
		}

		if ( ! empty( $conditions['shipping_methods'] ) ) {
			// Rate ids look like "flat_rate:3"; match on the method id before the colon.
			$alternatives           = implode( '|', array_map( static fn( string $id ): string => preg_quote( $id, '/' ), $conditions['shipping_methods'] ) );
			$cart['shipping_rates'] = array(
				'type'     => 'array',
				'contains' => array(
					'type'    => 'string',
					'pattern' => '^(' . $alternatives . ')(:|$)',
				),
			);
		}

		if ( ! empty( $conditions['products'] ) ) {
			$cart['items'] = array(
				'type'     => 'array',
				'contains' => array( 'enum' => array_values( array_map( 'intval', $conditions['products'] ) ) ),
			);
		}

		if ( '' !== ( $conditions['needs_shipping'] ?? '' ) ) {
			$cart['needs_shipping'] = array( 'const' => 'yes' === $conditions['needs_shipping'] );
		}

		if ( '' !== ( $conditions['local_pickup'] ?? '' ) ) {
			$cart['prefers_collection'] = array( 'const' => 'yes' === $conditions['local_pickup'] );
		}

		if ( null !== ( $conditions['min_total'] ?? null ) ) {
			$cart['totals'] = array(
				'type'       => 'object',
				'properties' => array(
					'total_price' => array(
						'type'    => 'number',
						'minimum' => (int) round( (float) $conditions['min_total'] * ( 10 ** max( 0, $decimals ) ) ),
					),
				),
			);
		}

		if ( ! empty( $conditions['payment_methods'] ) ) {
			$checkout['payment_method'] = array( 'enum' => array_values( $conditions['payment_methods'] ) );
		}

		$properties = array();
		$required   = array();
		foreach ( array(
			'cart'     => $cart,
			'customer' => $customer,
			'checkout' => $checkout,
		) as $key => $props ) {
			if ( $props ) {
				$properties[ $key ] = array(
					'type'       => 'object',
					'required'   => array_keys( $props ),
					'properties' => $props,
				);
				$required[]         = $key;
			}
		}

		return array(
			'type'       => 'object',
			'required'   => $required,
			'properties' => $properties,
		);
	}

	/**
	 * Arguments for woocommerce_register_additional_checkout_field().
	 *
	 * @param array<string,mixed> $field    Sanitised custom field.
	 * @param int                 $decimals Store price decimals.
	 * @return array<string,mixed>
	 */
	public static function field_args( array $field, int $decimals ): array {
		$args = array(
			'id'                         => $field['id'],
			'label'                      => $field['label'],
			'location'                   => $field['location'],
			'type'                       => $field['type'],
			'required'                   => 'yes' === $field['required'],
			'show_in_order_confirmation' => (bool) $field['confirmation'],
		);

		$conditional = self::has_conditions( (array) $field['conditions'] );
		$match       = $conditional ? self::match_schema( (array) $field['conditions'], (string) $field['location'], $decimals ) : array();

		if ( $conditional && 'conditional' === $field['visibility'] ) {
			$args['hidden'] = array( 'not' => $match );
		}
		if ( $conditional && 'conditional' === $field['required'] ) {
			$args['required'] = $match;
		}

		if ( 'select' === $field['type'] ) {
			$args['options'] = array_values( (array) $field['options'] );
			if ( '' !== $field['placeholder'] ) {
				$args['placeholder'] = $field['placeholder'];
			}
		}

		if ( 'checkbox' === $field['type'] && 'yes' === $field['required'] && '' !== $field['error_message'] ) {
			$args['error_message'] = $field['error_message'];
		}

		if ( 'text' === $field['type'] ) {
			$attributes = array();
			if ( null !== $field['max_length'] ) {
				$attributes['maxLength'] = (int) $field['max_length'];
			}
			if ( '' !== $field['pattern'] ) {
				$attributes['pattern'] = $field['pattern'];
				if ( '' !== $field['error_message'] ) {
					$attributes['title'] = $field['error_message'];
				}
			}
			if ( $attributes ) {
				$args['attributes'] = $attributes;
			}
		}

		if ( 'date' === $field['type'] ) {
			foreach ( array(
				'min' => $field['date_min'],
				'max' => $field['date_max'],
			) as $key => $days ) {
				if ( null !== $days ) {
					$args[ $key ] = ( $days < 0 ? '-' : '' ) . 'P' . abs( (int) $days ) . 'D';
				}
			}
		}

		return $args;
	}

	/**
	 * Validate a text field value against its pattern and length limits.
	 *
	 * @param mixed               $value Submitted value.
	 * @param array<string,mixed> $field Sanitised custom field.
	 * @return string|null Error code ('pattern', 'min', 'max') or null when valid.
	 */
	public static function text_error( $value, array $field ): ?string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( '' === $value ) {
			// Required-ness is WooCommerce's job.
			return null;
		}
		$length = mb_strlen( $value );
		if ( null !== $field['min_length'] && $length < (int) $field['min_length'] ) {
			return 'min';
		}
		if ( null !== $field['max_length'] && $length > (int) $field['max_length'] ) {
			return 'max';
		}
		if ( '' !== $field['pattern'] && 1 !== preg_match( CheckoutConfig::regex( (string) $field['pattern'] ), $value ) ) {
			return 'pattern';
		}
		return null;
	}

	/**
	 * Apply core field settings to WooCommerce's country locale.
	 *
	 * Every listed country gets an entry, because the Checkout block falls back to unfilterable
	 * core defaults for countries missing from the locale.
	 *
	 * @param array<string,mixed> $locale    Locale from woocommerce_get_country_locale.
	 * @param array<string,mixed> $config    Sanitised configuration.
	 * @param array<int,string>   $countries Country codes the store sells or ships to.
	 * @param string              $optional_format Format for the optional label.
	 * @return array<string,mixed>
	 */
	public static function apply_locale( array $locale, array $config, array $countries, string $optional_format = '%s (optional)' ): array {
		$global = self::global_overrides( $config, $optional_format );
		$codes  = array_unique( array_merge( array_keys( $locale ), $countries ) );

		foreach ( $codes as $code ) {
			$code = (string) $code;
			if ( 'default' === $code ) {
				continue;
			}
			$entry = is_array( $locale[ $code ] ?? null ) ? $locale[ $code ] : array();
			foreach ( $global as $key => $override ) {
				$entry[ $key ] = array_merge( is_array( $entry[ $key ] ?? null ) ? $entry[ $key ] : array(), $override );
			}
			$locale[ $code ] = $entry;
		}

		foreach ( (array) ( $config['country_rules'] ?? array() ) as $rule ) {
			$entry                      = is_array( $locale[ $rule['country'] ] ?? null ) ? $locale[ $rule['country'] ] : array();
			$current                    = is_array( $entry[ $rule['field'] ] ?? null ) ? $entry[ $rule['field'] ] : array();
			$entry[ $rule['field'] ]    = array_merge( $current, self::visibility( (string) $rule['rule'] ) );
			$locale[ $rule['country'] ] = $entry;
		}

		return $locale;
	}

	/**
	 * Apply core field settings to the default address fields (classic checkout and the
	 * server-side validation fallback).
	 *
	 * @param array<string,mixed> $fields Default address fields.
	 * @param array<string,mixed> $config Sanitised configuration.
	 * @return array<string,mixed>
	 */
	public static function apply_defaults( array $fields, array $config ): array {
		foreach ( self::global_overrides( $config ) as $key => $override ) {
			if ( ! isset( $fields[ $key ] ) || ! is_array( $fields[ $key ] ) ) {
				continue;
			}
			$fields[ $key ] = array_merge( $fields[ $key ], $override );
		}
		return $fields;
	}

	/**
	 * Checkout block default fields (the `defaultFields` setting) with core field settings applied.
	 * This is the only place the block reads email and country visibility from.
	 *
	 * @param array<string,mixed> $fields          Core and additional fields from WooCommerce.
	 * @param array<string,mixed> $config          Sanitised configuration.
	 * @param string              $optional_format Format for the optional label, e.g. "%s (optional)".
	 * @return array<string,mixed>
	 */
	public static function block_default_fields( array $fields, array $config, string $optional_format = '%s (optional)' ): array {
		foreach ( self::overrides( $config, $optional_format ) as $key => $override ) {
			if ( ! isset( $fields[ $key ] ) || ! is_array( $fields[ $key ] ) ) {
				continue;
			}
			if ( isset( $override['priority'] ) ) {
				$override['index'] = $override['priority'];
				unset( $override['priority'] );
			}
			$fields[ $key ] = array_merge( $fields[ $key ], $override );
		}
		return $fields;
	}

	/**
	 * Locale keys to set on every country, per address field. Contact fields (email) are not
	 * part of the address locale.
	 *
	 * @param array<string,mixed> $config          Sanitised configuration.
	 * @param string              $optional_format Format for the optional label.
	 * @return array<string,array<string,mixed>>
	 */
	public static function global_overrides( array $config, string $optional_format = '%s (optional)' ): array {
		return array_diff_key( self::overrides( $config, $optional_format ), array_flip( CheckoutConfig::CONTACT ) );
	}

	/**
	 * Overrides per core field: label, optional label, placeholder, visibility and priority.
	 *
	 * @param array<string,mixed> $config          Sanitised configuration.
	 * @param string              $optional_format Format for the optional label.
	 * @return array<string,array<string,mixed>>
	 */
	public static function overrides( array $config, string $optional_format = '%s (optional)' ): array {
		$out      = array();
		$order    = array_values( (array) ( $config['order'] ?? array() ) );
		$position = array_flip( $order );
		$custom   = CheckoutConfig::orderable() !== $order;

		foreach ( (array) ( $config['core'] ?? array() ) as $key => $settings ) {
			$override = array();
			if ( '' !== ( $settings['label'] ?? '' ) ) {
				$override['label']         = $settings['label'];
				$override['optionalLabel'] = sprintf( $optional_format, $settings['label'] );
			}
			if ( '' !== ( $settings['placeholder'] ?? '' ) ) {
				$override['placeholder'] = $settings['placeholder'];
			}
			if ( '' !== ( $settings['visibility'] ?? '' ) ) {
				$override = array_merge( $override, self::visibility( (string) $settings['visibility'] ) );
			}
			if ( $custom && isset( $position[ $key ] ) ) {
				$override['priority'] = ( (int) $position[ $key ] + 1 ) * self::INDEX_STEP;
			}
			if ( $override ) {
				$out[ (string) $key ] = $override;
			}
		}
		return $out;
	}

	/**
	 * Locale keys for a visibility state.
	 *
	 * @param string $state hidden, optional or required.
	 * @return array<string,bool>
	 */
	private static function visibility( string $state ): array {
		return match ( $state ) {
			'hidden'   => array(
				'hidden'   => true,
				'required' => false,
			),
			'optional' => array(
				'hidden'   => false,
				'required' => false,
			),
			'required' => array(
				'hidden'   => false,
				'required' => true,
			),
			default    => array(),
		};
	}
}
