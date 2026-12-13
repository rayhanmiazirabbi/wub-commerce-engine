<?php
/**
 * Fixed-window rate limiter keyed on the connecting address.
 *
 * Uses REMOTE_ADDR by default: forwarded-for headers are client-controlled and would let callers dodge the limit.
 * Behind a reverse proxy or CDN every visitor shares the proxy's address, so a site can name ONE header its
 * proxy sets (for example `HTTP_CF_CONNECTING_IP`) through the `wub_engine_client_ip_header` filter. That header
 * is read only when the request really came from the proxy range given to `wub_engine_trusted_proxies`.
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
		$addr  = $this->client_address();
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
	 * Address to count against.
	 *
	 * The forwarded header is honoured only when REMOTE_ADDR is on the trusted-proxy list, so a visitor
	 * who reaches the origin directly cannot pick their own bucket.
	 */
	private function client_address(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Server variable holding the real client address, set by a proxy you control. Empty: ignore proxies.
		 *
		 * @param string $header Server variable name, e.g. HTTP_CF_CONNECTING_IP.
		 */
		$header = (string) apply_filters( 'wub_engine_client_ip_header', '' );
		if ( '' === $header || ! isset( $_SERVER[ $header ] ) ) {
			return $remote;
		}

		/**
		 * Exact proxy addresses allowed to set that header. Empty: header is never trusted.
		 *
		 * @param string[] $proxies Proxy addresses.
		 */
		$proxies = (array) apply_filters( 'wub_engine_trusted_proxies', array() );
		if ( ! in_array( $remote, $proxies, true ) ) {
			return $remote;
		}

		$forwarded = sanitize_text_field( wp_unslash( (string) $_SERVER[ $header ] ) );
		return false !== filter_var( $forwarded, FILTER_VALIDATE_IP ) ? $forwarded : $remote;
	}

	/**
	 * Seconds until the current window ends.
	 */
	public function retry_after(): int {
		return $this->window - ( time() % $this->window );
	}
}
