import { confirms, forgeCardPaid } from "../helpers/stripe";
import { expect, test } from "../helpers/test";
import { expectOrderReceived, expectOrderStatus, PRODUCTS } from "../helpers/shop";
import { order, webhooksFor } from "../helpers/wp";

test("Swish på datorn", async ({ buyer, page }) => {
  // The Swish mock answers 273 kr after a minute, so the QR code shows first.
  test.setTimeout(180_000);
  await buyer.addToCart(PRODUCTS.swishSlow);
  await buyer.openCart();
  await buyer.checkout();

  await buyer.method("swish_onetime").check();
  await buyer.placeOrder.click();

  const qr = page.locator('repejo-payment [data-rp-swish="qr"] svg').first();
  await expect(qr).toBeVisible({ timeout: 30_000 });
  const placed = await buyer.orderWithSession();
  expect(order(placed.id).status).toBe("pending");

  await expectOrderReceived(page, placed.id, 120_000);
  const paid = await expectOrderStatus(placed.id, "processing");
  expect(paid.paymentMethod).toBe("swish_onetime");
});

test("Avbruten Swish och byte till kort", async ({ buyer, page }) => {
  // The Swish mock never answers 112 kr.
  await buyer.addToCart(PRODUCTS.swishWaits);
  await buyer.openCart();
  await buyer.checkout();
  await buyer.method("swish_onetime").check();
  await buyer.placeOrder.click();
  await expect(page.locator('repejo-payment [data-rp-swish="qr"] svg').first()).toBeVisible({
    timeout: 30_000,
  });
  const swish = await buyer.orderWithSession();

  await buyer.method("card").check();
  await expect(page.locator("repejo-payment [data-rp-swish]")).toHaveCount(0);
  await buyer.cardNumber.fill("4242424242424242");
  await buyer.placeOrder.click();
  await expect.poll(() => confirms(page)).toHaveLength(1);
  let card = order(swish.id);
  await expect.poll(() => (card = order(swish.id)).sessionToken).not.toBe(swish.sessionToken);
  await forgeCardPaid(card.sessionToken, 11200);

  await expectOrderReceived(page, swish.id);
  const paid = await expectOrderStatus(swish.id, "processing");
  expect(paid.paymentMethod).toBe("card");
  expect(paid.sessionIds).toEqual([swish.sessionId, card.sessionId]);
  await expect
    .poll(() =>
      webhooksFor(paid)
        .filter((w) => w.type === "payment_session.cancelled")
        .map((w) => w.body?.data.id),
    )
    .toContain(swish.sessionId);
});

test("Ingen dubbelbetalning", async ({ buyer, page }) => {
  // The Swish mock never answers 112 kr: the payment stays open in Repejo.
  await buyer.addToCart(PRODUCTS.swishWaits);
  await buyer.openCart();
  await buyer.checkout();
  await buyer.method("swish_onetime").check();
  await buyer.placeOrder.click();
  await expect(page.locator('repejo-payment [data-rp-swish="qr"] svg').first()).toBeVisible({
    timeout: 30_000,
  });
  const placed = await buyer.orderWithSession();

  await page.reload();
  await page.locator("#payment_method_repejo").check({ force: true });
  await buyer.method("swish_onetime").check();
  await buyer.placeOrder.click();

  await expect(buyer.errors).toContainText(
    "Din betalning behandlas. Vänta en stund. Du får en bekräftelse via e-post när den är klar.",
  );
  const after = order(placed.id);
  expect(after.sessionIds).toEqual(placed.sessionIds);
  expect(after.status).toBe("pending");
});
