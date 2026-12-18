import { confirms, forgeCardPaid } from "../helpers/stripe";
import { expect, test } from "../helpers/test";
import { expectOrderReceived, expectOrderStatus, PRODUCTS } from "../helpers/shop";
import { wp } from "../helpers/wp";

// Another gateway than Repejo's keeps WooCommerce's own checkout form; the
// buyer then pays on the order-pay page.
test.beforeEach(() => {
  wp("option", "patch", "update", "woocommerce_bacs_settings", "enabled", "yes");
});
test.afterEach(() => {
  wp("option", "patch", "update", "woocommerce_bacs_settings", "enabled", "no");
});

test("WooCommerce kassa när ett annat betalsätt är aktivt", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await page.locator(".wc-proceed-to-checkout a.checkout-button").click();

  await expect(page.locator("#billing_first_name")).toBeVisible();
  await expect(buyer.form).toHaveCount(0);
  await buyer.fillWooCommerceForm();
  await buyer.chooseGateway("card");
  await buyer.placeOrder.click();

  await expect(page).toHaveURL(/\/order-pay\/\d+\//);
  const id = await buyer.orderId();
  await buyer.chooseGateway("card");
  await expect(buyer.orderPayElement("card")).toHaveAttribute("amount", "100.00");
  await buyer.cardNumber.fill("4242424242424242");
  await buyer.placeOrder.click();
  await expect.poll(() => confirms(page)).toHaveLength(1);
  const placed = await buyer.orderWithSession();
  await forgeCardPaid(placed.sessionToken, 10000);

  await expectOrderReceived(page, id);
  const paid = await expectOrderStatus(id, "processing");
  expect(paid.gateway).toBe("repejo");
});
