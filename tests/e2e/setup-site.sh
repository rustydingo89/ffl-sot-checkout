#!/usr/bin/env bash
# Build a THROWAWAY local WordPress + WooCommerce site for the browser tests.
#
#   tests/e2e/setup-site.sh [SITE_DIR]      (default: $RUNNER_TEMP/ffl-e2e-site or /tmp/ffl-e2e-site)
#
# Set E2E_PLUGIN_ZIP=/path/ffl-sot-checkout.zip to install the built zip instead
# of symlinking this working tree.
#
# SQLite instead of MySQL, PHP's built-in server instead of Apache, and only
# fake data (demo/seed.php, the two fake states YY and ZZ, the demo dealer
# fixtures). Never point this at a real store. Versions are pinned so CI does
# not change under us; bump them on purpose.
set -euo pipefail

WP_VERSION="${WP_VERSION:-7.1.5}"
WC_VERSION="${WC_VERSION:-11.3.1}"
SQLITE_VERSION="${SQLITE_VERSION:-3.1.3}"
WPCLI_VERSION="${WPCLI_VERSION:-3.0.1}"
PORT="${E2E_PORT:-8889}"

REPO="$(cd "$(dirname "$0")/../.." && pwd)"
SITE="${1:-${E2E_SITE:-${RUNNER_TEMP:-/tmp}/ffl-e2e-site}}"
CACHE="${E2E_CACHE:-$HOME/.cache/ffl-sot-e2e}"
WP_ROOT="$SITE/wordpress"
URL="http://127.0.0.1:$PORT"

mkdir -p "$CACHE" "$SITE"
fetch() { # url dest: download once into the cache
  if [ ! -s "$2" ]; then
    curl -fsSL --retry 3 -o "$2.part" "$1"
    mv "$2.part" "$2"
  fi
}
fetch "https://github.com/wp-cli/wp-cli/releases/download/v$WPCLI_VERSION/wp-cli-$WPCLI_VERSION.phar" "$CACHE/wp-cli-$WPCLI_VERSION.phar"
fetch "https://wordpress.org/wordpress-$WP_VERSION.zip" "$CACHE/wordpress-$WP_VERSION.zip"
fetch "https://downloads.wordpress.org/plugin/woocommerce.$WC_VERSION.zip" "$CACHE/woocommerce-$WC_VERSION.zip"
fetch "https://downloads.wordpress.org/plugin/sqlite-database-integration.$SQLITE_VERSION.zip" "$CACHE/sqlite-$SQLITE_VERSION.zip"

WP="php -d memory_limit=512M $CACHE/wp-cli-$WPCLI_VERSION.phar --path=$WP_ROOT --quiet"

rm -rf "$WP_ROOT" "$SITE/mail"
mkdir -p "$SITE/mail"
unzip -q "$CACHE/wordpress-$WP_VERSION.zip" -d "$SITE"
unzip -q "$CACHE/woocommerce-$WC_VERSION.zip" -d "$WP_ROOT/wp-content/plugins"
unzip -q "$CACHE/sqlite-$SQLITE_VERSION.zip" -d "$WP_ROOT/wp-content/plugins"
cp "$WP_ROOT/wp-content/plugins/sqlite-database-integration/db.copy" "$WP_ROOT/wp-content/db.php"
if [ -n "${E2E_PLUGIN_ZIP:-}" ]; then
  # Test the zip users install (CI does this), not the working tree.
  unzip -q "$E2E_PLUGIN_ZIP" -d "$WP_ROOT/wp-content/plugins"
else
  ln -s "$REPO" "$WP_ROOT/wp-content/plugins/ffl-sot-checkout"
fi
mkdir -p "$WP_ROOT/wp-content/mu-plugins"
cp "$REPO/demo/ffl-sot-demo.php" "$REPO/tests/e2e/site/e2e-mail-capture.php" "$WP_ROOT/wp-content/mu-plugins/"
cp "$REPO/tests/e2e/site/router.php" "$SITE/router.php"

cat > "$WP_ROOT/wp-config.php" <<PHP
<?php
// THROWAWAY E2E SITE. Fake data only.
define( 'DB_NAME', 'e2e' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'DB_ENGINE', 'sqlite' );
define( 'WP_HOME', '$URL' );
define( 'WP_SITEURL', '$URL' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'FFL_SOT_DEMO_FIXTURE', true );
\$table_prefix = 'wp_';
foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as \$k ) { define( \$k, 'e2e-only-' . \$k ); }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
PHP

$WP core install --url="$URL" --title="Demo Range & Supply (FAKE)" \
  --admin_user=e2e-admin --admin_password=e2e-only-password --admin_email=admin@example.test --skip-email
$WP plugin activate woocommerce ffl-sot-checkout
# Quiet WooCommerce's onboarding screens (ignore "value unchanged" errors).
$WP option update woocommerce_onboarding_profile '{"skipped":true}' --format=json || true
$WP option update woocommerce_show_marketplace_suggestions no || true
$WP option update woocommerce_allow_tracking no || true
$WP eval 'WC_Install::create_pages();'
# Sell to the US only, so the checkout opens with the country already set.
$WP option update woocommerce_allowed_countries specific
$WP option update woocommerce_specific_allowed_countries '["US"]' --format=json
$WP option update woocommerce_default_customer_address base
$WP rewrite structure '/%postname%/'
${WP/--quiet/} eval-file "$REPO/demo/seed.php" > "$SITE/seed.out"
${WP/--quiet/} ffl-sot import --ffl="$REPO/tests/fixtures/0000-ffl-list.demo.csv" --zcta="$REPO/tests/fixtures/zcta.demo.txt" --month=0000 --min-rows=1
# The wizard test walks the wizard from the start.
$WP option delete ffl_sot_setup >/dev/null 2>&1 || true

# A `wp` wrapper the specs use to reset state.
printf '#!/usr/bin/env bash\nexec php -d memory_limit=512M %q --path=%q "$@"\n' "$CACHE/wp-cli-$WPCLI_VERSION.phar" "$WP_ROOT" > "$SITE/wp"
chmod +x "$SITE/wp"

# Product ids for the tests, from the seed's own output.
php -r '$o = file_get_contents($argv[1]); preg_match("/(\{.*\})/", $o, $m); file_put_contents($argv[2], $m[1]);' "$SITE/seed.out" "$SITE/products.json"
echo "E2E site ready in $SITE ($URL). Products: $(cat "$SITE/products.json")"
