<?php
// Standalone smoke test (no WordPress): php tests/smoke/diagnostics.php
define( 'ABSPATH', 'x' );
foreach ( array( 'MB_IN_BYTES' => 1048576, 'KB_IN_BYTES' => 1024, 'HOUR_IN_SECONDS' => 3600 ) as $k => $v ) {
	define( $k, $v );
}
function esc_html__( $s ) { return $s; }
function __( $s ) { return $s; }
$d = dirname( __DIR__, 2 ) . '/src/Modules/Diagnostics/';
require $d . 'Stats.php';
// DiagnosticsPage::served_from_cache is static and WordPress-free.
require $d . 'DiagnosticsPage.php';
use WubEngine\Modules\Diagnostics\Stats as S;
use WubEngine\Modules\Diagnostics\DiagnosticsPage as P;
function eq( $a, $b, $m ) { echo ( $a === $b ? 'PASS' : 'FAIL' ) . " $m\n"; if ( $a !== $b ) { var_dump( $a, $b ); } }
eq( S::percentile( array( 10.0, 20.0, 30.0, 40.0 ), 50 ), 20.0, 'median nearest rank' );
eq( S::percentile( array( 1.0, 2.0, 3.0, 4.0, 5.0, 6.0, 7.0, 8.0, 9.0, 10.0 ), 95 ), 10.0, 'p95' );
eq( S::percentile( array(), 95 ), 0.0, 'empty' );
$now = 100000;
$s   = array(
	array( 't' => $now - 10, 'kind' => 'page', 'path' => '/', 'ms' => 100.0, 'mem' => 2097152, 'q' => 40, 'assets' => array( 'theme' => array( 'n' => 2, 'raw' => 0, 'gz' => 2048 ) ) ),
	array( 't' => $now - 3700, 'kind' => 'page', 'path' => '/a', 'ms' => 300.0, 'mem' => 4194304, 'q' => 60, 'assets' => array( 'theme' => array( 'n' => 4, 'raw' => 0, 'gz' => 4096 ) ) ),
);
$sum = S::summary( $s );
eq( $sum['mem_mb'], 4.0, 'peak mem' );
eq( $sum['queries'], 50.0, 'avg queries' );
$h = S::hourly( $s, $now );
eq( count( $h ), 24, '24 buckets' );
eq( $h[23]['count'], 1, 'now bucket' );
eq( $h[22]['median'], 300.0, 'hour-ago bucket' );
eq( S::assets( $s )['theme'], array( 'files' => 3.0, 'gz_kb' => 3.0 ), 'asset avg' );
$r = S::routes( array( array( 'path' => '/x', 'ms' => 5.0 ), array( 'path' => '/y', 'ms' => 50.0 ), array( 'path' => '/x', 'ms' => 7.0 ) ) );
eq( $r[0]['route'], '/y', 'slowest route first' );
eq( P::served_from_cache( array( 'CF-Cache-Status' => 'HIT' ) ), true, 'cloudflare hit' );
eq( P::served_from_cache( array( 'cf-cache-status' => 'DYNAMIC' ) ), false, 'cloudflare dynamic' );
eq( P::served_from_cache( array( 'X-Litespeed-Cache' => 'hit,private' ) ), true, 'litespeed hit' );
eq( P::served_from_cache( array( 'Age' => '0' ) ), false, 'age 0' );
eq( P::served_from_cache( array( 'Age' => '30' ) ), true, 'age 30' );
eq( P::served_from_cache( array( 'Content-Type' => 'text/html' ) ), null, 'no cache headers' );
