<?php
/**
 * Typesense adapter.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search\Adapters;

defined( 'ABSPATH' ) || exit;

/**
 * Typesense (config: url, key, index = collection name).
 */
final class Typesense extends AbstractAdapter {

	/**
	 * Engine name.
	 */
	public function name(): string {
		return 'typesense';
	}

	/**
	 * API key header.
	 *
	 * @return array<string,string>
	 */
	protected function auth_headers(): array {
		return array( 'X-TYPESENSE-API-KEY' => $this->config['key'] ?? '' );
	}

	/**
	 * Search. Typesense ids are strings.
	 *
	 * @param string $term  Normalised term.
	 * @param int    $limit Maximum ids.
	 * @return int[]|null
	 */
	public function search_ids( string $term, int $limit ): ?array {
		$query    = '?' . http_build_query(
			array(
				'q'              => $term,
				'query_by'       => 'title,sku,search_text',
				'per_page'       => $limit,
				'include_fields' => 'id',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		$response = $this->request( 'GET', '/collections/' . rawurlencode( $this->index ) . '/documents/search' . $query, null, true );
		if ( ! $this->ok( $response ) || ! is_array( $response['body']['hits'] ?? null ) ) {
			return null;
		}
		return array_values( array_map( static fn( $hit ): int => (int) ( $hit['document']['id'] ?? 0 ), $response['body']['hits'] ) );
	}

	/**
	 * Create the collection when missing.
	 */
	public function ensure_index(): bool {
		$existing = $this->request( 'GET', '/collections/' . rawurlencode( $this->index ), null, true );
		if ( $this->ok( $existing ) ) {
			return true;
		}
		return $this->ok(
			$this->request(
				'POST',
				'/collections',
				array(
					'name'   => $this->index,
					'fields' => array(
						array(
							'name' => 'title',
							'type' => 'string',
						),
						array(
							'name'     => 'sku',
							'type'     => 'string',
							'optional' => true,
						),
						array(
							'name' => 'search_text',
							'type' => 'string',
						),
					),
				)
			)
		);
	}

	/**
	 * Add or replace documents through the JSONL import endpoint.
	 *
	 * @param array<int,array<string,mixed>> $documents Documents.
	 */
	public function upsert( array $documents ): bool {
		$lines = array();
		foreach ( $documents as $document ) {
			$document['id'] = (string) $document['id'];
			$lines[]        = wp_json_encode( $document );
		}
		$response = $this->request( 'POST', '/collections/' . rawurlencode( $this->index ) . '/documents/import?action=upsert', implode( "\n", $lines ), false, 'text/plain' );
		// The import endpoint answers 200 with one JSON line per document, each with its own success flag.
		return $this->ok( $response ) && ! str_contains( $response['raw'], '"success":false' );
	}

	/**
	 * Remove one product.
	 *
	 * @param int $id Product id.
	 */
	public function delete( int $id ): bool {
		return $this->ok( $this->request( 'DELETE', '/collections/' . rawurlencode( $this->index ) . '/documents/' . $id ) );
	}

	/**
	 * Health check.
	 */
	public function ping(): bool {
		$response = $this->request( 'GET', '/health', null, true );
		return $this->ok( $response ) && true === ( $response['body']['ok'] ?? false );
	}
}
