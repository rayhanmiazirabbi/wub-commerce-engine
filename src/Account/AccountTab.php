<?php
/**
 * One extra My Account tab, registered as a WooCommerce account endpoint.
 *
 * A tab exists only while the module that owns it is enabled, because the module creates it in register().
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Account;

defined( 'ABSPATH' ) || exit;

/**
 * My Account endpoint with a menu item.
 */
final class AccountTab {

	private const FLUSH_OPTION = 'wub_engine_flush_rewrite';

	/**
	 * Constructor.
	 *
	 * @param string   $slug   Endpoint slug, lowercase with dashes.
	 * @param callable $label  Returns the translated menu label and page title. A callable because
	 *                         modules register before translations may load.
	 * @param callable $render Echoes the tab content.
	 */
	public function __construct( private string $slug, private $label, private $render ) {}

	/**
	 * Ask for a rewrite flush on the next request. Call from a module's activate() and deactivate().
	 */
	public static function flag_flush(): void {
		update_option( self::FLUSH_OPTION, '1', false );
	}

	/**
	 * Hook the endpoint, the menu item and the content.
	 */
	public function register(): void {
		add_filter( 'woocommerce_get_query_vars', array( $this, 'add_query_var' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_menu_item' ) );
		add_filter( 'woocommerce_endpoint_' . $this->slug . '_title', array( $this, 'title' ) );
		add_action( 'woocommerce_account_' . $this->slug . '_endpoint', array( $this, 'render' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_flush' ) );
	}

	/**
	 * Register the endpoint with WooCommerce so it adds the rewrite rule.
	 *
	 * @param array<string,string> $vars Endpoint query vars.
	 * @return array<string,string>
	 */
	public function add_query_var( array $vars ): array {
		$vars[ $this->slug ] = $this->slug;
		return $vars;
	}

	/**
	 * Place the tab before Log out.
	 *
	 * @param array<string,string> $items Menu items.
	 * @return array<string,string>
	 */
	public function add_menu_item( array $items ): array {
		$logout = $items['customer-logout'] ?? null;
		unset( $items['customer-logout'] );
		$items[ $this->slug ] = $this->title();
		if ( null !== $logout ) {
			$items['customer-logout'] = $logout;
		}
		return $items;
	}

	/**
	 * Page title for the endpoint.
	 */
	public function title(): string {
		return (string) ( $this->label )();
	}

	/**
	 * Output the tab content.
	 */
	public function render(): void {
		echo '<div class="wub-account-tab wub-account-tab--' . esc_attr( $this->slug ) . '">';
		( $this->render )();
		echo '</div>';
	}

	/**
	 * Flush rewrite rules once after a module was switched on or off.
	 */
	public function maybe_flush(): void {
		if ( '1' === get_option( self::FLUSH_OPTION ) ) {
			delete_option( self::FLUSH_OPTION );
			flush_rewrite_rules( false );
		}
	}
}
