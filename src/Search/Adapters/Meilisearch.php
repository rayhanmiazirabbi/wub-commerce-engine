<?php
/**
 * Meilisearch adapter.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search\Adapters;

defined( 'ABSPATH' ) || exit;

/**
 * Meilisearch (config: url, key, index).
 */
final class Meilisearch extends AbstractAdapter {

	/**
	 * Engine name.
	 */
	public function name(): string {
		return 'meilisearch';
	}

	/**
	 * Bearer key, when one is set.
	 *
	 * @return array<string,string>
	 */
	protected function auth_headers(): array {
		$key = $this->config['key'] ?? '';
		return '' !== $key ? array( 'Authorization' => 'Bearer ' . $key ) : array();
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
			'/indexes/' . rawurlencode( $this->index ) . '/search',
			array(
				'q'                    => $term,
				'limit'                => $limit,
				'attributesToRetrieve' => array( 'id' ),
			),
			true
		);
		if ( ! $this->ok( $response ) || ! is_array( $response['body']['hits'] ?? null ) ) {
			return null;
		}
		return array_values( array_map( static fn( $hit ): int => (int) ( $hit['id'] ?? 0 ), $response['body']['hits'] ) );
	}

	/**
	 * Set searchable attributes. Meilisearch creates the index on first write.
	 */
	public function ensure_index(): bool {
		return $this->ok(
			$this->request(
				'PATCH',
				'/indexes/' . rawurlencode( $this->index ) . '/settings',
				array( 'searchableAttributes' => array( 'title', 'sku', 'search_text' ) )
			)
		);
	}

	/**
	 * Add or replace documents.
	 *
	 * @param array<int,array<string,mixed>> $documents Documents.
	 */
	public function upsert( array $documents ): bool {
		return $this->ok( $this->request( 'POST', '/indexes/' . rawurlencode( $this->index ) . '/documents?primaryKey=id', array_values( $documents ) ) );
	}

	/**
	 * Remove one product.
	 *
	 * @param int $id Product id.
	 */
	public function delete( int $id ): bool {
		return $this->ok( $this->request( 'DELETE', '/indexes/' . rawurlencode( $this->index ) . '/documents/' . $id ) );
	}

	/**
	 * Health check.
	 */
	public function ping(): bool {
		$response = $this->request( 'GET', '/health', null, true );
		return $this->ok( $response ) && 'available' === ( $response['body']['status'] ?? '' );
	}
}
