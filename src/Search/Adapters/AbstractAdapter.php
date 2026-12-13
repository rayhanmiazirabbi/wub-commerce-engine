<?php
/**
 * Shared HTTP plumbing for search adapters.
 *
 * The engine address and credentials come from the WUB_ENGINE_SEARCH constant in wp-config.php,
 * set by the site owner, so they are trusted and never stored in the database.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search\Adapters;

defined( 'ABSPATH' ) || exit;

/**
 * Base class for adapters.
 */
abstract class AbstractAdapter implements SearchAdapter {

	private const SEARCH_TIMEOUT = 2;
	private const WRITE_TIMEOUT  = 15;

	/**
	 * Constructor.
	 *
	 * @param string               $url    Base URL without trailing slash.
	 * @param string               $index  Index or collection name.
	 * @param array<string,string> $config Full configuration (credentials).
	 */
	public function __construct( protected string $url, protected string $index, protected array $config = array() ) {
		$this->url = untrailingslashit( $url );
	}

	/**
	 * Headers carrying credentials.
	 *
	 * @return array<string,string>
	 */
	abstract protected function auth_headers(): array;

	/**
	 * Send a request.
	 *
	 * @param string $method  HTTP method.
	 * @param string $path    Path and query, starting with a slash.
	 * @param mixed  $body    JSON-encoded unless it is already a string.
	 * @param bool   $search  Use the short search timeout.
	 * @param string $type    Content type for the body.
	 * @return array{code:int,body:mixed,raw:string}|null Null on transport failure.
	 */
	protected function request( string $method, string $path, mixed $body = null, bool $search = false, string $type = 'application/json' ): ?array {
		$args = array(
			'method'  => $method,
			'timeout' => $search ? self::SEARCH_TIMEOUT : self::WRITE_TIMEOUT,
			'headers' => array_merge( array( 'Content-Type' => $type ), $this->auth_headers() ),
		);
		if ( null !== $body ) {
			$args['body'] = is_string( $body ) ? $body : wp_json_encode( $body );
		}

		$response = wp_remote_request( $this->url . $path, $args );
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$raw = (string) wp_remote_retrieve_body( $response );

		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => json_decode( $raw, true ),
			'raw'  => $raw,
		);
	}

	/**
	 * Whether a response is a 2xx.
	 *
	 * @param array{code:int,body:mixed,raw:string}|null $response Response.
	 */
	protected function ok( ?array $response ): bool {
		return null !== $response && $response['code'] >= 200 && $response['code'] < 300;
	}
}
