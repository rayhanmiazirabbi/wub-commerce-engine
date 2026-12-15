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

# Diagnostics: the zip as PHP and WordPress itself see it.
ls -la "$zip"
php -r '$z = new ZipArchive(); $r = $z->open( $argv[1], ZipArchive::CHECKCONS ); echo "ZipArchive open: ", var_export( $r, true ), ", entries: ", $z->numFiles ?? 0, ", first: ", $z->getNameIndex( 0 ), PHP_EOL;' "$zip"
SMOKE_ZIP="$zip" wp eval 'require_once ABSPATH . "wp-admin/includes/file.php"; WP_Filesystem(); $d = get_temp_dir() . "unzip-check"; $r = unzip_file( getenv( "SMOKE_ZIP" ), $d ); echo "unzip_file: ", is_wp_error( $r ) ? $r->get_error_code() . " " . $r->get_error_message() : "ok", "; top level: ", implode( ",", array_diff( scandir( $d ) ?: [], [ ".", ".." ] ) ), PHP_EOL;'
echo "filesystem method: $(wp eval 'require_once ABSPATH . "wp-admin/includes/file.php"; echo get_filesystem_method();')"

if [[ $type == theme ]]; then
	wp theme install "$zip" --activate --debug 2>&1 | sed '/^Debug (bootstrap)/d' | tail -n 60
	wp theme list
	test "$(wp theme list --status=active --field=name)" = "$slug"
	test "$(wp theme get "$slug" --field=version)" = "$version"
else
	wp plugin install "$zip" --activate --debug 2>&1 | sed '/^Debug (bootstrap)/d' | tail -n 60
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

php -S 127.0.0.1:8080 -t "$wp_dir" > /tmp/php-server.log 2>&1 &
server_pid=$!
sleep 2

for path in "${paths[@]}"; do
	code=$(curl -s -o /tmp/page.html -w '%{http_code}' "http://127.0.0.1:8080$path")
	echo "$code $path"
	[[ $code =~ ^(200|301|302)$ ]] || { echo "::error::$path returned $code"; exit 1; }
done

if grep -E "PHP (Fatal|Parse) error|${type}s/$slug/" "$debug_log" 2>/dev/null; then
	echo "::error::PHP errors from the $type (see above)"
	exit 1
fi
echo "Smoke test passed: $slug $version"
