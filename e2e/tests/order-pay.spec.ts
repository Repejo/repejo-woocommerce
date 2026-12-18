import { declineNextCard } from "../helpers/stripe";
import { expect, test } from "../helpers/test";
import { expectOrderReceived, expectOrderStatus, kr, PRODUCTS } from "../helpers/shop";
import { order, webhooks } from "../helpers/wp";

test("Order-pay-sidan utan nyckel", async ({ buyer, page, browser }) => {
  // A declined card leaves an unpaid order, which has an order-pay page.
  await buyer.addToCart(PRODUCTS.swishWaits);
  await buyer.openCart();
  await buyer.toPayment();
  await buyer.chooseMethod("card");
  await declineNextCard(page);
  await buyer.pay();
  await expect(buyer.element).toContainText("Kortet nekades.");
  const id = await buyer.orderId();

  const stranger = await browser.newContext();
  const strangerPage = await stranger.newPage();
  const response = await strangerPage.goto(`/checkout/order-pay/${id}/?pay_for_order=true`);
  expect(response?.ok()).toBe(true);
  const html = await strangerPage.content();

  expect(html).not.toContain("112.00");
  expect(html).not.toContain("112,00");
  expect(html).not.toContain(buyer.email);
  await expect(strangerPage.locator("repejo-payment")).toHaveCount(0);
  expect(
    await strangerPage.evaluate(
      () => (window as unknown as { repejoWc?: { orderId?: number } }).repejoWc?.orderId,
    ),
  ).toBeUndefined();
  await stranger.close();

  // The same page with the key shows the order to its buyer.
  await page.goto(`/checkout/order-pay/${id}/?pay_for_order=true&key=${order(id).key}`);
  // The order-pay page has an element per gateway, each in its slot.
  for (const gateway of ["repejo", "repejo_swish"]) {
    await expect(
      page.locator(`.repejo-slot[data-repejo-gateway="${gateway}"] repejo-payment`),
    ).toHaveAttribute("amount", "112.00");
  }
  await expect(page.locator("#order_review")).toContainText("112.00");
});

test("Byte av betalsätt på order-pay-sidan tar bort avgiften", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.get290);
  await buyer.openCart();
  await buyer.toPayment();
  await buyer.chooseMethod("card");
  await buyer.chooseExtras({ cover: true });
  await declineNextCard(page);
  await buyer.pay();
  const placed = await buyer.orderWithSession();
  await expect(buyer.element.locator('[role="alert"]')).not.toBeEmpty();
  expect(placed.fees).toEqual([{ name: "Transaktionskostnad", total: "7.35", line: "transaction_cost" }]);

  await page.goto(`/checkout/order-pay/${placed.id}/?pay_for_order=true&key=${placed.key}`);
  await buyer.chooseGateway("swish_onetime");
  await buyer.placeOrder.click();

  await expect(buyer.notices).toContainText(
    "Transaktionskostnaden gällde ett annat betalsätt och är borttagen. Kontrollera beloppet och betala igen.",
  );
  await expect(page.locator("#order_review").getByRole("row", { name: /^Total:/ })).toHaveText(kr("290.00"));
  await expect(page.locator("#order_review")).not.toContainText("Transaktionskostnad");
  const dropped = order(placed.id);
  expect(dropped.total).toBe("290.00");
  expect(dropped.fees).toEqual([]);
  expect(dropped.sessionId).toBe("");
  await expect
    .poll(() =>
      webhooks().some((w) => w.type === "payment_session.cancelled" && w.body?.data?.id === placed.sessionId),
    )
    .toBe(true);
  expect(dropped.notes).toContainEqual(
    expect.stringContaining(
      "Transaktionskostnaden togs bort: köparen bytte betalsätt på sidan Betala för order.",
    ),
  );

  await buyer.chooseGateway("swish_onetime");
  await expect(buyer.orderPayElement("swish_onetime")).toHaveAttribute("amount", "290.00");
  await buyer.placeOrder.click();

  await expectOrderReceived(page, placed.id);
  const paid = await expectOrderStatus(placed.id, "processing");
  expect(paid.total).toBe("290.00");
  expect(paid.gateway).toBe("repejo_swish");
});
