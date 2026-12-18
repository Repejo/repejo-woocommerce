#!/usr/bin/env bash
# Sets up the e2e suite: the Docker shop on :8081, a checkout and a webhook in
# a running local Repejo dev server, the plugin settings, and e2e/.env.local.
# Idempotent: safe to re-run.
#
#   REPEJO_DIR=~/code/repejo REPEJO_PORT=4240 REPEJO_SIM_PORT=4241 ./setup.sh
#
# REPEJO_DIR is a Repejo checkout whose dev server runs on REPEJO_PORT, with
# its merchant simulator on REPEJO_SIM_PORT. Nothing secret is stored in this
# repository: the values are read from REPEJO_DIR and the running server.
set -euo pipefail

E2E_DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT_DIR="$(dirname "$E2E_DIR")"
: "${REPEJO_DIR:?Set REPEJO_DIR to the Repejo checkout that runs the dev server}"
REPEJO_PORT="${REPEJO_PORT:-4240}"
REPEJO_SIM_PORT="${REPEJO_SIM_PORT:-4241}"
REPEJO_DIR="$(cd "$REPEJO_DIR" && pwd)"

cd "$ROOT_DIR"

wp() {
	docker compose exec -T -u www-data wordpress php -d memory_limit=1G /usr/local/bin/wp "$@"
}

# The dev Stripe webhook secret and the seeded back-office login live in the
# Repejo checkout, not here.
STRIPE_WEBHOOK_SECRET="$(grep -rh 'const STRIPE_WEBHOOK_SECRET = "' "$REPEJO_DIR/playwright/tests" | sed -n 's/.*STRIPE_WEBHOOK_SECRET = "\([^"]*\)".*/\1/p' | head -1)"
SEEDS="$REPEJO_DIR/lib/repejo/merchant_sim/seeds.ex"
REPEJO_EMAIL="$(sed -n 's/.*@primary_user_email "\([^"]*\)".*/\1/p' "$SEEDS" | head -1)"
REPEJO_PASSWORD="$(sed -n 's/.*@seed_password "\([^"]*\)".*/\1/p' "$SEEDS" | head -1)"
for value in STRIPE_WEBHOOK_SECRET REPEJO_EMAIL REPEJO_PASSWORD; do
	[ -n "${!value}" ] || { echo "Could not read $value from $REPEJO_DIR." >&2; exit 1; }
done

echo "Checking the Repejo dev server on :$REPEJO_PORT..."
curl -fsS -o /dev/null "http://localhost:$REPEJO_PORT/users/log_in" ||
	{ echo "No Repejo dev server on :$REPEJO_PORT. Start it in $REPEJO_DIR first." >&2; exit 1; }

echo "Opening the merchant simulator once, which seeds the API token..."
curl -fsS -o /dev/null "http://localhost:$REPEJO_SIM_PORT/"

echo "Starting the shop..."
docker compose up -d --wait
docker compose run --rm setup

echo "Installing WP-CLI in the WordPress container..."
docker compose run --rm -T --entrypoint cat setup /usr/local/bin/wp >"$E2E_DIR/.wp-cli.phar"
docker compose cp "$E2E_DIR/.wp-cli.phar" wordpress:/usr/local/bin/wp
docker compose exec -T wordpress chmod 755 /usr/local/bin/wp
rm "$E2E_DIR/.wp-cli.phar"

echo "Creating the checkout and the webhook in Repejo..."
REPEJO_JSON="$(cd "$REPEJO_DIR" && task run-script-attached -- "$E2E_DIR/repejo-setup.exs" "$REPEJO_EMAIL" 2>&1 | sed -n 's/^E2E_JSON=//p')"
[ -n "$REPEJO_JSON" ] || { echo "repejo-setup.exs printed no E2E_JSON line." >&2; exit 1; }
json() { node -e 'process.stdout.write(String(JSON.parse(process.argv[1])[process.argv[2]]))' "$REPEJO_JSON" "$1"; }

echo "Configuring the plugin's three gateways against Repejo on :$REPEJO_PORT..."
# The card gateway's options hold the connection all three gateways share.
node -e '
const r = JSON.parse(process.argv[1]);
process.stdout.write(JSON.stringify({
  enabled: "yes", title: "Kort", description: "", order_button_text: "Betala",
  environment: "test", api_token: r.api_token, checkout_id: r.checkout_id,
  short_code: r.short_code, webhook_secret: r.webhook_secret, address_lookup: "yes", checkout_page: "yes",
}));' "$REPEJO_JSON" | wp option update woocommerce_repejo_settings --format=json
wp option update woocommerce_repejo_swish_settings \
  '{"enabled":"yes","title":"Swish","description":"","order_button_text":"Betala"}' --format=json
wp option update woocommerce_repejo_invoice_settings \
  '{"enabled":"yes","title":"Faktura","description":"","order_button_text":"Betala"}' --format=json
# Repejo's checkout page takes over only when every gateway is Repejo's.
wp option patch update woocommerce_bacs_settings enabled no >/dev/null 2>&1 || true
wp option update repejo_dev_repejo_port "$REPEJO_PORT"
wp option delete repejo_dev_mock_api >/dev/null 2>&1 || true
wp option update repejo_dev_log_webhooks yes
wp option update repejo_dev_keep_unpaid_orders yes
wp option update woocommerce_hold_stock_minutes 60

echo "Creating the e2e products and coupon..."
product() {
	local sku="$1" name="$2" price="$3"
	if ! wp wc product list --user=admin --sku="$sku" --field=id | grep -q .; then
		wp wc product create --user=admin --name="$name" --sku="$sku" --regular_price="$price" \
			--virtual=true --manage_stock=true --stock_quantity=100000 --status=publish >/dev/null
	fi
}
# The Swish mock pays every amount at once except 112 kr (never answered) and
# 273 kr (paid after a minute).
product E2E-100 'E2E Vara 100' 100
product E2E-50 'E2E Vara 50' 50
product E2E-112 'E2E Swish väntar' 112
product E2E-273 'E2E Swish långsam' 273
product E2E-290 'E2E Get' 290
if ! wp wc shop_coupon list --user=admin --code=e2e10 --field=id | grep -q .; then
	wp wc shop_coupon create --user=admin --code=e2e10 --discount_type=fixed_cart --amount=10 >/dev/null
fi

umask 077
cat >"$E2E_DIR/.env.local" <<EOF
# Written by e2e/setup.sh. Not committed.
SHOP_URL=http://localhost:8081
REPEJO_URL=http://localhost:$REPEJO_PORT
REPEJO_TENANT=$(json tenant)
REPEJO_CHECKOUT_ID=$(json checkout_id)
REPEJO_SHORT_CODE=$(json short_code)
REPEJO_API_TOKEN=$(json api_token)
REPEJO_EMAIL=$REPEJO_EMAIL
REPEJO_PASSWORD=$REPEJO_PASSWORD
STRIPE_WEBHOOK_SECRET=$STRIPE_WEBHOOK_SECRET
EOF

echo "Ready. Run the suite with: cd e2e && npx playwright test"
