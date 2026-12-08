<?php
/**
 * Photo uploads on product reviews.
 *
 * Files arrive with the normal review form post. Each one is checked by real content (not the
 * browser's claimed type), re-encoded to drop EXIF data and anything appended to the image,
 * and saved as an attachment of the product. Photos only show once the review is approved;
 * moderators see them in the Comments screen. Deleting a review deletes its photos.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Reviews;

defined( 'ABSPATH' ) || exit;

/**
 * Review photo handling.
 */
final class ReviewPhotos {

	public const META = '_wub_review_photos';

	private const FIELD    = 'wub_review_photos';
	private const HANDLE   = 'wub-engine-review-photos';
	private const MAX      = 3;
	private const MAX_SIZE = 2097152; // 2 MB.
	private const MIMES    = array(
		'jpg|jpeg' => 'image/jpeg',
		'png'      => 'image/png',
		'webp'     => 'image/webp',
	);

	/**
	 * Hook everything.
	 */
	public function register(): void {
		add_filter( 'woocommerce_product_review_comment_form_args', array( $this, 'add_field' ) );
		add_action( 'comment_post', array( $this, 'handle_upload' ), 10, 2 );
		add_action( 'woocommerce_review_after_comment_text', array( $this, 'render_photos' ), 10 );
		add_filter( 'comment_text', array( $this, 'admin_photos' ), 10, 2 );
		add_action( 'delete_comment', array( $this, 'delete_photos' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
	}

	/**
	 * Add the file field to the review form and load its script.
	 *
	 * @param array<string,mixed> $args Comment form args.
	 * @return array<string,mixed>
	 */
	public function add_field( array $args ): array {
		wp_enqueue_style( 'wub-engine-reviews', WUB_ENGINE_URL . 'assets/reviews/reviews.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			WUB_ENGINE_URL . 'assets/reviews/photos.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.wubReviewPhotos = ' . wp_json_encode(
				array(
					'max'     => self::MAX,
					'maxSize' => self::MAX_SIZE,
					'i18n'    => array(
						/* translators: %d: maximum number of photos */
						'tooMany' => sprintf( __( 'You can add up to %d photos.', 'wub-commerce-engine' ), self::MAX ),
						/* translators: %d: maximum size in megabytes */
						'tooBig'  => sprintf( __( 'Each photo must be under %d MB.', 'wub-commerce-engine' ), (int) ( self::MAX_SIZE / 1048576 ) ),
					),
				)
			) . ';',
			'before'
		);

		$field = sprintf(
			'<p class="comment-form-wub-photos"><label for="%1$s">%2$s</label> <input type="file" id="%1$s" name="%3$s[]" accept="image/jpeg,image/png,image/webp" multiple data-wub-photos><span class="wub-photos__note" role="status"></span></p>',
			esc_attr( self::FIELD ),
			esc_html__( 'Add photos (optional)', 'wub-commerce-engine' ),
			esc_attr( self::FIELD )
		);

		$args['comment_field'] = ( $args['comment_field'] ?? '' ) . $field;
		return $args;
	}

	/**
	 * Save uploaded photos for a freshly posted review.
	 *
	 * @param int        $comment_id Comment id.
	 * @param int|string $approved   1, 0 or 'spam'.
	 */
	public function handle_upload( $comment_id, $approved ): void {
		// Core's comment endpoint is public and has no nonce; uploads are validated per file below.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( 'spam' === $approved || empty( $_FILES[ self::FIELD ] ) || ! is_array( $_FILES[ self::FIELD ]['name'] ?? null ) ) {
			return;
		}
		$comment = get_comment( (int) $comment_id );
		if ( ! $comment instanceof \WP_Comment || 'review' !== $comment->comment_type ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated per file below.
		$files = $_FILES[ self::FIELD ];
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$ids   = array();
		$count = min( count( $files['name'] ), self::MAX );
		for ( $i = 0; $i < $count; $i++ ) {
			$file = array(
				'name'     => (string) $files['name'][ $i ],
				'type'     => (string) $files['type'][ $i ],
				'tmp_name' => (string) $files['tmp_name'][ $i ],
				'error'    => (int) $files['error'][ $i ],
				'size'     => (int) $files['size'][ $i ],
			);
			$id   = $this->store_file( $file, (int) $comment->comment_post_ID );
			if ( $id ) {
				$ids[] = $id;
			}
		}

		if ( $ids ) {
			update_comment_meta( (int) $comment_id, self::META, $ids );
		}
	}

	/**
	 * Validate, clean and save one file.
	 *
	 * @param array<string,mixed> $file    One $_FILES entry.
	 * @param int                 $post_id Product id.
	 * @return int Attachment id, or 0 when the file is rejected.
	 */
	private function store_file( array $file, int $post_id ): int {
		if ( UPLOAD_ERR_OK !== $file['error'] || $file['size'] < 1 || $file['size'] > self::MAX_SIZE || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			return 0;
		}

		// Real content check: extension, declared type and a decodable image must all agree.
		$check = wp_check_filetype_and_ext( (string) $file['tmp_name'], (string) $file['name'], self::MIMES );
		$info  = wp_getimagesize( (string) $file['tmp_name'] );
		if ( empty( $check['type'] ) || ! in_array( $check['type'], self::MIMES, true ) || ! is_array( $info ) || $info['mime'] !== $check['type'] ) {
			return 0;
		}

		$upload = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => self::MIMES,
			)
		);
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}

		// Re-encode: drops EXIF (including GPS) and any data appended after the image.
		$editor = wp_get_image_editor( $upload['file'] );
		if ( ! is_wp_error( $editor ) ) {
			$editor->save( $upload['file'], $check['type'] );
		}

		$attachment = wp_insert_attachment(
			array(
				'post_mime_type' => $check['type'],
				'post_title'     => __( 'Review photo', 'wub-commerce-engine' ),
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$post_id
		);
		if ( ! $attachment || is_wp_error( $attachment ) ) { // @phpstan-ignore function.impossibleType
			wp_delete_file( $upload['file'] );
			return 0;
		}
		wp_update_attachment_metadata( $attachment, wp_generate_attachment_metadata( $attachment, $upload['file'] ) );
		return (int) $attachment;
	}

	/**
	 * Attachment ids saved for a review.
	 *
	 * @param int $comment_id Comment id.
	 * @return int[]
	 */
	private function photo_ids( int $comment_id ): array {
		$ids = get_comment_meta( $comment_id, self::META, true );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Show photos under an approved review.
	 *
	 * @param \WP_Comment $comment Review.
	 */
	public function render_photos( $comment ): void {
		if ( '1' !== $comment->comment_approved ) {
			return;
		}
		$ids = $this->photo_ids( (int) $comment->comment_ID );
		if ( ! $ids ) {
			return;
		}
		wp_enqueue_style( 'wub-engine-reviews', WUB_ENGINE_URL . 'assets/reviews/reviews.css', array(), WUB_ENGINE_VERSION );

		echo '<ul class="wub-photos">';
		foreach ( $ids as $id ) {
			$full = wp_get_attachment_url( $id );
			$img  = wp_get_attachment_image( $id, 'thumbnail', false, array( 'loading' => 'lazy' ) );
			if ( $full && $img ) {
				printf( '<li><a href="%1$s" target="_blank" rel="noopener">%2$s</a></li>', esc_url( $full ), wp_kses_post( $img ) );
			}
		}
		echo '</ul>';
	}

	/**
	 * Let moderators see the photos before approving.
	 *
	 * @param string          $text    Comment text.
	 * @param \WP_Comment|int $comment Comment.
	 */
	public function admin_photos( $text, $comment = null ): string {
		$text = (string) $text;
		if ( ! is_admin() || ! $comment instanceof \WP_Comment ) {
			return $text;
		}
		$thumbs = '';
		foreach ( $this->photo_ids( (int) $comment->comment_ID ) as $id ) {
			$thumbs .= wp_get_attachment_image( $id, array( 80, 80 ) );
		}
		return '' === $thumbs ? $text : $text . '<p>' . wp_kses_post( $thumbs ) . '</p>';
	}

	/**
	 * Delete a review's photos with it.
	 *
	 * @param int|string $comment_id Comment id.
	 */
	public function delete_photos( $comment_id ): void {
		foreach ( $this->photo_ids( (int) $comment_id ) as $id ) {
			wp_delete_attachment( $id, true );
		}
	}

	/**
	 * Register the privacy eraser. Core's comment eraser anonymises reviews but leaves files.
	 *
	 * @param array<string,mixed> $erasers Existing erasers.
	 * @return array<string,mixed>
	 */
	public function add_eraser( array $erasers ): array {
		$erasers['wub-engine-review-photos'] = array(
			'eraser_friendly_name' => __( 'Review photos', 'wub-commerce-engine' ),
			'callback'             => array( $this, 'erase_data' ),
		);
		return $erasers;
	}

	/**
	 * Privacy erasure callback: delete photos on the person's reviews.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed:bool,items_retained:bool,messages:array<int,string>,done:bool}
	 */
	public function erase_data( $email ): array {
		$removed  = false;
		$comments = get_comments(
			array(
				'author_email' => (string) $email,
				'type'         => 'review',
				'status'       => 'all',
				'meta_key'     => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Narrow, rare privacy request.
				'fields'       => 'ids',
			)
		);
		foreach ( $comments as $comment_id ) {
			$this->delete_photos( (int) $comment_id );
			delete_comment_meta( (int) $comment_id, self::META );
			$removed = true;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
