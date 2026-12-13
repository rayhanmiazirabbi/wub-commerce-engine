<?php
/**
 * Summaries over stored samples. Pure functions, no WordPress calls.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Sample statistics.
 */
final class Stats {

	/**
	 * Percentile by nearest rank.
	 *
	 * @param float[] $values  Values.
	 * @param float   $percent 0 to 100.
	 */
	public static function percentile( array $values, float $percent ): float {
		if ( ! $values ) {
			return 0.0;
		}
		sort( $values );
		$rank = (int) ceil( ( $percent / 100 ) * count( $values ) );
		return (float) $values[ max( 0, min( count( $values ) - 1, $rank - 1 ) ) ];
	}

	/**
	 * Headline numbers for page samples.
	 *
	 * @param array<int,array<string,mixed>> $samples Samples.
	 * @return array{count:int,median:float,p95:float,max:float,mem_mb:float,queries:float}
	 */
	public static function summary( array $samples ): array {
		$ms = array_map( static fn( $s ): float => (float) $s['ms'], $samples );
		return array(
			'count'   => count( $samples ),
			'median'  => self::percentile( $ms, 50 ),
			'p95'     => self::percentile( $ms, 95 ),
			'max'     => $ms ? max( $ms ) : 0.0,
			'mem_mb'  => $samples ? (float) ( max( array_map( static fn( $s ): int => (int) $s['mem'], $samples ) ) / MB_IN_BYTES ) : 0.0,
			'queries' => $samples ? (float) ( array_sum( array_map( static fn( $s ): int => (int) $s['q'], $samples ) ) / count( $samples ) ) : 0.0,
		);
	}

	/**
	 * Median response time per hour for the last 24 hours, oldest first.
	 *
	 * @param array<int,array<string,mixed>> $samples Samples.
	 * @param int                            $now     Current time.
	 * @return array<int,array{hour:int,count:int,median:float}> Keyed by hours ago (23 to 0).
	 */
	public static function hourly( array $samples, int $now ): array {
		$buckets = array();
		foreach ( $samples as $s ) {
			$ago = (int) floor( ( $now - (int) $s['t'] ) / HOUR_IN_SECONDS );
			if ( $ago >= 0 && $ago < 24 ) {
				$buckets[ $ago ][] = (float) $s['ms'];
			}
		}
		$out = array();
		for ( $ago = 23; $ago >= 0; $ago-- ) {
			$out[] = array(
				'hour'   => $ago,
				'count'  => count( $buckets[ $ago ] ?? array() ),
				'median' => self::percentile( $buckets[ $ago ] ?? array(), 50 ),
			);
		}
		return $out;
	}

	/**
	 * Average files and gzipped bytes per page by asset category.
	 *
	 * @param array<int,array<string,mixed>> $samples Page samples.
	 * @return array<string,array{files:float,gz_kb:float}>
	 */
	public static function assets( array $samples ): array {
		$sum = array();
		foreach ( $samples as $s ) {
			foreach ( (array) ( $s['assets'] ?? array() ) as $category => $a ) {
				$sum[ $category ]['n']  = ( $sum[ $category ]['n'] ?? 0 ) + (int) $a['n'];
				$sum[ $category ]['gz'] = ( $sum[ $category ]['gz'] ?? 0 ) + (int) $a['gz'];
			}
		}
		$out   = array();
		$pages = max( 1, count( $samples ) );
		foreach ( $sum as $category => $a ) {
			$out[ $category ] = array(
				'files' => (float) ( $a['n'] / $pages ),
				'gz_kb' => (float) ( $a['gz'] / $pages / KB_IN_BYTES ),
			);
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Slowest REST routes by worst time.
	 *
	 * @param array<int,array<string,mixed>> $samples REST samples.
	 * @param int                            $limit   Routes to return.
	 * @return array<int,array{route:string,count:int,median:float,max:float}>
	 */
	public static function routes( array $samples, int $limit = 10 ): array {
		$by = array();
		foreach ( $samples as $s ) {
			$by[ (string) $s['path'] ][] = (float) $s['ms'];
		}
		$rows = array();
		foreach ( $by as $route => $times ) {
			$rows[] = array(
				'route'  => $route,
				'count'  => count( $times ),
				'median' => self::percentile( $times, 50 ),
				'max'    => max( $times ),
			);
		}
		usort( $rows, static fn( $a, $b ): int => $b['max'] <=> $a['max'] );
		return array_slice( $rows, 0, $limit );
	}
}
