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
