<?php
/**
 * WP-CLI commands for the external search engine.
 *
 * Usage: `wp wub-engine search status` and `wp wub-engine search reindex [--batch=200]`.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Search CLI.
 */
final class Cli {

	/**
	 * Register the commands.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'wub-engine search', self::class );
		}
	}

	/**
	 * Check the configured engine answers.
	 *
	 * @param string[] $args Positional args (unused).
	 */
	public function status( array $args = array() ): void {
		unset( $args );
		$adapter = ExternalSearch::adapter();
		if ( null === $adapter ) {
			\WP_CLI::error( 'No external search configured (WUB_ENGINE_SEARCH is missing or invalid).' );
		}
		if ( ! $adapter->ping() ) {
			\WP_CLI::error( $adapter->name() . ' did not answer.' );
		}
		\WP_CLI::success( $adapter->name() . ' is reachable.' );
	}

	/**
	 * Rebuild the index from published, visible products.
	 *
	 * ## OPTIONS
	 *
	 * [--batch=<n>]
	 * : Products per request. Default 200.
	 *
	 * @param string[]             $args       Positional args (unused).
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function reindex( array $args = array(), array $assoc_args = array() ): void {
		unset( $args );
		$adapter = ExternalSearch::adapter();
		if ( null === $adapter ) {
			\WP_CLI::error( 'No external search configured (WUB_ENGINE_SEARCH is missing or invalid).' );
		}
		$batch = max( 1, min( 1000, (int) ( $assoc_args['batch'] ?? 200 ) ) );
		$count = ExternalSearch::reindex( $adapter, $batch, static fn( int $n ) => \WP_CLI::log( "$n indexed" ) );
		if ( $count < 0 ) {
			\WP_CLI::error( 'Reindex failed: the engine rejected a request.' );
		}
		\WP_CLI::success( "Indexed $count products." );
	}
}
