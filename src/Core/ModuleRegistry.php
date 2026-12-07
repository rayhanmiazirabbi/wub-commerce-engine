<?php
/**
 * Holds every module, registers the enabled ones, and applies on/off changes.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Holds every module and applies on/off changes.
 */
final class ModuleRegistry {

	public const PRESET_NONE      = 'none';
	public const PRESET_ALL       = 'all';
	public const PRESET_OPTIMISED = 'optimised';

	/**
	 * Registered modules.
	 *
	 * @var array<string,ModuleInterface>
	 */
	private array $modules = array();

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Module on/off state.
	 */
	public function __construct( private Settings $settings ) {}

	/**
	 * Add a module.
	 *
	 * @param ModuleInterface $module Module to register.
	 */
	public function add( ModuleInterface $module ): void {
		$this->modules[ $module->id() ] = $module;
	}

	/**
	 * All registered modules.
	 *
	 * @return array<string,ModuleInterface>
	 */
	public function all(): array {
		return $this->modules;
	}

	/** Register hooks for enabled modules only; disabled modules add nothing. */
	public function boot(): void {
		foreach ( $this->modules as $module ) {
			if ( $module->is_enabled() ) {
				$module->register();
			}
		}
	}

	/**
	 * Resolve a preset to a module id => enabled map.
	 *
	 * @param string $preset One of the PRESET_* constants.
	 * @return array<string,bool>
	 */
	public function preset_state( string $preset ): array {
		$state = array();
		foreach ( $this->modules as $id => $module ) {
			$state[ $id ] = match ( $preset ) {
				self::PRESET_ALL       => true,
				self::PRESET_OPTIMISED => $module->optimised_default(),
				default                => false,
			};
		}
		return $state;
	}

	/**
	 * Persist a new state and run activate()/deactivate() for modules that changed.
	 *
	 * @param array<string,bool> $new_state Module id => enabled.
	 */
	public function apply( array $new_state ): void {
		$previous = $this->settings->all();
		$this->settings->save( $new_state, array_keys( $this->modules ) );

		foreach ( $this->modules as $id => $module ) {
			$was = $previous[ $id ] ?? false;
			$now = $this->settings->is_enabled( $id );
			if ( $now && ! $was ) {
				$module->activate();
			} elseif ( ! $now && $was ) {
				$module->deactivate();
			}
		}
	}
}
