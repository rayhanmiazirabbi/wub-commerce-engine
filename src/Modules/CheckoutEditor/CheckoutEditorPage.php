<?php
/**
 * Admin screen: WooCommerce → Checkout Editor.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\CheckoutEditor;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout editor admin page.
 */
final class CheckoutEditorPage {

	private const SLUG   = 'wub-checkout-editor';
	private const ACTION = 'wub_engine_checkout_editor';

	/**
	 * Constructor.
	 *
	 * @param CheckoutConfig $config Settings.
	 */
	public function __construct( private CheckoutConfig $config ) {}

	/**
	 * Hook the page and the save handler.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
	}

	/**
	 * Add the submenu under WooCommerce.
	 */
	public function add_page(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Checkout Editor', 'wub-commerce-engine' ),
			__( 'Checkout Editor', 'wub-commerce-engine' ),
			'manage_woocommerce',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Save the form or apply the preset.
	 */
	public function save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wub-commerce-engine' ), 403 );
		}
		check_admin_referer( self::ACTION );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised in CheckoutConfig::sanitize().
		if ( isset( $_POST['wub_phone_first'] ) ) {
			$this->config->save( $this->config->phone_first() );
		} else {
			$this->config->save( isset( $_POST['wub'] ) && is_array( $_POST['wub'] ) ? wp_unslash( $_POST['wub'] ) : array() );
		}
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => self::SLUG,
					'saved' => 1,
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
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$c = $this->config->get();

		echo '<div class="wrap"><h1>' . esc_html__( 'Checkout Editor', 'wub-commerce-engine' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display flag only.
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'wub-commerce-engine' ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Controls fields on the WooCommerce Checkout block. Turn this module off in the engine module manager to restore stock checkout.', 'wub-commerce-engine' ) . '</p>';

		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( self::ACTION ) );
		wp_nonce_field( self::ACTION );

		echo '<h2>' . esc_html__( 'Core fields', 'wub-commerce-engine' ) . '</h2><table class="form-table" role="presentation">';
		$names = array(
			'phone'     => __( 'Phone', 'wub-commerce-engine' ),
			'company'   => __( 'Company', 'wub-commerce-engine' ),
			'address_2' => __( 'Address line 2', 'wub-commerce-engine' ),
		);
		foreach ( $names as $key => $label ) {
			printf( '<tr><th scope="row"><label for="wub-%1$s">%2$s</label></th><td><select id="wub-%1$s" name="wub[%1$s]">', esc_attr( $key ), esc_html( $label ) );
			$opts = array(
				''         => __( 'Keep WooCommerce setting', 'wub-commerce-engine' ),
				'hidden'   => __( 'Hidden', 'wub-commerce-engine' ),
				'optional' => __( 'Optional', 'wub-commerce-engine' ),
				'required' => __( 'Required', 'wub-commerce-engine' ),
			);
			foreach ( $opts as $value => $text ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $c[ $key ] ?? '', $value, false ), esc_html( $text ) );
			}
			echo '</select></td></tr>';
		}
		echo '</table>';

		echo '<h2>' . esc_html__( 'Labels and placeholders', 'wub-commerce-engine' ) . '</h2><table class="form-table" role="presentation">';
		foreach ( CheckoutConfig::LABELLED as $key ) {
			printf(
				'<tr><th scope="row">%1$s</th><td><input type="text" class="regular-text" name="wub[labels][%2$s][label]" value="%3$s" placeholder="%4$s"> <input type="text" class="regular-text" name="wub[labels][%2$s][placeholder]" value="%5$s" placeholder="%6$s"></td></tr>',
				esc_html( $key ),
				esc_attr( $key ),
				esc_attr( $c['labels'][ $key ]['label'] ?? '' ),
				esc_attr__( 'Label', 'wub-commerce-engine' ),
				esc_attr( $c['labels'][ $key ]['placeholder'] ?? '' ),
				esc_attr__( 'Placeholder', 'wub-commerce-engine' )
			);
		}
		echo '</table>';

		echo '<h2>' . esc_html__( 'Postcode', 'wub-commerce-engine' ) . '</h2><p><label>' . esc_html__( 'Optional for these countries (two-letter codes, comma separated)', 'wub-commerce-engine' ) . '<br>';
		printf( '<input type="text" class="regular-text" name="wub[postcode_optional]" value="%s"></label></p>', esc_attr( implode( ', ', (array) $c['postcode_optional'] ) ) );

		echo '<h2>' . esc_html__( 'Custom fields', 'wub-commerce-engine' ) . '</h2>';
		echo '<p>' . esc_html__( 'Saved on the order by WooCommerce and shown in order admin, emails and the Store API. Leave a row blank to remove it. Select options are comma separated.', 'wub-commerce-engine' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Key', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Label', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Type', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Location', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Required', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Options', 'wub-commerce-engine' ) . '</th></tr></thead><tbody>';
		$rows = array_pad( (array) $c['fields'], min( count( (array) $c['fields'] ) + 2, CheckoutConfig::MAX_FIELDS ), array() );
		foreach ( $rows as $i => $row ) {
			echo '<tr>';
			printf( '<td><input type="text" name="wub[fields][%1$d][slug]" value="%2$s"></td>', (int) $i, esc_attr( $row['slug'] ?? '' ) );
			printf( '<td><input type="text" name="wub[fields][%1$d][label]" value="%2$s"></td>', (int) $i, esc_attr( $row['label'] ?? '' ) );
			printf( '<td><select name="wub[fields][%d][type]">', (int) $i );
			foreach ( CheckoutConfig::TYPES as $type ) {
				printf( '<option value="%1$s"%2$s>%1$s</option>', esc_attr( $type ), selected( $row['type'] ?? 'text', $type, false ) );
			}
			echo '</select></td>';
			printf( '<td><select name="wub[fields][%d][location]">', (int) $i );
			foreach ( CheckoutConfig::LOCATIONS as $where ) {
				printf( '<option value="%1$s"%2$s>%1$s</option>', esc_attr( $where ), selected( $row['location'] ?? 'order', $where, false ) );
			}
			echo '</select></td>';
			printf( '<td><input type="checkbox" name="wub[fields][%1$d][required]" value="1"%2$s></td>', (int) $i, checked( ! empty( $row['required'] ), true, false ) );
			printf( '<td><input type="text" name="wub[fields][%1$d][options]" value="%2$s"></td>', (int) $i, esc_attr( implode( ', ', (array) ( $row['options'] ?? array() ) ) ) );
			echo '</tr>';
		}
		echo '</tbody></table>';

		submit_button( __( 'Save changes', 'wub-commerce-engine' ), 'primary', 'submit', false );
		echo ' ';
		submit_button( __( 'Apply phone-first preset', 'wub-commerce-engine' ), 'secondary', 'wub_phone_first', false );
		echo '<p class="description">' . esc_html__( 'Phone-first: phone required, company and address line 2 hidden. For cash-on-delivery stores. Other settings are kept.', 'wub-commerce-engine' ) . '</p>';
		echo '</form></div>';
	}
}
