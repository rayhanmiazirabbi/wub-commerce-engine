<?php
/**
 * Plugin bootstrap.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Core;

use WubEngine\Admin\ModuleManager;
use WubEngine\Emails\EmailPreview;
use WubEngine\Modules\BackInStock\BackInStock;
use WubEngine\Modules\CartExtras\CartExtras;
use WubEngine\Modules\CheckoutEditor\CheckoutEditor;
use WubEngine\Modules\MultistepCheckout\MultistepCheckout;
use WubEngine\Modules\Compare\Compare;
use WubEngine\Modules\Diagnostics\Diagnostics;
use WubEngine\Modules\InstantSearch\InstantSearch;
use WubEngine\Modules\ProductInfo\ProductInfo;
use WubEngine\Modules\ProductQA\ProductQA;
use WubEngine\Modules\Promotions\Promotions;
use WubEngine\Modules\QuickBuy\QuickBuy;
use WubEngine\Modules\RecentlyViewed\RecentlyViewed;
use WubEngine\Modules\Reviews\Reviews;
use WubEngine\Modules\Swatches\Swatches;
use WubEngine\Modules\CheckoutExperiment\CheckoutExperiment;
use WubEngine\Modules\Configurator\Configurator;
use WubEngine\Modules\StoreApp\StoreApp;
use WubEngine\Modules\Wishlist\Wishlist;

defined( 'ABSPATH' ) || exit;

/**
 * Boots the engine and its modules.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Module on/off state.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Module registry.
	 *
	 * @var ModuleRegistry
	 */
	private ModuleRegistry $registry;

	/**
	 * Shared instance.
	 */
	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	/**
	 * Build the settings and registry.
	 */
	private function __construct() {
		$this->settings = new Settings();
		$this->registry = new ModuleRegistry( $this->settings );
	}

	/**
	 * Module registry accessor.
	 */
	public function registry(): ModuleRegistry {
		return $this->registry;
	}

	/**
	 * Register modules, then hook the enabled ones.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		$this->registry->add( new BackInStock( $this->settings ) );
		$this->registry->add( new CartExtras( $this->settings ) );
		$this->registry->add( new CheckoutEditor( $this->settings ) );
		$this->registry->add( new Compare( $this->settings ) );
		$this->registry->add( new Diagnostics( $this->settings ) );
		$this->registry->add( new InstantSearch( $this->settings ) );
		$this->registry->add( new MultistepCheckout( $this->settings ) );
		$this->registry->add( new ProductInfo( $this->settings ) );
		$this->registry->add( new ProductQA( $this->settings ) );
		$this->registry->add( new Promotions( $this->settings ) );
		$this->registry->add( new QuickBuy( $this->settings ) );
		$this->registry->add( new RecentlyViewed( $this->settings ) );
		$this->registry->add( new Reviews( $this->settings ) );
		$this->registry->add( new Swatches( $this->settings ) );
		$this->registry->add( new CheckoutExperiment( $this->settings ) );
		$this->registry->add( new Configurator( $this->settings ) );
		$this->registry->add( new StoreApp( $this->settings ) );
		$this->registry->add( new Wishlist( $this->settings ) );

		/**
		 * Register engine modules.
		 *
		 * @param ModuleRegistry $registry Add modules with $registry->add().
		 * @param Settings       $settings Pass to module constructors.
		 */
		do_action( 'wub_engine_register_modules', $this->registry, $this->settings );

		$this->registry->boot();

		if ( is_admin() ) {
			( new ModuleManager( $this->registry ) )->register();
			( new EmailPreview() )->register();
		}
	}
}
