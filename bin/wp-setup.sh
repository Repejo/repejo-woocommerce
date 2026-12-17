#!/usr/bin/env bash
# Provisions the local WordPress + WooCommerce install for testing
# Repejo för WooCommerce. Idempotent: safe to re-run.
set -euo pipefail

SITE_URL="http://localhost:8081"
# WooCommerce needs more than the CLI image's default 128M memory limit.
WP="php -d memory_limit=1G /usr/local/bin/wp --path=/var/www/html"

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
$WP option update woocommerce_coming_soon 'no'
$WP option update woocommerce_enable_guest_checkout 'yes'

echo "Creating WooCommerce pages (shop, cart, checkout, my account)..."
$WP wc tool run install_pages --user=admin >/dev/null

# The plugin supports the classic (shortcode) checkout only. New stores get
# the block checkout, so replace it with the shortcode.
echo "Switching cart and checkout to the classic shortcodes..."
CART_ID="$($WP option get woocommerce_cart_page_id)"
CHECKOUT_ID="$($WP option get woocommerce_checkout_page_id)"
$WP post update "$CART_ID" --post_content='<!-- wp:shortcode -->[woocommerce_cart]<!-- /wp:shortcode -->' >/dev/null
$WP post update "$CHECKOUT_ID" --post_content='<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->' >/dev/null

# New stores get High-Performance Order Storage by default; test against it.
if [ "$($WP option get woocommerce_custom_orders_table_enabled)" != "yes" ]; then
  echo "Enabling High-Performance Order Storage (HPOS)..."
  $WP wc hpos enable
fi

echo "Activating the plugin..."
# While this transient is set, WooCommerce's setup wizard redirects and exits
# on admin_init, which ends `wp plugin activate` silently with status 0.
$WP transient delete _wc_activation_redirect >/dev/null
$WP plugin activate repejo-woocommerce
$WP plugin is-active repejo-woocommerce

create_product() {
  local sku="$1" name="$2" price="$3"
  if ! $WP wc product list --user=admin --sku="$sku" --field=id | grep -q .; then
    echo "Creating product $name ($price kr)..."
    $WP wc product create --user=admin \
      --name="$name" --sku="$sku" --regular_price="$price" \
      --virtual=true --status=publish >/dev/null
  fi
}
create_product REPEJO-290 'Gåvobevis Get' 290
create_product REPEJO-25 'Tryckt kort' 25
create_product REPEJO-50 'Gåvobevis Skolmaterial' 50

echo "Enabling bank transfer as a second payment method..."
$WP option update woocommerce_bacs_settings '{"enabled":"yes","title":"Banköverföring"}' --format=json

# Dev-only values so the gateway shows up; replace them with a test.repejo.se
# token, checkout and webhook secret to take real test payments.
if ! $WP option get woocommerce_repejo_settings >/dev/null 2>&1; then
  echo "Configuring the Repejo gateway with development values..."
  $WP option update woocommerce_repejo_settings '{"enabled":"yes","title":"Kort","order_button_text":"Betala","environment":"test","api_token":"dev-token","checkout_id":"chk_dev","short_code":"DEV01","webhook_secret":"dev-webhook-secret"}' --format=json
fi
if ! $WP option get woocommerce_repejo_swish_settings >/dev/null 2>&1; then
  $WP option update woocommerce_repejo_swish_settings '{"enabled":"yes","title":"Swish"}' --format=json
fi
if ! $WP option get woocommerce_repejo_invoice_settings >/dev/null 2>&1; then
  $WP option update woocommerce_repejo_invoice_settings '{"enabled":"yes","title":"Faktura"}' --format=json
fi

cat <<EOF

================================================================
  WordPress + WooCommerce is ready.

  Admin:     $SITE_URL/wp-admin   (admin / admin)
  Shop:      $SITE_URL/shop
  Checkout:  $SITE_URL/checkout

  Products:  Gåvobevis Get 290 kr, Tryckt kort 25 kr, Gåvobevis Skolmaterial 50 kr
  Webhook:   $SITE_URL/wp-json/repejo/v1/webhook (dev secret: dev-webhook-secret)
================================================================
EOF
