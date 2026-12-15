#!/usr/bin/env bash
# Installs a packaged zip into a throwaway WordPress + WooCommerce site, checks
# it activates at the expected version with the GitHub updater registered, and
# requests storefront pages. Fails on HTTP errors or PHP errors from the package.
#
# Usage: bin/smoke-test.sh <theme|plugin> <slug> <zip> <expected-version>
# Needs: wp-cli, php, curl and the MySQL service of a GitHub ubuntu runner.
set -euo pipefail

type=$1
slug=$2
zip=$(realpath "$3")
version=$4
wp_dir=$(mktemp -d)
debug_log=/tmp/wp-debug.log
server_pid=

on_exit() {
	status=$?
	set +x
	if [[ $status -ne 0 ]]; then
		echo "::group::WordPress debug.log (last 80 lines)"
		tail -n 80 "$debug_log" 2>/dev/null || echo "(empty)"
		echo "::endgroup::"
		echo "::group::PHP server log"
		cat /tmp/php-server.log 2>/dev/null || echo "(empty)"
		echo "::endgroup::"
	fi
	[[ -n $server_pid ]] && kill "$server_pid" 2>/dev/null
	exit "$status"
}
trap on_exit EXIT
set -x

sudo systemctl start mysql.service
mysql -uroot -proot -e 'DROP DATABASE IF EXISTS wp; CREATE DATABASE wp;'
rm -f "$debug_log"

cd "$wp_dir"
wp core download
wp config create --dbname=wp --dbuser=root --dbpass=root --dbhost=127.0.0.1 --extra-php <<PHP
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '$debug_log' );
define( 'WP_DEBUG_DISPLAY', false );
PHP
wp core install --url=http://127.0.0.1:8080 --title=Smoke --admin_user=smoke \
	--admin_password="$(openssl rand -hex 16)" --admin_email=smoke@example.test --skip-email
wp rewrite structure '/%postname%/'
wp plugin install woocommerce --activate

# WP-CLI fakes an admin request for install commands, which fires admin_init;
# right after activation WooCommerce's setup wizard redirects and exits there,
# silently aborting the install. Clear that flag and install in CLI context.
wp transient delete _wc_activation_redirect || true

# The zip as WordPress itself unpacks it.
SMOKE_ZIP="$zip" wp eval '
	require_once ABSPATH . "wp-admin/includes/file.php";
	WP_Filesystem();
	$dir = get_temp_dir() . "smoke-unzip";
	$result = unzip_file( getenv( "SMOKE_ZIP" ), $dir );
	if ( is_wp_error( $result ) ) { WP_CLI::error( "unzip_file: " . $result->get_error_message() ); }
	$top = array_values( array_diff( scandir( $dir ) ?: [], [ ".", ".." ] ) );
	WP_CLI::log( "unzip_file ok, top level: " . implode( ",", $top ) );
'

if [[ $type == theme ]]; then
	wp theme install "$zip" --activate --context=cli
	wp theme list
	test "$(wp theme list --status=active --field=name)" = "$slug"
	test "$(wp theme get "$slug" --field=version)" = "$version"
else
	wp plugin install "$zip" --activate --context=cli
	wp plugin list
	test "$(wp plugin get "$slug" --field=status)" = "active"
	test "$(wp plugin get "$slug" --field=version)" = "$version"
fi
wp eval "exit( has_filter( 'update_${type}s_github.com' ) ? 0 : 1 );"

product=$(wp post create --post_type=product --post_status=publish --post_title='Smoke product' --porcelain)
wp post meta update "$product" _regular_price 100
wp post meta update "$product" _price 100

paths=( / "/?p=$product" "/?post_type=product" "/?s=smoke" /wp-json/ /wp-login.php )
for option in woocommerce_cart_page_id woocommerce_checkout_page_id woocommerce_myaccount_page_id; do
	id=$(wp option get "$option" 2>/dev/null || true)
	[[ $id =~ ^[1-9][0-9]*$ ]] && paths+=( "/?page_id=$id" )
done

# The runner's PHP 8.2 built-in server segfaulted intermittently (null pointer
# inside the PHP binary, on different pages, with or without our code), most
# likely in opcache/JIT. Serve without them so the smoke test stays deterministic.
php -d opcache.enable=0 -d opcache.enable_cli=0 -d opcache.jit=disable \
	-S 127.0.0.1:8080 -t "$wp_dir" > /tmp/php-server.log 2>&1 &
server_pid=$!
sleep 2

for path in "${paths[@]}"; do
	code=$(curl -s -o /tmp/page.html -w '%{http_code}' "http://127.0.0.1:8080$path") || code="no response (curl exit $?)"
	echo "$code $path"
	if [[ ! $code =~ ^(200|301|302)$ ]]; then
		echo "::error::$path returned $code"
		if ! kill -0 "$server_pid" 2>/dev/null; then
			wait "$server_pid" && echo "PHP server exited with status 0" || echo "PHP server exited with status $? (139 = segfault)"
			server_pid=
		fi
		sudo dmesg 2>/dev/null | tail -n 5 || true
		echo "::group::Same request in-process via WP-CLI"
		SMOKE_PATH="$path" wp eval '
			$path  = (string) wp_parse_url( getenv( "SMOKE_PATH" ), PHP_URL_PATH );
			$route = str_starts_with( $path, "/wp-json" ) ? substr( $path, 8 ) : null;
			if ( null === $route ) { WP_CLI::log( "not a REST path" ); return; }
			$response = rest_do_request( new WP_REST_Request( "GET", "" === $route ? "/" : $route ) );
			WP_CLI::log( "rest_do_request status: " . $response->get_status() . ", bytes: " . strlen( (string) wp_json_encode( $response->get_data() ) ) );
		' || echo "wp eval exited with status $?"
		echo "::endgroup::"
		exit 1
	fi
done

if grep -E "PHP (Fatal|Parse) error|${type}s/$slug/" "$debug_log" 2>/dev/null; then
	echo "::error::PHP errors from the $type (see above)"
	exit 1
fi
echo "Smoke test passed: $slug $version"
