import { declineNextCard } from "../helpers/stripe";
import { expect, test } from "../helpers/test";
import { PRODUCTS } from "../helpers/shop";
import { order } from "../helpers/wp";

test("Order-pay-sidan utan nyckel", async ({ buyer, page, browser }) => {
  // A declined card leaves an unpaid order, which has an order-pay page.
  await buyer.addToCart(PRODUCTS.swishWaits);
  await buyer.openCart();
  await buyer.checkout();
  await buyer.fillCard();
  await declineNextCard(page);
  await buyer.pay();
  await expect(buyer.errors).toContainText("Kortet nekades.");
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
