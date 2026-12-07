<?php
/**
 * Fixed-window rate limiter keyed on the connecting address.
 *
 * Uses REMOTE_ADDR only: forwarded-for headers are client-controlled and would let callers dodge the limit.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\API;

defined( 'ABSPATH' ) || exit;

/**
 * Request counter per client and window.
 */
final class RateLimiter {

	/**
	 * Constructor.
	 *
	 * @param string $bucket Name of the protected endpoint.
	 * @param int    $limit  Requests allowed per window.
	 * @param int    $window Window length in seconds.
	 */
	public function __construct( private string $bucket, private int $limit, private int $window ) {}

	/**
	 * Count a request and report whether it is allowed.
	 */
	public function allow(): bool {
		$addr  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$slot  = (int) floor( time() / $this->window );
		$key   = 'wub_engine_rl_' . md5( $this->bucket . '|' . $addr . '|' . $slot );
		$count = (int) get_transient( $key );

		if ( $count >= $this->limit ) {
			return false;
		}
		set_transient( $key, $count + 1, $this->window );
		return true;
	}

	/**
	 * Seconds until the current window ends.
	 */
	public function retry_after(): int {
		return $this->window - ( time() % $this->window );
	}
}
