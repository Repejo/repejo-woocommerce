import { randomUUID } from "node:crypto";
import { expect, type Locator, type Page } from "@playwright/test";

import { order, orderIdByEmail, type OrderState } from "./wp";

export const PRODUCTS = {
  vara100: { slug: "e2e-vara-100", sku: "E2E-100" },
  vara50: { slug: "e2e-vara-50", sku: "E2E-50" },
  get290: { slug: "e2e-get", sku: "E2E-290" },
  swishWaits: { slug: "e2e-swish-vantar", sku: "E2E-112" },
  swishSlow: { slug: "e2e-swish-langsam", sku: "E2E-273" },
} as const;

type Product = (typeof PRODUCTS)[keyof typeof PRODUCTS];

/** The payment methods <repejo-checkout-form> offers, as Repejo names them. */
export type Method = "card" | "swish_onetime" | "invoice";

/** The plugin's gateway id for each method. */
export const GATEWAYS: Record<Method, string> = {
  card: "repejo",
  swish_onetime: "repejo_swish",
  invoice: "repejo_invoice",
};

export type Details = {
  firstName?: string;
  lastName?: string;
  street?: string;
  postalCode?: string;
  city?: string;
  email?: string;
  phone?: string;
  company?: { name: string; organisationNumber: string };
  /** The address came from "Fetch address": leave name and address alone. */
  addressFetched?: boolean;
};

/** A buyer in the shop, with an email of its own so its orders are found. */
export class Buyer {
  readonly email = `e2e-${randomUUID().slice(0, 8)}@example.org`;

  constructor(readonly page: Page) {}

  /** Repejo's checkout page: <repejo-checkout-form>. Locators pierce its shadow root. */
  get form(): Locator {
    return this.page.locator("repejo-checkout-form");
  }

  /** The <repejo-payment> that pays: in the checkout form, or on the order-pay page. */
  get element(): Locator {
    return this.page.locator("repejo-payment");
  }

  step(step: 1 | 2): Locator {
    return this.form.locator(`[data-rp-step="${step}"]`);
  }

  /** The element's message for a step-1 field, keyed by its input id. */
  fieldError(id: string): Locator {
    return this.form.locator(`#${id}_error_tooltip`);
  }

  /** The element's message that belongs to no field. */
  get generalError(): Locator {
    return this.form.locator("[data-rp-error]");
  }

  get payButton(): Locator {
    return this.form.locator("#rp_pay");
  }

  get fee(): Locator {
    return this.form.locator('[data-qa="transaction-cost-amount"]');
  }

  get extraGift(): Locator {
    return this.form.locator('[data-qa="extra-gift"]');
  }

  /** WooCommerce's order review beside the element. */
  get summary(): Locator {
    return this.page.locator("#order_review");
  }

  get summaryTotal(): Locator {
    return this.summary.locator(".order-total .woocommerce-Price-amount");
  }

  get cardNumber(): Locator {
    return this.page.getByTestId("mock-card-number");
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

  /** From the cart to Repejo's checkout page, ready on step 1. */
  async goToCheckout(): Promise<void> {
    await this.page.locator(".wc-proceed-to-checkout a.checkout-button").click();
    await expect(this.page).toHaveURL(/\/checkout\/$/);
    await expect(this.form.locator("#email")).toBeVisible({ timeout: 30_000 });
  }

  async fillDetails(details: Details = {}): Promise<void> {
    const f = this.form;
    if (details.company) {
      await f.locator('[data-qa="donor-type-company"]').click();
      await f.locator("#company_name").fill(details.company.name);
      await f.locator("#organisation_number").fill(details.company.organisationNumber);
    }
    if (!details.addressFetched) {
      await f.locator("#first_name").fill(details.firstName ?? "Test");
      await f.locator("#last_name").fill(details.lastName ?? "Köpare");
      await f.locator("#address_street").fill(details.street ?? "Testgatan 1");
      await f.locator("#address_zip").fill(details.postalCode ?? "111 22");
      await f.locator("#address_city").fill(details.city ?? "Stockholm");
    }
    await f.locator("#email").fill(details.email ?? this.email);
    await f.locator("#phone_number").fill(details.phone ?? "0701234567");
  }

  async fetchAddress(personnummer: string): Promise<void> {
    await this.form.locator("#personal_identity_number").fill(personnummer);
    await this.form.getByRole("button", { name: "Fetch address" }).click();
  }

  /** "Continue": from step 1 to step 2, if step 1 is valid. */
  async continue(): Promise<void> {
    await this.form.locator("#rp_continue").click();
  }

  async expectStep(step: 1 | 2): Promise<void> {
    await expect(this.step(step)).not.toHaveClass(/inactive/);
    await expect(this.step(step === 1 ? 2 : 1)).toHaveClass(/inactive/);
  }

  /** From the cart, through step 1, to step 2 with the payment methods shown. */
  async toPayment(details: Details = {}): Promise<void> {
    await this.goToCheckout();
    await this.fillDetails(details);
    await this.continue();
    await this.expectStep(2);
    await expect(this.method("card")).toBeVisible({ timeout: 30_000 });
  }

  method(method: Method): Locator {
    return this.element.locator(`input[value="${method}"]`);
  }

  /** Chooses a method in step 2; the card is filled in. */
  async chooseMethod(method: Method): Promise<void> {
    await this.method(method).check();
    if (method === "card") await this.cardNumber.fill("4242424242424242");
    await this.settled();
  }

  async chooseExtras(extras: { cover?: boolean; gift?: number }): Promise<void> {
    if (extras.gift !== undefined) {
      await this.extraGift.getByText(String(extras.gift), { exact: false }).first().click();
      await this.settled();
    }
    if (extras.cover !== undefined) {
      await this.form.locator('input[name="cover_transaction_cost"]').setChecked(extras.cover);
      await this.settled();
    }
  }

  /** The extras are priced: Pay is enabled again and WooCommerce's review is idle. */
  async settled(): Promise<void> {
    await expect(this.payButton).toBeEnabled();
    await this.idle();
  }

  /** No update_order_review in flight: WooCommerce blocks the form during one. */
  async idle(): Promise<void> {
    await expect(this.page.locator(".woocommerce-checkout .blockUI")).toHaveCount(0);
  }

  async pay(): Promise<void> {
    await this.settled();
    await this.payButton.click();
  }

  // WooCommerce's own checkout form (another gateway is active) and the
  // order-pay page.

  gateway(method: Method): Locator {
    return this.page.locator(`#payment_method_${GATEWAYS[method]}`);
  }

  get placeOrder(): Locator {
    return this.page.locator("#place_order");
  }

  /** The WooCommerce notices: on the checkout form and the order-pay page. */
  get notices(): Locator {
    return this.page.locator(
      ".woocommerce-NoticeGroup-checkout, .woocommerce-error, .woocommerce-info, .wc-block-components-notice-banner",
    );
  }

  /** WooCommerce's checkout form with billing filled in. */
  async fillWooCommerceForm(): Promise<void> {
    await this.page.locator("#billing_first_name").fill("Test");
    await this.page.locator("#billing_last_name").fill("Köpare");
    await this.page.locator("#billing_address_1").fill("Testgatan 1");
    await this.page.locator("#billing_postcode").fill("11122");
    await this.page.locator("#billing_city").fill("Stockholm");
    await this.page.locator("#billing_phone").fill("0701234567");
    await this.page.locator("#billing_email").fill(this.email);
  }

  /**
   * Chooses a WooCommerce gateway. WooCommerce re-renders the payment methods
   * after each update_order_review, so a click during one is lost: wait until
   * the form is idle and retry.
   */
  async chooseGateway(method: Method): Promise<void> {
    const radio = this.gateway(method);
    await expect(async () => {
      await expect(this.page.locator(".blockUI")).toHaveCount(0);
      await radio.check({ force: true, timeout: 2_000 });
      await expect(radio).toBeChecked({ timeout: 1_000 });
    }).toPass({ timeout: 30_000 });
  }

  /** The order-pay page's element of the chosen gateway. */
  orderPayElement(method: Method): Locator {
    return this.page.locator(`.repejo-slot[data-repejo-gateway="${GATEWAYS[method]}"] repejo-payment`);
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

/** An amount as the element or WooCommerce prints it: "297.35" matches "kr 297.35" and "297,35 kr", "340.00" also "kr 340". */
export function kr(amount: string): RegExp {
  const [whole, cents] = amount.split(".");
  const decimals = cents === "00" ? "([.,]00)?" : `[.,]${cents}`;
  return new RegExp(`(?<![\\d])${whole}${decimals}(?![\\d])`);
}
