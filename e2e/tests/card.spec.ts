import { confirms, declineNextCard, forgeCardPaid } from "../helpers/stripe";
import { expect, test } from "../helpers/test";
import { expectOrderReceived, expectOrderStatus, PRODUCTS } from "../helpers/shop";
import { webhooksFor, type OrderState } from "../helpers/wp";

function transaction(state: OrderState) {
  return webhooksFor(state).find((w) => w.type === "transaction.created")?.body?.data;
}

test("Kortköp", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.toPayment();

  await buyer.chooseMethod("card");
  await buyer.pay();
  await expect.poll(() => confirms(page)).toHaveLength(1);
  const placed = await buyer.orderWithSession();
  await forgeCardPaid(placed.sessionToken, 10000);

  await expectOrderReceived(page, placed.id);
  const paid = await expectOrderStatus(placed.id, "processing");
  expect(paid.paymentMethod).toBe("card");
  expect(paid.gateway).toBe("repejo");
  expect(paid.billing).toEqual({
    firstName: "Test",
    lastName: "Köpare",
    address1: "Testgatan 1",
    postcode: "111 22",
    city: "Stockholm",
  });
  await expect
    .poll(() => transaction(paid)?.order.order_lines)
    .toEqual([
      expect.objectContaining({ product_reference: PRODUCTS.vara100.sku, quantity: 1, total: "100.00" }),
    ]);
});

test("Rabatt och antal blir rätt rader", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara50, 3);
  await buyer.openCart();
  await buyer.applyCoupon("e2e10");
  await buyer.toPayment();
  await expect(buyer.form).toHaveAttribute("amount", "140.00");

  await buyer.chooseMethod("card");
  await buyer.pay();
  await expect.poll(() => confirms(page)).toHaveLength(1);
  const placed = await buyer.orderWithSession();
  expect(placed.total).toBe("140.00");
  await forgeCardPaid(placed.sessionToken, 14000);

  await expectOrderReceived(page, placed.id);
  const paid = await expectOrderStatus(placed.id, "processing");
  await expect
    .poll(() => transaction(paid)?.order.order_lines)
    .toEqual([
      expect.objectContaining({
        product_reference: PRODUCTS.vara50.sku,
        quantity: 3,
        price_per_unit: "50.00",
        total: "140.00",
      }),
    ]);
});

test("Nekat kort och sedan Swish", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.toPayment();

  await buyer.chooseMethod("card");
  await declineNextCard(page);
  await buyer.pay();

  await expect(buyer.element).toContainText("Kortet nekades.");
  await expect(page).toHaveURL(/\/checkout\/$/);
  const declined = await buyer.orderWithSession();
  expect(declined.status).toBe("pending");
  expect(declined.paid).toBe(false);

  await buyer.chooseMethod("swish_onetime");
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
