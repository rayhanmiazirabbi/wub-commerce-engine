<?php
/**
 * Module manager screen: toggle modules and apply presets.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Admin;

use WubEngine\Core\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Module manager admin screen.
 */
final class ModuleManager {

	private const SLUG   = 'wub-engine-modules';
	private const ACTION = 'wub_engine_save_modules';
	private const CAP    = 'manage_woocommerce';

	/**
	 * Constructor.
	 *
	 * @param ModuleRegistry $registry Module registry.
	 */
	public function __construct( private ModuleRegistry $registry ) {}

	/**
	 * Hook the screen.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_save' ) );
	}

	/**
	 * Add the WooCommerce submenu.
	 */
	public function add_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Commerce Engine', 'wub-commerce-engine' ),
			__( 'Commerce Engine', 'wub-commerce-engine' ),
			self::CAP,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Save the posted modules or preset.
	 */
	public function handle_save(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to manage modules.', 'wub-commerce-engine' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		if ( in_array( $preset, array( ModuleRegistry::PRESET_NONE, ModuleRegistry::PRESET_ALL, ModuleRegistry::PRESET_OPTIMISED ), true ) ) {
			$state = $this->registry->preset_state( $preset );
		} else {
			$raw    = isset( $_POST['modules'] ) && is_array( $_POST['modules'] ) ? array_keys( wp_unslash( $_POST['modules'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keys are sanitised on the next line.
			$posted = array_map( 'sanitize_key', $raw );
			$state  = array();
			foreach ( array_keys( $this->registry->all() ) as $id ) {
				$state[ $id ] = in_array( $id, $posted, true );
			}
		}

		$this->registry->apply( $state );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::SLUG,
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$modules = $this->registry->all();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Commerce Engine', 'wub-commerce-engine' ); ?></h1>
			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display flag only. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Modules updated.', 'wub-commerce-engine' ); ?></p></div>
			<?php endif; ?>

			<?php if ( empty( $modules ) ) : ?>
				<p><?php esc_html_e( 'No modules are installed yet.', 'wub-commerce-engine' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'A disabled module adds no hooks, queries, scheduled jobs, assets or REST routes.', 'wub-commerce-engine' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
					<?php wp_nonce_field( self::ACTION ); ?>

					<table class="widefat striped" style="max-width:900px">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Enabled', 'wub-commerce-engine' ); ?></th>
								<th><?php esc_html_e( 'Module', 'wub-commerce-engine' ); ?></th>
								<th><?php esc_html_e( 'JS weight (gzipped)', 'wub-commerce-engine' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $modules as $id => $module ) : ?>
							<tr>
								<td><input type="checkbox" name="modules[<?php echo esc_attr( $id ); ?>]" value="1" id="mod-<?php echo esc_attr( $id ); ?>" <?php checked( $module->is_enabled() ); ?> /></td>
								<td>
									<label for="mod-<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $module->label() ); ?></strong></label><br />
									<span class="description"><?php echo esc_html( $module->description() ); ?></span>
								</td>
								<td>
									<?php
									echo $module->js_weight_kb() > 0
										? esc_html( sprintf( /* translators: %s: size in KB. */ __( '%s KB', 'wub-commerce-engine' ), number_format_i18n( $module->js_weight_kb(), 1 ) ) )
										: esc_html__( 'No JS', 'wub-commerce-engine' );
									?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>

					<p class="submit">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save modules', 'wub-commerce-engine' ); ?></button>
						<button type="submit" name="preset" value="<?php echo esc_attr( ModuleRegistry::PRESET_OPTIMISED ); ?>" class="button"><?php esc_html_e( 'Optimised', 'wub-commerce-engine' ); ?></button>
						<button type="submit" name="preset" value="<?php echo esc_attr( ModuleRegistry::PRESET_ALL ); ?>" class="button"><?php esc_html_e( 'Enable all', 'wub-commerce-engine' ); ?></button>
						<button type="submit" name="preset" value="<?php echo esc_attr( ModuleRegistry::PRESET_NONE ); ?>" class="button"><?php esc_html_e( 'Disable all', 'wub-commerce-engine' ); ?></button>
					</p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
