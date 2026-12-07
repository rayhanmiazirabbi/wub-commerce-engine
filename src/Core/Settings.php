<?php
/**
 * Module on/off state, stored in one small autoloaded option.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Module on/off state, stored in one small autoloaded option.
 */
final class Settings {

	public const OPTION = 'wub_engine_modules';

	/**
	 * Cached state.
	 *
	 * @var array<string,bool>|null
	 */
	private ?array $cache = null;

	/**
	 * All stored module states.
	 *
	 * @return array<string,bool> Module id => enabled.
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = array();
			foreach ( is_array( $stored ) ? $stored : array() as $id => $on ) {
				$this->cache[ (string) $id ] = (bool) $on;
			}
		}
		return $this->cache;
	}

	/**
	 * Whether a module is switched on.
	 *
	 * @param string $id Module id.
	 */
	public function is_enabled( string $id ): bool {
		return $this->all()[ $id ] ?? false;
	}

	/**
	 * Replace the stored state. Unknown module ids are dropped.
	 *
	 * @param array<string,bool> $state     Module id => enabled.
	 * @param string[]           $known_ids Ids of registered modules.
	 */
	public function save( array $state, array $known_ids ): void {
		$clean = array();
		foreach ( $known_ids as $id ) {
			$clean[ $id ] = ! empty( $state[ $id ] );
		}
		update_option( self::OPTION, $clean, true );
		$this->cache = $clean;
	}
}
