import { randomUUID } from "node:crypto";
import { expect, type Locator, type Page } from "@playwright/test";

import { order, orderIdByEmail, type OrderState } from "./wp";

export const PRODUCTS = {
  vara100: { slug: "e2e-vara-100", sku: "E2E-100" },
  vara50: { slug: "e2e-vara-50", sku: "E2E-50" },
  swishWaits: { slug: "e2e-swish-vantar", sku: "E2E-112" },
  swishSlow: { slug: "e2e-swish-langsam", sku: "E2E-273" },
} as const;

type Product = (typeof PRODUCTS)[keyof typeof PRODUCTS];

/** The plugin's gateway id for each method the element can be locked to. */
export const GATEWAYS = { card: "repejo", swish: "repejo_swish", invoice: "repejo_invoice" } as const;
export type Method = keyof typeof GATEWAYS;

export type Billing = {
  phone?: string;
  company?: { name: string; organisationNumber: string };
};

/** A buyer in the shop, with an email of its own so its orders are found. */
export class Buyer {
  readonly email = `e2e-${randomUUID().slice(0, 8)}@example.org`;

  constructor(readonly page: Page) {}

  get element(): Locator {
    return this.page.locator("repejo-payment");
  }

  /** The WooCommerce payment method row of one of the plugin's three gateways. */
  gateway(method: Method): Locator {
    return this.page.locator(`#payment_method_${GATEWAYS[method]}`);
  }

  get cardNumber(): Locator {
    return this.page.getByTestId("mock-card-number");
  }

  get placeOrder(): Locator {
    return this.page.locator("#place_order");
  }

  /** The checkout's error notices, classic or block-theme banners. */
  get errors(): Locator {
    return this.page.locator(".woocommerce-NoticeGroup-checkout");
  }

  async addToCart(product: Product, quantity = 1): Promise<void> {
    await this.page.goto(`/product/${product.slug}/`);
    await this.page.locator("input.qty").fill(String(quantity));
    await this.page.locator("button.single_add_to_cart_button").click();
    await expect(
      this.page.locator(".woocommerce-message, .wc-block-components-notice-banner.is-success"),
    ).toBeVisible();
  }

  async openCart(): Promise<void> {
    await this.page.goto("/cart/");
  }

  async applyCoupon(code: string): Promise<void> {
    await this.page.locator("#coupon_code").fill(code);
    await this.page.locator('button[name="apply_coupon"]').click();
    await expect(this.page.locator(".cart-discount")).toBeVisible();
  }

  /** From the cart to the classic checkout, with billing filled in. */
  async checkout(billing: Billing = {}): Promise<void> {
    await this.page.locator(".wc-proceed-to-checkout a.checkout-button").click();
    await expect(this.page).toHaveURL(/\/checkout\/$/);
    await this.page.locator("#billing_first_name").fill("Test");
    await this.page.locator("#billing_last_name").fill("Köpare");
    await this.page.locator("#billing_address_1").fill("Testgatan 1");
    await this.page.locator("#billing_postcode").fill("11122");
    await this.page.locator("#billing_city").fill("Stockholm");
    await this.page.locator("#billing_phone").fill(billing.phone ?? "0701234567");
    await this.page.locator("#billing_email").fill(this.email);
    if (billing.company) await this.actAsCompany(billing.company);
    await this.choose("card");
    await expect(this.cardNumber).toBeVisible({ timeout: 30_000 });
  }

  /**
   * Chooses a Repejo gateway; the one element follows it. WooCommerce
   * re-renders the payment methods after each update_order_review, so a click
   * during one is lost: wait until the checkout is idle and retry.
   */
  async choose(method: Method): Promise<void> {
    const radio = this.gateway(method);
    await expect(async () => {
      await this.idle();
      await radio.check({ force: true, timeout: 2_000 });
      await expect(radio).toBeChecked({ timeout: 1_000 });
    }).toPass({ timeout: 30_000 });
    await expect(this.element).toHaveAttribute("method", method);
  }

  /** No update_order_review in flight: WooCommerce blocks the form during one. */
  async idle(): Promise<void> {
    await expect(this.page.locator(".woocommerce-checkout .blockUI")).toHaveCount(0);
  }

  async actAsCompany(company: { name: string; organisationNumber: string }): Promise<void> {
    await this.page.locator("#repejo_is_company").check();
    await this.page.locator("#billing_company").fill(company.name);
    await this.page.locator("#repejo_organisation_number").fill(company.organisationNumber);
    await this.page.locator("#repejo_organisation_number").blur();
  }

  /** Card selected and filled in, ready for "Betala". */
  async fillCard(): Promise<void> {
    await this.choose("card");
    await this.cardNumber.fill("4242424242424242");
  }

  /** Clicks "Betala" once WooCommerce no longer re-renders the checkout. */
  async pay(): Promise<void> {
    await this.idle();
    await this.placeOrder.click();
  }

  async orderId(): Promise<number> {
    let id: number | null = null;
    await expect
      .poll(() => (id = orderIdByEmail(this.email)), { message: "the order to be created" })
      .not.toBeNull();
    return id!;
  }

  /** Waits until Repejo has a session for the order and returns the order. */
  async orderWithSession(): Promise<OrderState> {
    const id = await this.orderId();
    let state: OrderState | undefined;
    await expect
      .poll(() => (state = order(id)).sessionToken, { message: "a payment session for the order" })
      .not.toBe("");
    return state!;
  }
}

/** The buyer is on the order-received page of the order. */
export async function expectOrderReceived(page: Page, id: number, timeout?: number): Promise<void> {
  await expect(page).toHaveURL(new RegExp(`/order-received/${id}/`), { timeout });
  await expect(page.getByRole("heading", { name: "Order received" })).toBeVisible();
}

export async function expectOrderStatus(id: number, status: string, timeout = 30_000): Promise<OrderState> {
  let state: OrderState | undefined;
  await expect.poll(() => (state = order(id)).status, { timeout }).toBe(status);
  return state!;
}
