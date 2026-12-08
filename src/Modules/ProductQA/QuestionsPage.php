<?php
/**
 * Admin screen: Products → Questions.
 *
 * WooCommerce hides every comment on a product from the Comments screen, so questions need
 * their own place to be approved, answered and removed.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\ProductQA;

defined( 'ABSPATH' ) || exit;

/**
 * Questions moderation page.
 */
final class QuestionsPage {

	private const SLUG   = 'wub-product-questions';
	private const ACTION = 'wub_engine_question_action';
	private const CAP    = 'moderate_comments';
	private const PER    = 30;

	/**
	 * Hook the page and the action handler.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Add the submenu under Products, with a pending count.
	 */
	public function add_page(): void {
		$pending = (int) get_comments(
			array(
				'type'   => ProductQA::QUESTION,
				'status' => 'hold',
				'count'  => true,
			)
		);
		$title   = __( 'Questions', 'wub-commerce-engine' );
		add_submenu_page(
			'edit.php?post_type=product',
			$title,
			$pending ? $title . sprintf( ' <span class="awaiting-mod">%d</span>', $pending ) : $title,
			self::CAP,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Approve, answer or delete a question.
	 */
	public function handle(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wub-commerce-engine' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$id       = isset( $_POST['question'] ) ? absint( $_POST['question'] ) : 0;
		$question = $id ? get_comment( $id ) : null;
		if ( ! $question instanceof \WP_Comment || ProductQA::QUESTION !== $question->comment_type ) {
			wp_die( esc_html__( 'Question not found.', 'wub-commerce-engine' ), 404 );
		}

		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( (string) $_POST['do'] ) ) : '';
		if ( 'approve' === $do ) {
			wp_set_comment_status( $id, 'approve' );
		} elseif ( 'unapprove' === $do ) {
			wp_set_comment_status( $id, 'hold' );
		} elseif ( 'delete' === $do ) {
			// Delete answers first: WordPress would otherwise re-parent them.
			foreach ( get_comments(
				array(
					'parent' => $id,
					'status' => 'all',
					'fields' => 'ids',
				)
			) as $answer_id ) {
				wp_delete_comment( (int) $answer_id, true );
			}
			wp_delete_comment( $id, true );
		} elseif ( 'answer' === $do ) {
			$text = isset( $_POST['answer'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['answer'] ) ) : '';
			if ( '' !== $text ) {
				$user = wp_get_current_user();
				wp_insert_comment(
					array(
						'comment_post_ID'      => (int) $question->comment_post_ID,
						'comment_parent'       => $id,
						'comment_type'         => ProductQA::ANSWER,
						'comment_approved'     => 1,
						'comment_content'      => $text,
						'comment_author'       => $user->display_name,
						'comment_author_email' => $user->user_email,
						'user_id'              => $user->ID,
					)
				);
				wp_set_comment_status( $id, 'approve' ); // Answering a question publishes it.
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type' => 'product',
					'page'      => self::SLUG,
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Render the list.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$questions = get_comments(
			array(
				'type'    => ProductQA::QUESTION,
				'status'  => 'all',
				'number'  => self::PER,
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			)
		);

		echo '<div class="wrap"><h1>' . esc_html__( 'Product questions', 'wub-commerce-engine' ) . '</h1>';
		if ( ! $questions ) {
			echo '<p>' . esc_html__( 'No questions yet.', 'wub-commerce-engine' ) . '</p></div>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Question', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Product', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Status', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Actions', 'wub-commerce-engine' ) . '</th></tr></thead><tbody>';
		foreach ( $questions as $question ) {
			$approved = '1' === $question->comment_approved;
			$answers  = get_comments(
				array(
					'parent' => (int) $question->comment_ID,
					'status' => 'all',
				)
			);

			echo '<tr><td>';
			printf( '<strong>%s</strong> (%s)<br>%s', esc_html( $question->comment_author ), esc_html( $question->comment_author_email ), esc_html( $question->comment_content ) );
			foreach ( $answers as $answer ) {
				printf( '<p><em>%s</em> %s</p>', esc_html__( 'Answer:', 'wub-commerce-engine' ), esc_html( $answer->comment_content ) );
			}
			echo '</td>';
			printf( '<td><a href="%s">%s</a></td>', esc_url( (string) get_edit_post_link( (int) $question->comment_post_ID ) ), esc_html( get_the_title( (int) $question->comment_post_ID ) ) );
			printf( '<td>%s</td><td>', esc_html( $approved ? __( 'Published', 'wub-commerce-engine' ) : __( 'Pending', 'wub-commerce-engine' ) ) );

			printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
			printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="question" value="%d">', esc_attr( self::ACTION ), (int) $question->comment_ID );
			wp_nonce_field( self::ACTION, '_wpnonce', false );
			printf( '<textarea name="answer" rows="2" class="large-text" placeholder="%s"></textarea>', esc_attr__( 'Write an answer', 'wub-commerce-engine' ) );
			printf( '<button class="button button-primary" name="do" value="answer">%s</button> ', esc_html__( 'Answer and publish', 'wub-commerce-engine' ) );
			printf( '<button class="button" name="do" value="%s">%s</button> ', esc_attr( $approved ? 'unapprove' : 'approve' ), esc_html( $approved ? __( 'Unpublish', 'wub-commerce-engine' ) : __( 'Approve', 'wub-commerce-engine' ) ) );
			printf( '<button class="button button-link-delete" name="do" value="delete" onclick="return confirm(\'%s\')">%s</button>', esc_js( __( 'Delete this question and its answers?', 'wub-commerce-engine' ) ), esc_html__( 'Delete', 'wub-commerce-engine' ) );
			echo '</form></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
