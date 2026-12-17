import { createHmac, randomUUID } from "node:crypto";
import type { Page } from "@playwright/test";

import { env } from "./env";

// Stripe.js stand-in, as in Repejo's merchant_sim_payment_element.spec.ts: the
// card field is a plain input, confirmPayment answers without Stripe and
// declines once when window.__rpDeclineNext is set. The paid state then comes
// from a forged, signed payment_intent.succeeded (forgeCardPaid).
const STRIPE_JS = `
(function() {
  function makeElement(type) {
    var listeners = {};
    function fire(name, payload) {
      (listeners[name] || []).forEach(function(h) { h(payload); });
    }
    return {
      on: function(name, h) { (listeners[name] = listeners[name] || []).push(h); },
      off: function() {},
      update: function() {},
      mount: function(container) {
        if (type === 'payment') {
          var input = container.ownerDocument.createElement('input');
          input.setAttribute('data-testid', 'mock-card-number');
          input.addEventListener('input', function() {
            fire('change', { complete: input.value.length >= 16 });
          });
          container.appendChild(input);
          this._node = input;
          return;
        }
        setTimeout(function() {
          fire('availablepaymentmethodschange', {
            elementType: 'expressCheckout',
            paymentMethods: { applePay: { available: false }, googlePay: { available: false } }
          });
          fire('ready', { elementType: 'expressCheckout', availablePaymentMethods: { applePay: false, googlePay: false } });
        }, 10);
      },
      focus: function() { if (this._node) this._node.focus(); },
      unmount: function() { if (this._node) this._node.remove(); },
      destroy: function() {}
    };
  }

  window.Stripe = function() {
    return {
      elements: function(opts) {
        return {
          _opts: opts,
          create: function(type) { return makeElement(type); },
          update: function(o) { Object.assign(this._opts, o); },
          submit: function() {
            var field = document.querySelector('[data-testid="mock-card-number"]');
            return Promise.resolve(field && field.value.length >= 16
              ? {}
              : { error: { type: 'validation_error', message: 'Kortnumret är ofullständigt.' } });
          }
        };
      },
      confirmPayment: function(args) {
        window.__rpConfirms = (window.__rpConfirms || []).concat([args.clientSecret]);
        if (window.__rpDeclineNext) {
          window.__rpDeclineNext = false;
          return Promise.resolve({ error: { type: 'card_error', code: 'card_declined', message: 'Kortet nekades.' } });
        }
        return Promise.resolve({ paymentIntent: { status: 'succeeded' } });
      }
    };
  };
})();
`;

export async function mockStripe(page: Page): Promise<void> {
  await page.route("**/js.stripe.com/**", (route) =>
    route.fulfill({ status: 200, contentType: "application/javascript", body: STRIPE_JS }),
  );
}

export function confirms(page: Page): Promise<string[]> {
  return page.evaluate(() => (window as unknown as { __rpConfirms?: string[] }).__rpConfirms ?? []);
}

export async function declineNextCard(page: Page): Promise<void> {
  await page.evaluate(() => {
    (window as unknown as { __rpDeclineNext: boolean }).__rpDeclineNext = true;
  });
}

/**
 * Tells Repejo, as Stripe would, that the card payment of the session with
 * `sessionToken` succeeded.
 */
export async function forgeCardPaid(sessionToken: string, amountOre: number): Promise<void> {
  const params = new URLSearchParams({ tenant: env.tenant, session_token: sessionToken });
  const res = await fetch(`${env.repejoUrl}/dev/onetime-gifts/latest?${params}`);
  if (!res.ok) throw new Error(`no one-time gift for the session: ${res.status}`);
  const gift = (await res.json()) as { id: string; payer_id: string };

  const payload = JSON.stringify({
    id: `evt_test_${randomUUID()}`,
    object: "event",
    type: "payment_intent.succeeded",
    data: {
      object: {
        id: `pi_test_${randomUUID()}`,
        object: "payment_intent",
        amount: amountOre,
        currency: "sek",
        metadata: {
          rp_tenant_id: env.tenant,
          rp_payer_id: gift.payer_id,
          rp_checkout_id: env.checkoutId,
          rp_session_token: sessionToken,
          rp_payment_method: "card",
          rp_onetime_gift_id: gift.id,
        },
      },
    },
  });
  const timestamp = Math.floor(Date.now() / 1000);
  const signature = createHmac("sha256", env.stripeWebhookSecret)
    .update(`${timestamp}.${payload}`, "utf8")
    .digest("hex");
  const delivered = await fetch(`${env.repejoUrl}/callbacks/stripe/webhook`, {
    method: "POST",
    headers: {
      "content-type": "application/json",
      "stripe-signature": `t=${timestamp},v1=${signature}`,
    },
    body: payload,
  });
  if (!delivered.ok) throw new Error(`Repejo refused the Stripe webhook: ${delivered.status}`);
}
