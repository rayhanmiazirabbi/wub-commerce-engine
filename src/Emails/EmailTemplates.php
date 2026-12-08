<?php
/**
 * Engine email content, shared by the real send path and the admin preview so both always match.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Email template registry.
 */
final class EmailTemplates {

	public const BACK_IN_STOCK = 'back-in-stock';

	/**
	 * Templates that can be previewed: id => label.
	 *
	 * @return array<string,string>
	 */
	public static function all(): array {
		return array(
			self::BACK_IN_STOCK => __( 'Back in stock', 'wub-commerce-engine' ),
		);
	}

	/**
	 * Subject and unwrapped HTML body for a template.
	 *
	 * @param string      $id      Template id.
	 * @param \WC_Product $product Product the email is about.
	 * @return array{subject:string,body:string}|null Null for an unknown template.
	 */
	public static function content( string $id, \WC_Product $product ): ?array {
		if ( self::BACK_IN_STOCK !== $id ) {
			return null;
		}
		return array(
			/* translators: %s: product name */
			'subject' => sprintf( __( '%s is back in stock', 'wub-commerce-engine' ), $product->get_name() ),
			'body'    => sprintf(
				'<p>%1$s</p><p><a href="%2$s">%3$s</a></p><p>%4$s</p>',
				/* translators: %s: product name */
				esc_html( sprintf( __( 'Good news: %s is available again.', 'wub-commerce-engine' ), $product->get_name() ) ),
				esc_url( $product->get_permalink() ),
				esc_html__( 'View the product', 'wub-commerce-engine' ),
				esc_html__( 'You asked us to tell you once. This is the only email about it.', 'wub-commerce-engine' )
			),
		);
	}

	/**
	 * Subject and full HTML (wrapped in the store's email template) for a template.
	 *
	 * @param string      $id      Template id.
	 * @param \WC_Product $product Product the email is about.
	 * @return array{subject:string,html:string}|null
	 */
	public static function message( string $id, \WC_Product $product ): ?array {
		$content = self::content( $id, $product );
		if ( null === $content ) {
			return null;
		}
		return array(
			'subject' => $content['subject'],
			'html'    => WC()->mailer()->wrap_message( $content['subject'], $content['body'] ),
		);
	}

	/**
	 * Send a template through WooCommerce's mailer.
	 *
	 * @param string      $id      Template id.
	 * @param string      $to      Recipient.
	 * @param \WC_Product $product Product the email is about.
	 * @param string      $prefix  Optional subject prefix, used to mark test sends.
	 */
	public static function send( string $id, string $to, \WC_Product $product, string $prefix = '' ): bool {
		$message = self::message( $id, $product );
		return null !== $message && (bool) WC()->mailer()->send( $to, $prefix . $message['subject'], $message['html'] );
	}
}
