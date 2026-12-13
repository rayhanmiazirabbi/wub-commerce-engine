<?php
/**
 * Capped store of performance samples.
 *
 * One non-autoloaded option holding at most MAX samples from the last 24 hours, so it costs nothing
 * on requests that are not sampled and never grows without bound.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Sample storage.
 */
final class SampleStore {

	public const OPTION = 'wub_engine_diag_samples';
	public const BOOST  = 'wub_engine_diag_boost_until';
	public const MAX    = 500;
	public const WINDOW = DAY_IN_SECONDS;

	/**
	 * Stored samples, newest last.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * Add one sample, dropping the old.
	 *
	 * @param array<string,mixed> $sample Sample.
	 */
	public function add( array $sample ): void {
		$cutoff  = time() - self::WINDOW;
		$samples = array_filter( $this->all(), static fn( $s ): bool => (int) ( $s['t'] ?? 0 ) >= $cutoff );

		$samples[] = $sample;
		update_option( self::OPTION, array_slice( array_values( $samples ), -self::MAX ), false );
	}

	/**
	 * Delete every sample.
	 */
	public function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Sampling percentage for this request: 1 by default, 100 while a boost is running.
	 */
	public function rate(): float {
		if ( (int) get_option( self::BOOST, 0 ) > time() ) {
			return 100.0;
		}
		/**
		 * Share of front-end and REST requests to sample, in percent (0 to 100).
		 *
		 * @param float $percent Default 1.
		 */
		return max( 0.0, min( 100.0, (float) apply_filters( 'wub_engine_diagnostics_rate', 1.0 ) ) );
	}

	/**
	 * Sample every request for a while, for low-traffic and staging sites.
	 *
	 * @param int $minutes Minutes.
	 */
	public function boost( int $minutes ): void {
		update_option( self::BOOST, time() + max( 1, $minutes ) * MINUTE_IN_SECONDS, false );
	}

	/**
	 * Remove all diagnostics data.
	 */
	public function purge(): void {
		delete_option( self::OPTION );
		delete_option( self::BOOST );
	}
}
