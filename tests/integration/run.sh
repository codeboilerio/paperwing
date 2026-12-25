#!/usr/bin/env bash
# Real WordPress + WooCommerce run for CI: installs the given versions, installs Paperwing from
# `git archive HEAD`, creates orders for each VAT case through WooCommerce, and exports every
# invoice file into $OUT for bin/validate.sh.
#
# Usage: tests/integration/run.sh <wp-version> <wc-version> <out-dir>
# Needs: wp-cli on PATH, MySQL on 127.0.0.1:3306 (root / root).
set -euo pipefail
WP_VERSION=$1
WC_VERSION=$2
OUT=$(mkdir -p "$3" && cd "$3" && pwd)
REPO=$(cd "$(dirname "$0")/../.." && pwd)
SITE=$(mktemp -d)
wpc() { wp --path="$SITE" "$@"; }

wpc core download --version="$WP_VERSION" --skip-content --force
wpc config create --dbname=paperwing_ci --dbuser=root --dbpass=root --dbhost=127.0.0.1:3306 \
	--extra-php <<'PHP'
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
PHP
wpc db create
wpc core install --url=http://localhost --title=CI --admin_user=admin --admin_password=ci-only --admin_email=ci@example.test --skip-email
mkdir -p "$SITE/wp-content/plugins" "$SITE/wp-content/themes"
if [ "$WC_VERSION" = "latest" ]; then
	wpc plugin install woocommerce --activate
else
	wpc plugin install woocommerce --version="$WC_VERSION" --activate
fi
mkdir -p "$SITE/wp-content/plugins/paperwing"
git -C "$REPO" archive HEAD | tar -x -C "$SITE/wp-content/plugins/paperwing"
# WooCommerce redirects to its setup wizard on the first admin load, which stops wp-cli.
wpc transient delete _wc_activation_redirect || true
wpc option update woocommerce_onboarding_profile '{"skipped":true}' --format=json
wpc plugin activate paperwing
wpc plugin list
cat "$SITE/wp-content/debug.log" 2>/dev/null || true
wpc plugin is-active paperwing
wpc eval 'echo "WordPress " . get_bloginfo( "version" ) . ", WooCommerce " . WC()->version . ", PHP " . PHP_VERSION . "\n";'

wpc eval-file "$REPO/tests/integration/shop.php"
wpc eval-file "$REPO/tests/integration/orders.php" | tee "$OUT/orders.txt"
wpc eval-file "$REPO/tests/integration/export.php" "$OUT" | tee "$OUT/checks.txt"

# Every invoice must pass the plugin's own checks.
if grep -q '"error"' "$OUT/checks.txt"; then
	echo "Paperwing checks reported errors" >&2
	exit 1
fi
# Fail on PHP errors or warnings from Paperwing.
if [ -f "$SITE/wp-content/debug.log" ] && grep -E 'PHP (Fatal|Warning|Notice|Deprecated).*plugins/paperwing' "$SITE/wp-content/debug.log"; then
	echo "PHP notices from Paperwing" >&2
	exit 1
fi
echo "integration ok"
