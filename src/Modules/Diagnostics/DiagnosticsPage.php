<?php
/**
 * Admin screen: WooCommerce → Diagnostics.
 *
 * @package WubEngine
 */

declare( strict_types=1 );

namespace WubEngine\Modules\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Diagnostics dashboard.
 */
final class DiagnosticsPage {

	public const CHECK   = 'wub_engine_diag_cache_check';
	private const SLUG   = 'wub-engine-diagnostics';
	private const ACTION = 'wub_engine_diagnostics';
	private const CAP    = 'manage_woocommerce';

	/**
	 * Constructor.
	 *
	 * @param SampleStore $store Samples.
	 */
	public function __construct( private SampleStore $store ) {}

	/**
	 * Hook the page and its actions.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Add the submenu under WooCommerce.
	 */
	public function add_page(): void {
		add_submenu_page( 'woocommerce', __( 'Diagnostics', 'wub-commerce-engine' ), __( 'Diagnostics', 'wub-commerce-engine' ), self::CAP, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Boost, clear or run the cache check.
	 */
	public function handle(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wub-commerce-engine' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( (string) $_POST['do'] ) ) : '';
		if ( 'boost' === $do ) {
			$this->store->boost( 15 );
		} elseif ( 'clear' === $do ) {
			$this->store->clear();
		} elseif ( 'check' === $do ) {
			set_transient( self::CHECK, $this->cache_check(), 10 * MINUTE_IN_SECONDS );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Request the home, cart and checkout pages once each and read their cache headers.
	 *
	 * Own site only, with no cookies sent, which is how a first-time visitor sees it. The cart and
	 * checkout must never be served from a page cache; the home page should be.
	 *
	 * @return array<int,array{label:string,url:string,status:int,cache:string,expected:string,ok:bool}>
	 */
	private function cache_check(): array {
		$pages = array(
			array( __( 'Home page', 'wub-commerce-engine' ), home_url( '/' ), true ),
			array( __( 'Cart', 'wub-commerce-engine' ), function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '', false ),
			array( __( 'Checkout', 'wub-commerce-engine' ), function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '', false ),
		);
		$rows  = array();
		foreach ( $pages as [ $label, $url, $should_cache ] ) {
			if ( '' === $url ) {
				continue;
			}
			// Twice: the first request may be the one that fills a cache.
			wp_remote_get(
				$url,
				array(
					'timeout'     => 10,
					'redirection' => 0,
					'cookies'     => array(),
				)
			);
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 10,
					'redirection' => 0,
					'cookies'     => array(),
				)
			);
			if ( is_wp_error( $response ) ) {
				$rows[] = array(
					'label'    => $label,
					'url'      => $url,
					'status'   => 0,
					'cache'    => $response->get_error_message(),
					'expected' => '',
					'ok'       => false,
				);
				continue;
			}
			$hit    = self::served_from_cache( wp_remote_retrieve_headers( $response ) );
			$rows[] = array(
				'label'    => $label,
				'url'      => $url,
				'status'   => (int) wp_remote_retrieve_response_code( $response ),
				'cache'    => null === $hit ? __( 'No cache headers seen', 'wub-commerce-engine' ) : ( $hit ? __( 'Served from cache', 'wub-commerce-engine' ) : __( 'Not cached', 'wub-commerce-engine' ) ),
				'expected' => $should_cache ? __( 'Cache is fine', 'wub-commerce-engine' ) : __( 'Must not be cached', 'wub-commerce-engine' ),
				'ok'       => $should_cache || true !== $hit,
			);
		}
		return $rows;
	}

	/**
	 * Whether response headers say the page came from a cache.
	 *
	 * @param \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string,mixed> $headers Response headers.
	 * @return bool|null True hit, false miss/bypass, null when no known cache header exists.
	 */
	public static function served_from_cache( $headers ): ?bool {
		$headers = $headers instanceof \WpOrg\Requests\Utility\CaseInsensitiveDictionary ? $headers->getAll() : $headers;
		$norm    = array();
		foreach ( $headers as $name => $value ) {
			$norm[ strtolower( (string) $name ) ] = strtolower( is_array( $value ) ? implode( ',', $value ) : (string) $value );
		}
		foreach ( array( 'cf-cache-status', 'x-cache', 'x-litespeed-cache', 'x-fastcgi-cache', 'x-proxy-cache', 'x-cache-status' ) as $name ) {
			if ( isset( $norm[ $name ] ) ) {
				return str_contains( $norm[ $name ], 'hit' ) || str_contains( $norm[ $name ], 'stale' );
			}
		}
		if ( isset( $norm['age'] ) ) {
			return (int) $norm['age'] > 0;
		}
		return null;
	}

	/**
	 * Render the dashboard.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$all   = $this->store->all();
		$pages = array_values( array_filter( $all, static fn( $s ): bool => 'page' === ( $s['kind'] ?? '' ) ) );
		$rest  = array_values( array_filter( $all, static fn( $s ): bool => 'rest' === ( $s['kind'] ?? '' ) ) );
		$sum   = Stats::summary( $pages );
		$boost = (int) get_option( SampleStore::BOOST, 0 );

		echo '<div class="wrap"><h1>' . esc_html__( 'Performance diagnostics', 'wub-commerce-engine' ) . '</h1>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: sampling percent, 2: samples stored */
				__( 'Sampling %1$s%% of storefront and REST requests; %2$d samples from the last 24 hours. Admin, cron and AJAX requests are not sampled; query strings are never stored.', 'wub-commerce-engine' ),
				rtrim( rtrim( number_format( $this->store->rate(), 2, '.', '' ), '0' ), '.' ),
				count( $all )
			)
		) . '</p>';
		if ( $boost > time() ) {
			echo '<p><strong>' . esc_html( sprintf( /* translators: %s: time */ __( 'Sampling every request until %s.', 'wub-commerce-engine' ), wp_date( get_option( 'time_format' ), $boost ) ) ) . '</strong></p>';
		}

		echo '<div style="display:flex;gap:8px;margin:12px 0">';
		$this->button( 'boost', __( 'Sample every request for 15 minutes', 'wub-commerce-engine' ) );
		$this->button( 'clear', __( 'Clear samples', 'wub-commerce-engine' ) );
		$this->button( 'check', __( 'Run page-cache check', 'wub-commerce-engine' ) );
		echo '</div>';

		$this->section_cache();

		echo '<h2>' . esc_html__( 'Page response', 'wub-commerce-engine' ) . '</h2>';
		if ( ! $pages ) {
			echo '<p>' . esc_html__( 'No page samples yet. Use "Sample every request for 15 minutes", then browse the storefront in another tab.', 'wub-commerce-engine' ) . '</p>';
		} else {
			printf(
				'<table class="widefat striped" style="max-width:760px"><tbody><tr><th scope="row">%1$s</th><td>%2$d</td></tr><tr><th scope="row">%3$s</th><td>%4$s ms</td></tr><tr><th scope="row">%5$s</th><td>%6$s ms</td></tr><tr><th scope="row">%7$s</th><td>%8$s ms</td></tr><tr><th scope="row">%9$s</th><td>%10$s MB</td></tr><tr><th scope="row">%11$s</th><td>%12$s</td></tr></tbody></table>',
				esc_html__( 'Samples', 'wub-commerce-engine' ),
				(int) $sum['count'],
				esc_html__( 'Median', 'wub-commerce-engine' ),
				esc_html( number_format_i18n( $sum['median'], 0 ) ),
				esc_html__( '95th percentile', 'wub-commerce-engine' ),
				esc_html( number_format_i18n( $sum['p95'], 0 ) ),
				esc_html__( 'Slowest', 'wub-commerce-engine' ),
				esc_html( number_format_i18n( $sum['max'], 0 ) ),
				esc_html__( 'Peak memory', 'wub-commerce-engine' ),
				esc_html( number_format_i18n( $sum['mem_mb'], 1 ) ),
				esc_html__( 'Average database queries', 'wub-commerce-engine' ),
				esc_html( number_format_i18n( $sum['queries'], 0 ) )
			);
			$this->section_hourly( $pages );
			$this->section_assets( $pages );
			$this->section_slowest( $pages );
		}

		echo '<h2>' . esc_html__( 'REST routes', 'wub-commerce-engine' ) . '</h2>';
		$routes = Stats::routes( $rest );
		if ( ! $routes ) {
			echo '<p>' . esc_html__( 'No REST samples yet.', 'wub-commerce-engine' ) . '</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:760px"><thead><tr><th>' . esc_html__( 'Route', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Samples', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Median ms', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Slowest ms', 'wub-commerce-engine' ) . '</th></tr></thead><tbody>';
			foreach ( $routes as $r ) {
				echo '<tr><td><code>' . esc_html( $r['route'] ) . '</code></td><td>' . (int) $r['count'] . '</td><td>' . esc_html( number_format_i18n( $r['median'], 0 ) ) . '</td><td>' . esc_html( number_format_i18n( $r['max'], 0 ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<p class="description" style="margin-top:16px">' . esc_html__( 'Not measured: per-plugin hook timing and oversized images. Query counts are the database queries WordPress ran before shutdown.', 'wub-commerce-engine' ) . '</p></div>';
	}

	/**
	 * One POST button.
	 *
	 * @param string $action Action key.
	 * @param string $label Button text.
	 */
	private function button( string $action, string $label ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $action ) . '">';
		echo '<button type="submit" class="button">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Cache check results.
	 */
	private function section_cache(): void {
		$rows = get_transient( self::CHECK );
		if ( ! is_array( $rows ) ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Page-cache check', 'wub-commerce-engine' ) . '</h2><table class="widefat striped" style="max-width:760px"><thead><tr><th>' . esc_html__( 'Page', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'HTTP', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Result', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Expected', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Status', 'wub-commerce-engine' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( (string) $r['label'] ) . '</td><td>' . (int) $r['status'] . '</td><td>' . esc_html( (string) $r['cache'] ) . '</td><td>' . esc_html( (string) $r['expected'] ) . '</td><td>' . ( $r['ok'] ? esc_html__( 'OK', 'wub-commerce-engine' ) : '<strong>' . esc_html__( 'Fix: this page is cached', 'wub-commerce-engine' ) . '</strong>' ) . '</td></tr>';
		}
		echo '</tbody></table><p class="description">' . esc_html__( 'Requested twice from this server without cookies. "No cache headers seen" means no page cache announced itself, which is expected on the cart and checkout.', 'wub-commerce-engine' ) . '</p>';
	}

	/**
	 * Median response per hour.
	 *
	 * @param array<int,array<string,mixed>> $pages Page samples.
	 */
	private function section_hourly( array $pages ): void {
		echo '<h2>' . esc_html__( 'Last 24 hours', 'wub-commerce-engine' ) . '</h2><table class="widefat striped" style="max-width:760px"><thead><tr><th>' . esc_html__( 'Hours ago', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Samples', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Median ms', 'wub-commerce-engine' ) . '</th></tr></thead><tbody>';
		foreach ( Stats::hourly( $pages, time() ) as $h ) {
			if ( 0 === $h['count'] ) {
				continue;
			}
			echo '<tr><td>' . (int) $h['hour'] . '</td><td>' . (int) $h['count'] . '</td><td>' . esc_html( number_format_i18n( $h['median'], 0 ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Asset weight per category.
	 *
	 * @param array<int,array<string,mixed>> $pages Page samples.
	 */
	private function section_assets( array $pages ): void {
		echo '<h2>' . esc_html__( 'Assets per page', 'wub-commerce-engine' ) . '</h2><table class="widefat striped" style="max-width:760px"><thead><tr><th>' . esc_html__( 'Source', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Files (avg)', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Gzipped KB (avg)', 'wub-commerce-engine' ) . '</th></tr></thead><tbody>';
		foreach ( Stats::assets( $pages ) as $category => $a ) {
			$size = 'third-party' === $category ? esc_html__( 'not measured', 'wub-commerce-engine' ) : esc_html( number_format_i18n( $a['gz_kb'], 1 ) );
			echo '<tr><td>' . esc_html( $category ) . '</td><td>' . esc_html( number_format_i18n( $a['files'], 1 ) ) . '</td><td>' . $size . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}
		echo '</tbody></table><p class="description">' . esc_html__( 'Sizes are for local files only, gzipped at level 6 as an estimate; the server may compress differently. Files over 1 MB are counted but not sized.', 'wub-commerce-engine' ) . '</p>';
	}

	/**
	 * Slowest sampled pages.
	 *
	 * @param array<int,array<string,mixed>> $pages Page samples.
	 */
	private function section_slowest( array $pages ): void {
		usort( $pages, static fn( $a, $b ): int => (float) $b['ms'] <=> (float) $a['ms'] );
		echo '<h2>' . esc_html__( 'Slowest pages', 'wub-commerce-engine' ) . '</h2><table class="widefat striped" style="max-width:760px"><thead><tr><th>' . esc_html__( 'Path', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'ms', 'wub-commerce-engine' ) . '</th><th>' . esc_html__( 'Queries', 'wub-commerce-engine' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $pages, 0, 10 ) as $s ) {
			echo '<tr><td><code>' . esc_html( (string) $s['path'] ) . '</code></td><td>' . esc_html( number_format_i18n( (float) $s['ms'], 0 ) ) . '</td><td>' . (int) $s['q'] . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
