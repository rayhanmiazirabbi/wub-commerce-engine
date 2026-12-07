<?php
/**
 * Contract every engine module implements.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Contract every engine module implements.
 */
interface ModuleInterface {

	/** Stable slug used as the settings key. */
	public function id(): string;

	/** Human name shown in the module manager. */
	public function label(): string;

	/** One-line description shown in the module manager. */
	public function description(): string;

	/** Measured (not guessed) front-end JS weight in KB, gzipped. 0 when the module ships no JS. */
	public function js_weight_kb(): float;

	/** Whether the "Optimised" preset turns this module on. */
	public function optimised_default(): bool;

	/**
	 * Whether a module is switched on.
	 */
	public function is_enabled(): bool;

	/** Hooks only. Called solely when the module is enabled. */
	public function register(): void;

	/** Per-request check: does this page need the module's assets? */
	public function should_load_assets(): bool;

	/** Create tables, options and schedules. Runs when the module is switched on. */
	public function activate(): void;

	/** Unschedule jobs. Runs when the module is switched off. */
	public function deactivate(): void;
}
