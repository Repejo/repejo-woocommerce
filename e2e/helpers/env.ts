import { readFileSync } from "node:fs";
import { join } from "node:path";

// Values e2e/setup.sh wrote. The process environment wins, so a run can
// point at another Repejo server without rerunning setup.
function load(): Record<string, string> {
  const path = join(__dirname, "..", ".env.local");
  let text: string;
  try {
    text = readFileSync(path, "utf8");
  } catch {
    throw new Error(`${path} is missing. Run e2e/setup.sh first (see README.md).`);
  }
  const values: Record<string, string> = {};
  for (const line of text.split("\n")) {
    const match = /^([A-Z_]+)=(.*)$/.exec(line);
    if (match) values[match[1]] = process.env[match[1]] ?? match[2];
  }
  return values;
}

const values = load();

function required(name: string): string {
  const value = values[name];
  if (!value) throw new Error(`${name} is not set in e2e/.env.local. Rerun e2e/setup.sh.`);
  return value;
}

export const env = {
  shopUrl: required("SHOP_URL"),
  repejoUrl: required("REPEJO_URL"),
  tenant: required("REPEJO_TENANT"),
  checkoutId: required("REPEJO_CHECKOUT_ID"),
  apiToken: required("REPEJO_API_TOKEN"),
  repejoEmail: required("REPEJO_EMAIL"),
  repejoPassword: required("REPEJO_PASSWORD"),
  stripeWebhookSecret: required("STRIPE_WEBHOOK_SECRET"),
};
