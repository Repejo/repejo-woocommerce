import { confirms, forgeCardPaid } from "../helpers/stripe";
import { expect, test } from "../helpers/test";
import { expectOrderReceived, expectOrderStatus, kr, PRODUCTS } from "../helpers/shop";
import { webhooksFor, type OrderState } from "../helpers/wp";

// Repejo's dev pricing for a 290 kr private gift: card 7.35 kr, Swish 4.00 kr.
// A 340 kr Swish gift (290 kr and an extra gift of 50 kr) costs 4.00 kr.

function transaction(state: OrderState) {
  return webhooksFor(state).find((w) => w.type === "transaction.created")?.body?.data;
}

test("Täck avgiften med kort", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.get290);
  await buyer.openCart();
  await buyer.toPayment();

  await buyer.chooseMethod("card");
  await expect(buyer.fee).toHaveText(kr("7.35"));
  await expect(buyer.form).toHaveAttribute("amount", "290.00");
  await buyer.chooseExtras({ cover: true });

  await expect(buyer.payButton).toHaveText(kr("297.35"));
  await expect(buyer.summary).toContainText("Transaktionskostnad");
  await expect(buyer.summaryTotal).toHaveText(kr("297.35"));
  await buyer.pay();
  await expect.poll(() => confirms(page)).toHaveLength(1);
  const placed = await buyer.orderWithSession();
  expect(placed.total).toBe("297.35");
  expect(placed.fees).toEqual([{ name: "Transaktionskostnad", total: "7.35", line: "transaction_cost" }]);
  await forgeCardPaid(placed.sessionToken, 29735);

  await expectOrderReceived(page, placed.id);
  const paid = await expectOrderStatus(placed.id, "processing");
  await expect.poll(() => transaction(paid)?.order.cover_transaction_cost_amount).toBe("7.35");
  expect(transaction(paid)?.order.order_lines).toEqual([
    expect.objectContaining({ product_reference: PRODUCTS.get290.sku, total: "290.00" }),
    expect.objectContaining({ type: "transaction_cost", total: "7.35" }),
  ]);
});

test("Avgiften följer betalsättet", async ({ buyer }) => {
  await buyer.addToCart(PRODUCTS.get290);
  await buyer.openCart();
  await buyer.toPayment();
  await buyer.chooseMethod("card");
  await buyer.chooseExtras({ cover: true });
  await expect(buyer.payButton).toHaveText(kr("297.35"));

  await buyer.method("swish_onetime").check();
  await expect(buyer.payButton).toBeDisabled();
  await buyer.settled();

  await expect(buyer.fee).toHaveText(kr("4.00"));
  await expect(buyer.payButton).toHaveText(kr("294.00"));
  await expect(buyer.summaryTotal).toHaveText(kr("294.00"));
});

test("Extra gåva med Swish", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.get290);
  await buyer.openCart();
  await buyer.toPayment();

  await expect(buyer.extraGift).toBeVisible();
  await buyer.chooseExtras({ gift: 50 });
  await buyer.chooseMethod("swish_onetime");
  await expect(buyer.payButton).toHaveText(kr("340.00"));
  await expect(buyer.summary).toContainText("Extra gåva");
  await buyer.pay();

  const placed = await buyer.orderWithSession();
  await expectOrderReceived(page, placed.id);
  const paid = await expectOrderStatus(placed.id, "processing");
  expect(paid.total).toBe("340.00");
  expect(paid.fees).toEqual([{ name: "Extra gåva", total: "50.00", line: "donation" }]);
  await expect
    .poll(() => transaction(paid)?.order.order_lines)
    .toEqual([
      expect.objectContaining({ product_reference: PRODUCTS.get290.sku, total: "290.00" }),
      expect.objectContaining({ type: "donation", product_name: "Extra gåva", total: "50.00" }),
    ]);
});

test("Den senaste extra gåvan gäller när svaren kommer i fel ordning", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.get290);
  await buyer.openCart();
  await buyer.toPayment();
  await buyer.chooseMethod("swish_onetime");

  const isExtras = (url: URL) => url.searchParams.get("wc-ajax") === "repejo_extras";
  let delayed = false;
  await page.route(isExtras, async (route) => {
    if (!delayed) {
      delayed = true;
      await new Promise((resolve) => setTimeout(resolve, 2000));
    }
    await route.continue();
  });
  let answered = 0;
  page.on("requestfinished", (request) => {
    if (isExtras(new URL(request.url()))) answered += 1;
  });

  await buyer.extraGift.getByText("25", { exact: false }).first().click();
  await buyer.extraGift.getByText("75", { exact: false }).first().click();
  await expect.poll(() => answered, { timeout: 10_000 }).toBe(2);
  await buyer.settled();

  await expect(buyer.payButton).toHaveText(kr("365.00"));
  await expect(buyer.summaryTotal).toHaveText(kr("365.00"));
  await buyer.pay();
  const placed = await buyer.orderWithSession();
  expect(placed.fees).toEqual([{ name: "Extra gåva", total: "75.00", line: "donation" }]);
});

test("Ordern får de val köparen skickade även om ett äldre val sparades sist", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.get290);
  await buyer.openCart();
  await buyer.toPayment();
  await buyer.chooseMethod("swish_onetime");
  await buyer.chooseExtras({ gift: 75 });
  await expect(buyer.payButton).toHaveText(kr("365.00"));

  await page.evaluate(async () => {
    const extras = (window as unknown as { repejoWcCheckoutForm: { extras: { url: string; nonce: string } } })
      .repejoWcCheckoutForm.extras;
    const body = new URLSearchParams({
      nonce: extras.nonce,
      cover_transaction_cost: "0",
      extra_gift: "25",
      payment_method: "swish_onetime",
      payer_type: "private",
    });
    await fetch(extras.url, { method: "POST", body });
  });

  await buyer.pay();
  const placed = await buyer.orderWithSession();
  expect(placed.total).toBe("365.00");
  expect(placed.fees).toEqual([{ name: "Extra gåva", total: "75.00", line: "donation" }]);
});

test("Ett nytt besök på kassan börjar utan extra gåva och avgift", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.get290);
  await buyer.openCart();
  await buyer.toPayment();
  await buyer.chooseMethod("card");
  await buyer.chooseExtras({ gift: 75, cover: true });
  await expect(buyer.summary).toContainText("Extra gåva");

  await page.goto("/cart/");
  await expect(page.locator(".cart_totals")).not.toContainText("Extra gåva");
  await expect(page.locator(".cart_totals")).not.toContainText("Transaktionskostnad");

  await page.goto("/checkout/");
  await buyer.idle();
  await expect(buyer.summary).not.toContainText("Extra gåva");
  await expect(buyer.summary).not.toContainText("Transaktionskostnad");
  await expect(buyer.summaryTotal).toHaveText(kr("290.00"));
  await expect(buyer.form).toHaveAttribute("amount", "290.00");
});
