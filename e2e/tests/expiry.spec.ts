import { declineNextCard } from "../helpers/stripe";
import { expect, test } from "../helpers/test";
import { expectOrderStatus, PRODUCTS } from "../helpers/shop";
import { wp } from "../helpers/wp";

// The session lives as long as WooCommerce's "Hold stock (minutes)", at least
// a minute. e2e/setup.sh stops WooCommerce from cancelling unpaid orders
// itself, so only Repejo's payment_session.expired can cancel this one.
test.beforeEach(() => {
  wp("option", "update", "woocommerce_hold_stock_minutes", "1");
});
test.afterEach(() => {
  wp("option", "update", "woocommerce_hold_stock_minutes", "60");
});

test("Utgången session", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.checkout();
  await buyer.fillCard();
  await declineNextCard(page);
  await buyer.placeOrder.click();
  await expect(buyer.errors).toContainText("Kortet nekades.");
  const placed = await buyer.orderWithSession();
  expect(placed.status).toBe("pending");

  const cancelled = await expectOrderStatus(placed.id, "cancelled", 100_000);
  expect(cancelled.notes).toContainEqual(
    expect.stringContaining(`Betalsessionen ${placed.sessionId} gick ut i Repejo utan betalning.`),
  );
});
