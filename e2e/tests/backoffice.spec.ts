import { expect, test } from "../helpers/test";
import { expectOrderReceived, expectOrderStatus, PRODUCTS } from "../helpers/shop";

test("Kreditering", async ({ buyer, page, backOffice }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.checkout();
  await buyer.method("swish_onetime").check();
  await buyer.placeOrder.click();
  const placed = await buyer.orderWithSession();
  await expectOrderReceived(page, placed.id);
  const paid = await expectOrderStatus(placed.id, "processing");
  expect(paid.receivableId).toMatch(/^rec_/);

  await backOffice.credit(paid.receivableId);

  const refunded = await expectOrderStatus(placed.id, "refunded");
  expect(refunded.notes).toContainEqual(expect.stringContaining("Betalningen krediterades i Repejo"));
});
