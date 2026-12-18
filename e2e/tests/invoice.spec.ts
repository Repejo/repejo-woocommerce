import { randomUUID } from "node:crypto";

import { expect, test } from "../helpers/test";
import { expectOrderReceived, expectOrderStatus, PRODUCTS } from "../helpers/shop";
import { order, orderCountByEmail, stock } from "../helpers/wp";

const VALID_ORGANISATION_NUMBER = "556016-0680";

function company() {
  return { name: `E2E Bolag ${randomUUID().slice(0, 8)} AB`, organisationNumber: VALID_ORGANISATION_NUMBER };
}

test("Faktura för företag", async ({ buyer, page, backOffice }) => {
  const buyerCompany = company();
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.toPayment({ company: buyerCompany });

  await buyer.chooseMethod("invoice");
  await buyer.pay();

  const placed = await buyer.orderWithSession();
  await expectOrderReceived(page, placed.id);
  await expect(page.locator(".repejo-thankyou-notice")).toHaveText(
    "Tack! Vi skickar fakturan till din e-postadress.",
  );
  const onHold = await expectOrderStatus(placed.id, "on-hold");
  expect(onHold.receivableId).toMatch(/^rec_/);
  expect(onHold.gateway).toBe("repejo_invoice");
  expect(onHold.company).toBe(buyerCompany.name);
  expect(onHold.organisationNumber).toBe(VALID_ORGANISATION_NUMBER);

  await backOffice.markInvoicePaid(buyerCompany.name);

  const paid = await expectOrderStatus(placed.id, "processing");
  expect(paid.notes).toContainEqual(
    expect.stringContaining(`Betalningen har kommit in till Repejo (${onHold.receivableId}).`),
  );
});

test("Fel kontrollsiffra i organisationsnumret", async ({ buyer }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.goToCheckout();
  await buyer.fillDetails({ company: { name: "E2E Felbolaget AB", organisationNumber: "556016-0681" } });

  await buyer.continue();

  await expect(buyer.fieldError("organisation_number")).toBeVisible();
  await buyer.expectStep(1);
  expect(orderCountByEmail(buyer.email)).toBe(0);
});

test("Ingen faktura för privatpersoner", async ({ buyer }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.toPayment();

  await expect(buyer.method("card")).toBeVisible();
  await expect(buyer.method("swish_onetime")).toBeVisible();
  await expect(buyer.method("invoice")).toHaveCount(0);
});

test("Raderad faktura avbryter ordern", async ({ buyer, page, backOffice }) => {
  const buyerCompany = company();
  const before = stock(PRODUCTS.vara100.sku);
  await buyer.addToCart(PRODUCTS.vara100, 2);
  await buyer.openCart();
  await buyer.toPayment({ company: buyerCompany });
  await buyer.chooseMethod("invoice");
  await buyer.pay();
  const placed = await buyer.orderWithSession();
  await expectOrderReceived(page, placed.id);
  await expectOrderStatus(placed.id, "on-hold");
  expect(stock(PRODUCTS.vara100.sku)).toBe(before - 2);

  await backOffice.deleteInvoice(buyerCompany.name);

  const cancelled = await expectOrderStatus(placed.id, "cancelled");
  expect(cancelled.notes).toContainEqual(
    expect.stringContaining(`Fakturan (${cancelled.receivableId}) togs bort i Repejo. Ordern avbröts.`),
  );
  expect(stock(PRODUCTS.vara100.sku)).toBe(before);
  expect(order(placed.id).paid).toBe(false);
});
