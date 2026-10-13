#!/usr/bin/env bash
# Provisions the local WordPress + WooCommerce install for testing
# Repejo för WooCommerce. Idempotent: safe to re-run.
set -euo pipefail

SITE_URL="http://localhost:8081"
WP="wp --path=/var/www/html"

echo "Waiting for WordPress core files to appear..."
for _ in $(seq 1 60); do
  [ -f /var/www/html/wp-load.php ] && break
  sleep 2
done

echo "Waiting for the database..."
until $WP db check >/dev/null 2>&1; do
  $WP core is-installed >/dev/null 2>&1 && break
  sleep 2
done

if ! $WP core is-installed >/dev/null 2>&1; then
  echo "Installing WordPress..."
  $WP core install \
    --url="$SITE_URL" \
    --title="Repejo WooCommerce Test" \
    --admin_user=admin \
    --admin_password=admin \
    --admin_email=admin@example.com \
    --skip-email
else
  echo "WordPress already installed."
fi

echo "Enabling pretty permalinks..."
$WP rewrite structure '/%postname%/' --hard

if ! $WP plugin is-installed woocommerce; then
  echo "Installing WooCommerce..."
  $WP plugin install woocommerce
fi
$WP plugin activate woocommerce

echo "Configuring the store for Sweden / SEK..."
$WP option update woocommerce_default_country 'SE'
$WP option update woocommerce_currency 'SEK'
$WP option update woocommerce_onboarding_profile '{"skipped":true}' --format=json

echo "Creating WooCommerce pages (shop, cart, checkout, my account)..."
$WP wc tool run install_pages --user=admin >/dev/null

# New stores get High-Performance Order Storage by default; test against it.
if [ "$($WP option get woocommerce_custom_orders_table_enabled)" != "yes" ]; then
  echo "Enabling High-Performance Order Storage (HPOS)..."
  $WP wc hpos enable
fi

echo "Activating the plugin..."
$WP plugin activate repejo-woocommerce

if ! $WP wc product list --user=admin --sku=REPEJO-TEST --field=id | grep -q .; then
  echo "Creating test product..."
  $WP wc product create --user=admin \
    --name='Testgåva' --sku='REPEJO-TEST' --regular_price='100' \
    --virtual=true --status=publish >/dev/null
else
  echo "Test product already exists."
fi

cat <<EOF

================================================================
  WordPress + WooCommerce is ready.

  Admin:     $SITE_URL/wp-admin   (admin / admin)
  Shop:      $SITE_URL/shop
  Checkout:  $SITE_URL/checkout

  Test product: "Testgåva" (SKU REPEJO-TEST, 100 kr)
================================================================
EOF
