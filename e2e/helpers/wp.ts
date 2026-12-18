import { execFileSync } from "node:child_process";
import { join } from "node:path";

const ROOT = join(__dirname, "..", "..");

function compose(args: string[], input?: string): string {
  return execFileSync("docker", ["compose", "exec", "-T", "-u", "www-data", "wordpress", ...args], {
    cwd: ROOT,
    input,
    encoding: "utf8",
    maxBuffer: 256 * 1024 * 1024,
    stdio: ["pipe", "pipe", "pipe"],
  });
}

/** Runs WP-CLI in the shop's container. */
export function wp(...args: string[]): string {
  return compose(["php", "-d", "memory_limit=1G", "/usr/local/bin/wp", ...args]).trim();
}

/** Runs PHP inside WordPress and returns what it echoes, parsed as JSON. */
function evalJson<T>(php: string, ...args: string[]): T {
  const out = compose(
    ["php", "-d", "memory_limit=1G", "/usr/local/bin/wp", "eval-file", "-", ...args],
    `<?php\n${php}`,
  );
  return JSON.parse(out.slice(out.indexOf("{"))) as T;
}

export type OrderState = {
  id: number;
  key: string;
  status: string;
  total: string;
  paid: boolean;
  sessionId: string;
  sessionIds: string[];
  sessionToken: string;
  receivableId: string;
  paymentMethod: string;
  gateway: string;
  billing: { firstName: string; lastName: string; address1: string; postcode: string; city: string };
  company: string;
  organisationNumber: string;
  fees: { name: string; total: string; line: string }[];
  meta: string;
  notes: string[];
};

const ORDER_STATE = `
$o = wc_get_order( (int) $args[0] );
$ids = $o->get_meta( '_repejo_session_ids' );
echo wp_json_encode( array(
  'id'            => $o->get_id(),
  'key'           => $o->get_order_key(),
  'status'        => $o->get_status(),
  'total'         => $o->get_total(),
  'paid'          => $o->is_paid(),
  'sessionId'     => (string) $o->get_meta( '_repejo_session_id' ),
  'sessionIds'    => is_array( $ids ) ? array_values( $ids ) : array(),
  'sessionToken'  => (string) $o->get_meta( '_repejo_session_token' ),
  'receivableId'  => (string) $o->get_meta( '_repejo_receivable_id' ),
  'paymentMethod' => (string) $o->get_meta( '_repejo_payment_method' ),
  'gateway'       => $o->get_payment_method(),
  'billing'       => array(
    'firstName' => $o->get_billing_first_name(),
    'lastName'  => $o->get_billing_last_name(),
    'address1'  => $o->get_billing_address_1(),
    'postcode'  => $o->get_billing_postcode(),
    'city'      => $o->get_billing_city(),
  ),
  'company'            => $o->get_billing_company(),
  'organisationNumber' => (string) $o->get_meta( '_repejo_organisation_number' ),
  'fees'          => array_values( array_map( function ( $f ) { return array( 'name' => $f->get_name(), 'total' => wc_format_decimal( $f->get_total(), 2 ), 'line' => (string) $f->get_meta( '_repejo_line' ) ); }, $o->get_items( 'fee' ) ) ),
  'meta'          => wp_json_encode( array_map( function ( $m ) { return $m->get_data(); }, $o->get_meta_data() ) ),
  'notes'         => array_map( function ( $n ) { return $n->content; }, wc_get_order_notes( array( 'order_id' => $o->get_id(), 'order' => 'ASC' ) ) ),
) );
`;

export function order(id: number): OrderState {
  return evalJson<OrderState>(ORDER_STATE, String(id));
}

/** The newest order whose billing email is `email`, or null. */
export function orderIdByEmail(email: string): number | null {
  const { id } = evalJson<{ id: number | null }>(
    `$ids = wc_get_orders( array( 'billing_email' => $args[0], 'limit' => 1, 'orderby' => 'id', 'order' => 'DESC', 'return' => 'ids' ) );
echo wp_json_encode( array( 'id' => $ids ? (int) $ids[0] : null ) );`,
    email,
  );
  return id;
}

export function orderCountByEmail(email: string): number {
  const { count } = evalJson<{ count: number }>(
    `echo wp_json_encode( array( 'count' => count( wc_get_orders( array( 'billing_email' => $args[0], 'limit' => -1, 'return' => 'ids' ) ) ) ) );`,
    email,
  );
  return count;
}

export function stock(sku: string): number {
  const { stock } = evalJson<{ stock: number }>(
    `echo wp_json_encode( array( 'stock' => wc_get_product( wc_get_product_id_by_sku( $args[0] ) )->get_stock_quantity() ) );`,
    sku,
  );
  return stock;
}

export type Webhook = {
  at: string;
  event_id: string;
  type: string;
  body: { event_type: string; data: Record<string, any> } | null;
};

/** Every webhook the shop received, from the dev log mu-plugin. */
export function webhooks(): Webhook[] {
  const text = compose(["sh", "-c", "cat wp-content/repejo-webhooks.log 2>/dev/null || true"]);
  return text
    .split("\n")
    .filter(Boolean)
    .map((line) => JSON.parse(line) as Webhook);
}

/** The webhooks that belong to the order: by metadata, session or receivable. */
export function webhooksFor(state: OrderState): Webhook[] {
  return webhooks().filter(({ body }) => {
    const data = body?.data;
    if (typeof data !== "object" || data === null) return false;
    if (data.metadata?.wc_order_id === String(state.id)) return true;
    if (state.sessionIds.includes(data.id)) return true;
    if (state.receivableId === "") return false;
    return data.id === state.receivableId || data.receivable_id === state.receivableId;
  });
}
