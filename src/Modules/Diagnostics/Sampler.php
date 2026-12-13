<?php
/**
 * Measures a sampled request at shutdown.
 *
 * Costs nothing on requests that are not sampled: one random draw. It records timing, memory, query
 * count, which assets were printed and, for REST calls, the route. Query strings are never stored.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Request sampler.
 */
final class Sampler {

	/**
	 * REST route of the current request, if any.
	 *
	 * @var string
	 */
	private string $route = '';

	/**
	 * Constructor.
	 *
	 * @param SampleStore $store Storage.
	 */
	public function __construct( private SampleStore $store ) {}

	/**
	 * Hook in.
	 */
	public function register(): void {
		add_filter( 'rest_post_dispatch', array( $this, 'note_route' ), 10, 3 );
		add_action( 'shutdown', array( $this, 'maybe_sample' ), 9999 );
	}

	/**
	 * Remember the matched REST route.
	 *
	 * @param mixed            $result  Response.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function note_route( $result, $server, \WP_REST_Request $request ) {
		unset( $server );
		$this->route = $request->get_route();
		return $result;
	}

	/**
	 * Decide, measure and store.
	 */
	public function maybe_sample(): void {
		if ( is_admin() || wp_doing_cron() || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$rate = $this->store->rate();
		if ( $rate <= 0.0 || wp_rand( 1, 10000 ) > (int) round( $rate * 100 ) ) {
			return;
		}

		global $wpdb;
		$start = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime( true );
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '/';
		$rest  = defined( 'REST_REQUEST' ) && REST_REQUEST;

		$this->store->add(
			array(
				't'      => time(),
				'kind'   => $rest ? 'rest' : 'page',
				'path'   => $rest ? $this->route : (string) $uri,
				'ms'     => round( ( microtime( true ) - $start ) * 1000, 1 ),
				'mem'    => memory_get_peak_usage( true ),
				'q'      => (int) $wpdb->num_queries,
				'assets' => $rest ? array() : AssetWeights::measure(),
			)
		);
	}
}
