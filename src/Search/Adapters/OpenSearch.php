<?php
/**
 * OpenSearch (and Elasticsearch-compatible) adapter.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search\Adapters;

defined( 'ABSPATH' ) || exit;

/**
 * OpenSearch (config: url, index, and either username + password, or key for an API key).
 */
final class OpenSearch extends AbstractAdapter {

	/**
	 * Engine name.
	 */
	public function name(): string {
		return 'opensearch';
	}

	/**
	 * Basic auth or API key header.
	 *
	 * @return array<string,string>
	 */
	protected function auth_headers(): array {
		if ( ! empty( $this->config['username'] ) ) {
			return array( 'Authorization' => 'Basic ' . base64_encode( $this->config['username'] . ':' . ( $this->config['password'] ?? '' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth encoding.
		}
		if ( ! empty( $this->config['key'] ) ) {
			return array( 'Authorization' => 'ApiKey ' . $this->config['key'] );
		}
		return array();
	}

	/**
	 * Search.
	 *
	 * @param string $term  Normalised term.
	 * @param int    $limit Maximum ids.
	 * @return int[]|null
	 */
	public function search_ids( string $term, int $limit ): ?array {
		$response = $this->request(
			'POST',
			'/' . rawurlencode( $this->index ) . '/_search',
			array(
				'size'    => $limit,
				'_source' => false,
				'query'   => array(
					'multi_match' => array(
						'query'     => $term,
						'fields'    => array( 'sku^4', 'title^3', 'search_text' ),
						'fuzziness' => 'AUTO',
					),
				),
			),
			true
		);
		if ( ! $this->ok( $response ) || ! is_array( $response['body']['hits']['hits'] ?? null ) ) {
			return null;
		}
		return array_values( array_map( static fn( $hit ): int => (int) ( $hit['_id'] ?? 0 ), $response['body']['hits']['hits'] ) );
	}

	/**
	 * Create the index when missing.
	 */
	public function ensure_index(): bool {
		$existing = $this->request( 'HEAD', '/' . rawurlencode( $this->index ), null, true );
		if ( $this->ok( $existing ) ) {
			return true;
		}
		return $this->ok(
			$this->request(
				'PUT',
				'/' . rawurlencode( $this->index ),
				array(
					'mappings' => array(
						'properties' => array(
							'title'       => array( 'type' => 'text' ),
							'sku'         => array( 'type' => 'text' ),
							'search_text' => array( 'type' => 'text' ),
						),
					),
				)
			)
		);
	}

	/**
	 * Add or replace documents with the bulk API.
	 *
	 * @param array<int,array<string,mixed>> $documents Documents.
	 */
	public function upsert( array $documents ): bool {
		$lines = array();
		foreach ( $documents as $document ) {
			$lines[] = wp_json_encode( array( 'index' => array( '_id' => (string) $document['id'] ) ) );
			unset( $document['id'] );
			$lines[] = wp_json_encode( $document );
		}
		$response = $this->request( 'POST', '/' . rawurlencode( $this->index ) . '/_bulk', implode( "\n", $lines ) . "\n", false, 'application/x-ndjson' );

		return $this->ok( $response ) && empty( $response['body']['errors'] );
	}

	/**
	 * Remove one product.
	 *
	 * @param int $id Product id.
	 */
	public function delete( int $id ): bool {
		return $this->ok( $this->request( 'DELETE', '/' . rawurlencode( $this->index ) . '/_doc/' . $id ) );
	}

	/**
	 * Health check.
	 */
	public function ping(): bool {
		return $this->ok( $this->request( 'GET', '/_cluster/health', null, true ) );
	}
}
