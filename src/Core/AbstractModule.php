<?php
/**
 * Shared module behaviour: settings lookup and conditional asset loading.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Shared module behaviour.
 */
abstract class AbstractModule implements ModuleInterface {

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Module on/off state.
	 */
	public function __construct( protected Settings $settings ) {}

	/**
	 * Whether a module is switched on.
	 */
	public function is_enabled(): bool {
		return $this->settings->is_enabled( $this->id() );
	}

	/**
	 * Gzipped JS weight in KB.
	 */
	public function js_weight_kb(): float {
		return 0.0;
	}

	/**
	 * Whether the Optimised preset enables it.
	 */
	public function optimised_default(): bool {
		return false;
	}

	/**
	 * Whether this request needs the assets.
	 */
	public function should_load_assets(): bool {
		return false;
	}

	/**
	 * Run when switched on.
	 */
	public function activate(): void {}

	/**
	 * Run when switched off.
	 */
	public function deactivate(): void {}

	/** Enqueue the module's scripts and styles. Only called when should_load_assets() is true. */
	protected function enqueue_assets(): void {}

	/**
	 * Hook asset enqueueing. Call from register() in modules that ship assets.
	 */
	protected function hook_assets(): void {
		add_action(
			'wp_enqueue_scripts',
			function (): void {
				if ( $this->should_load_assets() ) {
					$this->enqueue_assets();
				}
			}
		);
	}
}
