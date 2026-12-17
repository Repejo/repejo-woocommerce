import { confirms, declineNextCard, forgeCardPaid } from "../helpers/stripe";
import { expect, test } from "../helpers/test";
import { expectOrderReceived, expectOrderStatus, PRODUCTS } from "../helpers/shop";
import { order, webhooksFor, type OrderState } from "../helpers/wp";

function transactionLines(state: OrderState) {
  return webhooksFor(state).find((w) => w.type === "transaction.created")?.body?.data.order.order_lines;
}

test("Kortköp", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.checkout();

  await expect(buyer.gateway("card").locator("xpath=following-sibling::label")).toHaveText("Kort");
  await expect(buyer.element.locator('input[type="radio"]')).toHaveCount(0);
  await buyer.fillCard();
  await buyer.pay();
  await expect.poll(() => confirms(page)).toHaveLength(1);
  const placed = await buyer.orderWithSession();
  await forgeCardPaid(placed.sessionToken, 10000);

  await expectOrderReceived(page, placed.id);
  const paid = await expectOrderStatus(placed.id, "processing");
  expect(paid.paymentMethod).toBe("card");
  expect(paid.gateway).toBe("repejo");
  await expect
    .poll(() => transactionLines(paid))
    .toEqual([
      expect.objectContaining({ product_reference: PRODUCTS.vara100.sku, quantity: 1, total: "100.00" }),
    ]);
});

test("Rabatt och antal blir rätt rader", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara50, 3);
  await buyer.openCart();
  await buyer.applyCoupon("e2e10");
  await buyer.checkout();
  await expect(buyer.element).toHaveAttribute("amount", "140.00");

  await buyer.fillCard();
  await buyer.pay();
  await expect.poll(() => confirms(page)).toHaveLength(1);
  const placed = await buyer.orderWithSession();
  expect(placed.total).toBe("140.00");
  await forgeCardPaid(placed.sessionToken, 14000);

  await expectOrderReceived(page, placed.id);
  const paid = await expectOrderStatus(placed.id, "processing");
  await expect
    .poll(() => transactionLines(paid))
    .toEqual([
      expect.objectContaining({
        product_reference: PRODUCTS.vara50.sku,
        quantity: 3,
        price_per_unit: "50.00",
        total: "140.00",
      }),
    ]);
});

test("Betalrutan överlever att kassan laddas om", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.checkout();
  await buyer.fillCard();

  const reviewUpdated = () => page.waitForResponse((r) => r.url().includes("wc-ajax=update_order_review"));
  let updated = reviewUpdated();
  // WooCommerce updates the checkout on typing in an address field, not on fill().
  await page.locator("#billing_postcode").clear();
  await page.locator("#billing_postcode").pressSequentially("41101");
  await page.locator("#billing_city").click();
  await updated;

  updated = reviewUpdated();
  await page.locator("a.showcoupon").click();
  await page.locator("form.checkout_coupon #coupon_code").fill("e2e10");
  await page.locator('form.checkout_coupon button[name="apply_coupon"]').click();
  await updated;

  await expect(buyer.element).toBeVisible();
  await expect(buyer.element).toHaveAttribute("amount", "90.00");
  await expect(buyer.gateway("card")).toBeChecked();
  await expect(buyer.element).toHaveAttribute("method", "card");
  await expect(buyer.cardNumber).toHaveValue("4242424242424242");
  await buyer.pay();
  await expect.poll(() => confirms(page)).toHaveLength(1);
  const placed = await buyer.orderWithSession();
  expect(placed.total).toBe("90.00");
  await forgeCardPaid(placed.sessionToken, 9000);
  await expectOrderReceived(page, placed.id);
  await expectOrderStatus(placed.id, "processing");
});

test("Nekat kort och sedan Swish", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.checkout();

  await buyer.fillCard();
  await declineNextCard(page);
  await buyer.pay();

  await expect(buyer.errors).toContainText("Kortet nekades.");
  await expect(page).toHaveURL(/\/checkout\/$/);
  const declined = await buyer.orderWithSession();
  expect(declined.status).toBe("pending");
  expect(declined.paid).toBe(false);

  await buyer.choose("swish");
  await buyer.pay();

  await expectOrderReceived(page, declined.id);
  const paid = await expectOrderStatus(declined.id, "processing");
  expect(paid.paymentMethod).toBe("swish_onetime");
  expect(paid.gateway).toBe("repejo_swish");
  expect(paid.sessionIds).toEqual([declined.sessionId, paid.sessionId]);
  await expect
    .poll(() =>
      webhooksFor(paid)
        .filter((w) => w.type === "payment_session.cancelled")
        .map((w) => w.body?.data.id),
    )
    .toContain(declined.sessionId);
});

test("Ogiltigt telefonnummer", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.checkout({ phone: "12" });
  await buyer.fillCard();
  await buyer.pay();

  await expect(page.locator("#billing_phone_field .checkout-inline-error-message")).toBeVisible();
  await expect(page.locator("#billing_phone")).toHaveAttribute("aria-invalid", "true");
  expect(await confirms(page)).toHaveLength(0);
  expect(order(await buyer.orderId()).sessionIds).toEqual([]);
});
