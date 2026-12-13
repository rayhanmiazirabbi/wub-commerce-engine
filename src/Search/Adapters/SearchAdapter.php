<?php
/**
 * Contract for an external search engine.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search\Adapters;

defined( 'ABSPATH' ) || exit;

/**
 * External search engine.
 */
interface SearchAdapter {

	/**
	 * Engine name, for cache keys and status output.
	 */
	public function name(): string;

	/**
	 * Matching product ids, best first.
	 *
	 * @param string $term  Already normalised term.
	 * @param int    $limit Maximum ids.
	 * @return int[]|null Null when the engine could not answer, so the caller can fall back.
	 */
	public function search_ids( string $term, int $limit ): ?array;

	/**
	 * Create the index or collection if it does not exist.
	 */
	public function ensure_index(): bool;

	/**
	 * Add or replace documents.
	 *
	 * @param array<int,array{id:int,title:string,sku:string,search_text:string}> $documents Documents.
	 */
	public function upsert( array $documents ): bool;

	/**
	 * Remove one product.
	 *
	 * @param int $id Product id.
	 */
	public function delete( int $id ): bool;

	/**
	 * Whether the engine answers.
	 */
	public function ping(): bool;
}
