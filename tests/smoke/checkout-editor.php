<?php
// Standalone smoke test (no WordPress): php tests/smoke/checkout-editor.php
define( 'ABSPATH', 'x' );
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_kses( $s, $allowed ) { return strip_tags( (string) $s, '<' . implode( '><', array_keys( $allowed ) ) . '>' ); }
function absint( $n ) { return abs( (int) $n ); }
$GLOBALS['wub_opt'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['wub_opt'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['wub_opt'][ $k ] = $v; return true; }

$d = dirname( __DIR__, 2 ) . '/src/Modules/CheckoutEditor/';
require $d . 'CheckoutRules.php';
require $d . 'CheckoutConfig.php';
use WubEngine\Modules\CheckoutEditor\CheckoutConfig as C;
use WubEngine\Modules\CheckoutEditor\CheckoutRules as R;

$fail = 0;
function eq( $a, $b, $m ) { global $fail; $ok = $a === $b; $fail += $ok ? 0 : 1; echo ( $ok ? 'PASS' : 'FAIL' ) . " $m\n"; if ( ! $ok ) { var_dump( $a, $b ); } }

$c = new C();

// Defaults.
$def = $c->defaults();
eq( $def['version'], 2, 'version' );
eq( $def['order'], C::orderable(), 'default order excludes email' );
eq( in_array( 'email', $def['order'], true ), false, 'email not orderable' );
eq( $def['core']['phone']['visibility'], '', 'phone follows WooCommerce' );
eq( R::global_overrides( $def ), array(), 'defaults override nothing' );

// v1 migration.
$v1 = $c->sanitize(
	array(
		'phone'             => 'required',
		'company'           => 'bogus',
		'labels'            => array( 'city' => array( 'label' => 'Town', 'placeholder' => '' ) ),
		'postcode_optional' => 'gb, ie,xx1',
		'fields'            => array( array( 'slug' => 'gift', 'label' => 'Gift note', 'type' => 'text', 'location' => 'order', 'required' => true ) ),
	)
);
eq( $v1['core']['phone']['visibility'], 'required', 'v1 control migrated' );
eq( $v1['core']['company']['visibility'], '', 'v1 bad control dropped' );
eq( $v1['core']['city']['label'], 'Town', 'v1 label migrated' );
eq( array_column( $v1['country_rules'], 'country' ), array( 'GB', 'IE' ), 'v1 postcode countries migrated' );
eq( $v1['fields'][0]['required'], 'yes', 'v1 required bool migrated' );
eq( $v1['fields'][0]['id'], 'wub/gift', 'field id' );

// Visibility limits per field.
$s = $c->sanitize( array( 'version' => 2, 'core' => array( 'first_name' => array( 'visibility' => 'hidden' ), 'country' => array( 'visibility' => 'optional' ), 'last_name' => array( 'visibility' => 'hidden' ) ) ) );
eq( $s['core']['first_name']['visibility'], 'hidden', 'first name can hide' );
eq( $s['core']['country']['visibility'], '', 'country cannot be optional' );
eq( $s['core']['last_name']['visibility'], 'hidden', 'last name can hide' );

// Order: dedupe, drop unknown, append missing.
$s = $c->sanitize( array( 'version' => 2, 'order' => array( 'phone', 'phone', 'nope', 'first_name' ) ) );
eq( array_slice( $s['order'], 0, 3 ), array( 'phone', 'first_name', 'last_name' ), 'order cleaned' );
eq( count( $s['order'] ), count( C::orderable() ), 'order complete' );

// Country rules: one per country+field, invalid dropped.
$s = $c->sanitize(
	array(
		'version'       => 2,
		'country_rules' => array(
			array( 'country' => 'bd', 'field' => 'postcode', 'rule' => 'optional' ),
			array( 'country' => 'BD', 'field' => 'postcode', 'rule' => 'hidden' ),
			array( 'country' => 'US', 'field' => 'country', 'rule' => 'hidden' ),
			array( 'country' => 'USA', 'field' => 'city', 'rule' => 'hidden' ),
		),
	)
);
eq( $s['country_rules'], array( array( 'country' => 'BD', 'field' => 'postcode', 'rule' => 'hidden' ) ), 'country rules cleaned' );

// Custom fields.
$s = $c->sanitize(
	array(
		'version' => 2,
		'fields'  => array(
			array( 'slug' => 'Size!', 'label' => 'Size', 'type' => 'select', 'options' => array( array( 'value' => '', 'label' => 'S' ), 'M', array( 'value' => 'M', 'label' => 'dup' ) ) ),
			array( 'slug' => 'empty', 'label' => 'Empty', 'type' => 'select', 'options' => array() ),
			array( 'slug' => 'phone2', 'label' => 'Alt phone', 'type' => 'text', 'pattern' => '[0-9]{11}', 'min_length' => 5, 'max_length' => 3 ),
			array( 'slug' => 'bad', 'label' => 'Bad', 'type' => 'text', 'pattern' => '([a-' ),
			array( 'slug' => 'when', 'label' => 'When', 'type' => 'date', 'date_min' => 1, 'date_max' => 30 ),
			array( 'slug' => 'agree', 'label' => 'Agree', 'type' => 'checkbox', 'required' => 'conditional', 'conditions' => array( 'countries' => array( 'GB' ) ) ),
			array( 'slug' => 'cond', 'label' => 'Cond', 'type' => 'text', 'visibility' => 'conditional', 'conditions' => array() ),
			array( 'slug' => 'size', 'label' => 'Dup id', 'type' => 'text' ),
			array( 'slug' => 'x', 'label' => 'X', 'type' => 'radio' ),
		),
	)
);
$by = array_column( $s['fields'], null, 'slug' );
eq( array_keys( $by ), array( 'size', 'phone2', 'bad', 'when', 'agree', 'cond' ), 'invalid and duplicate fields dropped' );
eq( $by['size']['options'], array( array( 'value' => 'S', 'label' => 'S' ), array( 'value' => 'M', 'label' => 'M' ) ), 'select options cleaned' );
eq( array( $by['phone2']['min_length'], $by['phone2']['max_length'] ), array( 5, null ), 'max below min dropped' );
eq( $by['bad']['pattern'], '', 'invalid pattern dropped' );
eq( $by['agree']['required'], 'yes', 'conditional checkbox becomes required' );
eq( $by['cond']['visibility'], 'always', 'conditional without conditions falls back' );

// Field limit.
$many = array();
for ( $i = 0; $i < 30; $i++ ) {
	$many[] = array( 'slug' => "f$i", 'label' => "F$i" );
}
eq( count( $c->sanitize( array( 'version' => 2, 'fields' => $many ) )['fields'] ), C::MAX_FIELDS, 'field limit' );

// Presets keep custom fields.
$p = $c->preset( 'phone-first', $s );
eq( $p['core']['phone']['visibility'], 'required', 'preset sets phone' );
eq( array_slice( $p['order'], 0, 3 ), array( 'first_name', 'last_name', 'phone' ), 'phone-first moves phone up' );
eq( count( $p['fields'] ), count( $s['fields'] ), 'preset keeps fields' );
eq( $c->preset( 'none', $s ), $s, 'preset none only sanitises' );

// Rules: field args.
$args = R::field_args( $by['phone2'], 2 );
eq( $args['attributes'], array( 'pattern' => '[0-9]{11}' ), 'text attributes' );
eq( isset( $args['hidden'] ), false, 'no hidden rule when always shown' );
$args = R::field_args( $by['when'], 2 );
eq( array( $args['min'], $args['max'] ), array( 'P1D', 'P30D' ), 'date limits as durations' );
$neg = $by['when'];
$neg['date_min'] = -7;
eq( R::field_args( $neg, 2 )['min'], '-P7D', 'negative date limit' );

$cond = $c->sanitize(
	array(
		'version' => 2,
		'fields'  => array(
			array(
				'slug'       => 'vat',
				'label'      => 'VAT',
				'type'       => 'text',
				'location'   => 'address',
				'visibility' => 'conditional',
				'required'   => 'conditional',
				'conditions' => array( 'countries' => 'de, fr', 'shipping_methods' => array( 'flat_rate' ), 'min_total' => '10.5', 'needs_shipping' => 'yes', 'payment_methods' => array( 'cod' ) ),
			),
		),
	)
)['fields'][0];
$args = R::field_args( $cond, 2 );
$m    = $args['required'];
eq( $args['hidden'], array( 'not' => $m ), 'hidden is negated match' );
eq( $m['properties']['customer']['properties']['address']['properties']['country']['enum'], array( 'DE', 'FR' ), 'address location uses own address' );
eq( $m['properties']['cart']['properties']['totals']['properties']['total_price']['minimum'], 1050, 'min total in minor units' );
eq( $m['properties']['cart']['properties']['needs_shipping'], array( 'const' => true ), 'needs shipping' );
eq( $m['properties']['checkout']['properties']['payment_method']['enum'], array( 'cod' ), 'payment method' );
$pattern = '/' . $m['properties']['cart']['properties']['shipping_rates']['contains']['pattern'] . '/';
eq( array( preg_match( $pattern, 'flat_rate:3' ), preg_match( $pattern, 'flat_rate_x:3' ) ), array( 1, 0 ), 'shipping rate pattern' );
eq( R::match_schema( array( 'countries' => array( 'GB' ) ), 'order', 2 )['properties']['customer']['properties']['shipping_address']['properties']['country']['enum'], array( 'GB' ), 'order location uses shipping address' );

// Text validation.
eq( R::text_error( '', $by['phone2'] ), null, 'empty skips' );
eq( R::text_error( '0171', $by['phone2'] ), 'min', 'too short' );
eq( R::text_error( '0171234567x', $by['phone2'] ), 'pattern', 'pattern mismatch' );
eq( R::text_error( '01712345678', $by['phone2'] ), null, 'valid' );
eq( R::text_error( 'a#b', array( 'min_length' => null, 'max_length' => null, 'pattern' => 'a#b' ) ), null, 'hash in pattern escaped' );

// Locale.
$cfg                                    = $c->defaults();
$cfg['core']['postcode']['visibility']  = 'hidden';
$cfg['core']['city']['label']           = 'Town';
$cfg['order']                           = array_merge( array( 'phone' ), array_values( array_diff( $cfg['order'], array( 'phone' ) ) ) );
$cfg['country_rules']                   = array( array( 'country' => 'US', 'field' => 'postcode', 'rule' => 'required' ) );
$cfg                                    = $c->sanitize( $cfg );
$locale                                 = R::apply_locale( array( 'default' => array(), 'US' => array( 'postcode' => array( 'label' => 'ZIP' ) ) ), $cfg, array( 'BD', 'US' ) );
eq( $locale['BD']['postcode'], array( 'hidden' => true, 'required' => false, 'priority' => 100 ), 'country missing from locale gets entry' );
eq( $locale['US']['postcode'], array( 'label' => 'ZIP', 'hidden' => false, 'required' => true, 'priority' => 100 ), 'country rule wins, label kept' );
eq( $locale['BD']['phone']['priority'], 10, 'phone first' );
eq( $locale['BD']['city']['label'], 'Town', 'label override' );
eq( $locale['default'], array(), 'default entry untouched' );
$fields = R::apply_defaults( array( 'city' => array( 'label' => 'City', 'priority' => 70 ), 'phone' => array( 'priority' => 100 ) ), $cfg );
eq( array( $fields['city']['label'], $fields['phone']['priority'] ), array( 'Town', 10 ), 'default fields updated' );

// Email and country.
$e = $c->sanitize( array( 'version' => 2, 'core' => array( 'email' => array( 'visibility' => 'hidden', 'label' => 'E-mail' ), 'country' => array( 'visibility' => 'hidden' ), 'address_1' => array( 'visibility' => 'optional' ) ), 'country_rules' => array( array( 'country' => 'BD', 'field' => 'email', 'rule' => 'hidden' ), array( 'country' => 'BD', 'field' => 'country', 'rule' => 'hidden' ) ) ) );
eq( array( $e['core']['email']['visibility'], $e['core']['country']['visibility'], $e['core']['address_1']['visibility'] ), array( 'hidden', 'hidden', 'optional' ), 'email, country, street visibility kept' );
eq( $e['country_rules'], array(), 'no country rules for email or country' );
$loc = R::apply_locale( array(), $e, array( 'BD' ) );
eq( isset( $loc['BD']['email'] ), false, 'email stays out of address locale' );
eq( $loc['BD']['country'], array( 'hidden' => true, 'required' => false ), 'country hidden in locale' );
$df = R::block_default_fields( array( 'email' => array( 'label' => 'Email address', 'required' => true, 'hidden' => false, 'index' => 0 ), 'country' => array( 'required' => true, 'hidden' => false, 'index' => 50 ) ), $e, '%s (opt)' );
eq( $df['email'], array( 'label' => 'E-mail', 'required' => false, 'hidden' => true, 'index' => 0, 'optionalLabel' => 'E-mail (opt)' ), 'block email hidden and renamed' );
eq( array( $df['country']['hidden'], $df['country']['required'] ), array( true, false ), 'block country hidden' );
$moved = $c->sanitize( array_merge( $e, array( 'order' => array( 'phone' ) ) ) );
$df = R::block_default_fields( array( 'phone' => array( 'index' => 100 ) ), $moved );
eq( $df['phone']['index'], 10, 'block index from order' );

echo $fail ? "\n$fail FAILED\n" : "\nALL PASSED\n";
exit( $fail ? 1 : 0 );
