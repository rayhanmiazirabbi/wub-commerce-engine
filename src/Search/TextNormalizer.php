<?php
/**
 * Search text normalisation, including Bengali.
 *
 * Applied to both indexed text and queries sent to an external engine, so the two always agree:
 * Unicode NFC, Bengali digits to ASCII (so "৫০০" finds "500" and SKUs), zero-width joiner and
 * non-joiner removed (keyboards insert them inconsistently inside conjuncts), case folded and
 * whitespace collapsed.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Text normaliser.
 */
final class TextNormalizer {

	private const DIGITS = array(
		'০' => '0',
		'১' => '1',
		'২' => '2',
		'৩' => '3',
		'৪' => '4',
		'৫' => '5',
		'৬' => '6',
		'৭' => '7',
		'৮' => '8',
		'৯' => '9',
	);

	/**
	 * Normalise text for matching.
	 *
	 * @param string $text Raw text.
	 */
	public static function normalize( string $text ): string {
		if ( class_exists( \Normalizer::class ) ) {
			$composed = \Normalizer::normalize( $text, \Normalizer::FORM_C );
			if ( is_string( $composed ) ) {
				$text = $composed;
			}
		}
		$text = strtr( $text, self::DIGITS );
		$text = str_replace( array( "\u{200C}", "\u{200D}" ), '', $text );
		$text = preg_replace( '/\s+/u', ' ', $text ) ?? $text;

		return mb_strtolower( trim( $text ) );
	}
}
