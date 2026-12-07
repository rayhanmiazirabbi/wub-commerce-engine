<?php
/**
 * Variation swatches: colour and image buttons layered over WooCommerce's variation dropdowns.
 *
 * The original <select> stays in the DOM and remains the source of truth, so the
 * product form works unchanged when JavaScript is unavailable.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Swatches;

use WubEngine\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Swatches module.
 */
final class Swatches extends AbstractModule {

	private const META_COLOR = 'wub_swatch_color';
	private const META_IMAGE = 'wub_swatch_image';

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'swatches';
	}

	/**
	 * Module label.
	 */
	public function label(): string {
		return __( 'Variation swatches', 'wub-commerce-engine' );
	}

	/**
	 * Module description.
	 */
	public function description(): string {
		return __( 'Colour and image swatches for product attributes, shown on variable products.', 'wub-commerce-engine' );
	}

	/**
	 * Gzipped JS weight in KB. Re-measure when swatches.js changes.
	 */
	public function js_weight_kb(): float {
		return 0.7;
	}

	/**
	 * Whether the Optimised preset enables it.
	 */
	public function optimised_default(): bool {
		return true;
	}

	/**
	 * Swatches are only needed where a variation form can render.
	 */
	public function should_load_assets(): bool {
		return function_exists( 'is_product' ) && is_product();
	}

	/**
	 * Hook the storefront output and the term fields.
	 */
	public function register(): void {
		$this->hook_assets();
		add_filter( 'woocommerce_dropdown_variation_attribute_options_html', array( $this, 'add_swatches' ), 20, 2 );

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'register_term_fields' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		}
	}

	/**
	 * Enqueue storefront assets.
	 */
	protected function enqueue_assets(): void {
		wp_enqueue_style( 'wub-engine-swatches', WUB_ENGINE_URL . 'assets/swatches/swatches.css', array(), WUB_ENGINE_VERSION );
		wp_enqueue_script(
			'wub-engine-swatches',
			WUB_ENGINE_URL . 'assets/swatches/swatches.js',
			array(),
			WUB_ENGINE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	/**
	 * Append a swatch group after a variation dropdown when its terms have swatch data.
	 *
	 * @param string              $html Dropdown markup.
	 * @param array<string,mixed> $args Dropdown arguments from WooCommerce.
	 */
	public function add_swatches( string $html, array $args ): string {
		$attribute = (string) ( $args['attribute'] ?? '' );
		$product   = $args['product'] ?? null;
		if ( '' === $attribute || ! taxonomy_exists( $attribute ) || ! $product instanceof \WC_Product ) {
			return $html;
		}

		$terms = wc_get_product_terms( $product->get_id(), $attribute, array( 'fields' => 'all' ) );
		$items = '';
		foreach ( $terms as $term ) {
			if ( ! in_array( $term->slug, (array) ( $args['options'] ?? array() ), true ) ) {
				continue;
			}
			$inner = $this->swatch_inner( $term->term_id );
			if ( '' === $inner ) {
				continue;
			}
			$items .= sprintf(
				'<button type="button" class="wub-swatch" data-value="%1$s" aria-label="%2$s" aria-pressed="false" title="%2$s">%3$s</button>',
				esc_attr( $term->slug ),
				esc_attr( $term->name ),
				$inner // Escaped in swatch_inner().
			);
		}

		if ( '' === $items ) {
			return $html;
		}

		return $html . '<div class="wub-swatches" role="group" aria-label="' . esc_attr( wc_attribute_label( $attribute ) ) . '">' . $items . '</div>';
	}

	/**
	 * Inner markup for one swatch, or an empty string when the term has no swatch data.
	 *
	 * @param int $term_id Term id.
	 */
	private function swatch_inner( int $term_id ): string {
		$image_id = (int) get_term_meta( $term_id, self::META_IMAGE, true );
		if ( $image_id > 0 ) {
			$image = wp_get_attachment_image( $image_id, 'thumbnail', false, array( 'loading' => 'lazy' ) );
			if ( '' !== $image ) {
				return '<span class="wub-swatch__chip">' . $image . '</span>';
			}
		}

		$color = sanitize_hex_color( (string) get_term_meta( $term_id, self::META_COLOR, true ) );
		if ( $color ) {
			return '<span class="wub-swatch__chip" style="background-color:' . esc_attr( $color ) . '"></span>';
		}

		return '';
	}

	/**
	 * Add colour and image fields to every WooCommerce attribute taxonomy.
	 */
	public function register_term_fields(): void {
		foreach ( wc_get_attribute_taxonomy_names() as $taxonomy ) {
			add_action( $taxonomy . '_add_form_fields', array( $this, 'render_add_fields' ) );
			add_action( $taxonomy . '_edit_form_fields', array( $this, 'render_edit_fields' ) );
			add_action( 'created_' . $taxonomy, array( $this, 'save_term_fields' ) );
			add_action( 'edited_' . $taxonomy, array( $this, 'save_term_fields' ) );
		}
	}

	/**
	 * Fields on the "add term" form.
	 */
	public function render_add_fields(): void {
		wp_nonce_field( 'wub_engine_swatch', 'wub_engine_swatch_nonce' );
		?>
		<div class="form-field">
			<label for="wub-swatch-color"><?php esc_html_e( 'Swatch colour', 'wub-commerce-engine' ); ?></label>
			<input type="color" id="wub-swatch-color" name="wub_swatch_color" value="#ffffff" />
			<label><input type="checkbox" name="wub_swatch_color_clear" value="1" checked /> <?php esc_html_e( 'No colour', 'wub-commerce-engine' ); ?></label>
		</div>
		<div class="form-field wub-swatch-image-field">
			<label><?php esc_html_e( 'Swatch image', 'wub-commerce-engine' ); ?></label>
			<input type="hidden" name="wub_swatch_image" value="" />
			<span class="wub-swatch-preview"></span>
			<button type="button" class="button wub-swatch-pick"><?php esc_html_e( 'Choose image', 'wub-commerce-engine' ); ?></button>
			<button type="button" class="button wub-swatch-remove" hidden><?php esc_html_e( 'Remove', 'wub-commerce-engine' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Fields on the "edit term" form.
	 *
	 * @param \WP_Term $term Term being edited.
	 */
	public function render_edit_fields( \WP_Term $term ): void {
		$color    = sanitize_hex_color( (string) get_term_meta( $term->term_id, self::META_COLOR, true ) );
		$image_id = (int) get_term_meta( $term->term_id, self::META_IMAGE, true );
		$preview  = $image_id > 0 ? wp_get_attachment_image( $image_id, array( 48, 48 ) ) : '';
		wp_nonce_field( 'wub_engine_swatch', 'wub_engine_swatch_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><label for="wub-swatch-color"><?php esc_html_e( 'Swatch colour', 'wub-commerce-engine' ); ?></label></th>
			<td>
				<input type="color" id="wub-swatch-color" name="wub_swatch_color" value="<?php echo esc_attr( $color ? $color : '#ffffff' ); ?>" />
				<label><input type="checkbox" name="wub_swatch_color_clear" value="1" <?php checked( ! $color ); ?> /> <?php esc_html_e( 'No colour', 'wub-commerce-engine' ); ?></label>
			</td>
		</tr>
		<tr class="form-field wub-swatch-image-field">
			<th scope="row"><label><?php esc_html_e( 'Swatch image', 'wub-commerce-engine' ); ?></label></th>
			<td>
				<input type="hidden" name="wub_swatch_image" value="<?php echo esc_attr( (string) $image_id ); ?>" />
				<span class="wub-swatch-preview"><?php echo wp_kses_post( $preview ); ?></span>
				<button type="button" class="button wub-swatch-pick"><?php esc_html_e( 'Choose image', 'wub-commerce-engine' ); ?></button>
				<button type="button" class="button wub-swatch-remove" <?php echo $image_id > 0 ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'wub-commerce-engine' ); ?></button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save the swatch fields for a term.
	 *
	 * @param int $term_id Term id.
	 */
	public function save_term_fields( int $term_id ): void {
		if ( ! current_user_can( 'manage_product_terms' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce term capability.
			return;
		}
		$nonce = isset( $_POST['wub_engine_swatch_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['wub_engine_swatch_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wub_engine_swatch' ) ) {
			return;
		}

		$color = isset( $_POST['wub_swatch_color'] ) ? sanitize_hex_color( sanitize_text_field( wp_unslash( $_POST['wub_swatch_color'] ) ) ) : '';
		if ( empty( $_POST['wub_swatch_color_clear'] ) && $color ) {
			update_term_meta( $term_id, self::META_COLOR, $color );
		} else {
			delete_term_meta( $term_id, self::META_COLOR );
		}

		$image_id = isset( $_POST['wub_swatch_image'] ) ? absint( wp_unslash( $_POST['wub_swatch_image'] ) ) : 0;
		if ( $image_id > 0 && wp_attachment_is_image( $image_id ) ) {
			update_term_meta( $term_id, self::META_IMAGE, $image_id );
		} else {
			delete_term_meta( $term_id, self::META_IMAGE );
		}
	}

	/**
	 * Load the media picker on attribute term screens only.
	 *
	 * @param string $hook Admin page hook suffix.
	 */
	public function enqueue_admin_assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! str_starts_with( (string) $screen->taxonomy, 'pa_' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'wub-engine-swatches-admin', WUB_ENGINE_URL . 'assets/swatches/admin.js', array(), WUB_ENGINE_VERSION, true );
		wp_localize_script(
			'wub-engine-swatches-admin',
			'wubSwatchAdmin',
			array( 'title' => __( 'Choose swatch image', 'wub-commerce-engine' ) )
		);
	}
}
