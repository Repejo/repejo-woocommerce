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
  await buyer.checkout({ company: buyerCompany });

  await buyer.choose("invoice");
  await buyer.pay();

  const placed = await buyer.orderWithSession();
  await expectOrderReceived(page, placed.id);
  await expect(page.locator(".repejo-thankyou-notice")).toHaveText(
    "Tack! Vi skickar fakturan till din e-postadress.",
  );
  const onHold = await expectOrderStatus(placed.id, "on-hold");
  expect(onHold.receivableId).toMatch(/^rec_/);
  expect(onHold.gateway).toBe("repejo_invoice");

  await backOffice.markInvoicePaid(buyerCompany.name);

  const paid = await expectOrderStatus(placed.id, "processing");
  expect(paid.notes).toContainEqual(
    expect.stringContaining(`Betalningen har kommit in till Repejo (${onHold.receivableId}).`),
  );
});

test("Fel kontrollsiffra i organisationsnumret", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.checkout({ company: { name: "E2E Felbolaget AB", organisationNumber: "556016-0681" } });

  await buyer.choose("invoice");
  await buyer.pay();

  await expect(page.locator("#repejo_organisation_number_field .checkout-inline-error-message")).toHaveText(
    "Organisationsnumret finns inte. Kontrollera att siffrorna stämmer.",
  );
  await expect(page.locator("#repejo_organisation_number")).toHaveAttribute("aria-invalid", "true");
  expect(orderCountByEmail(buyer.email)).toBe(0);
});

test("Ingen faktura för privatpersoner", async ({ buyer }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.checkout();

  await expect(buyer.gateway("card")).toBeVisible();
  await expect(buyer.gateway("swish")).toBeVisible();
  await expect(buyer.gateway("invoice")).toHaveCount(0);
});

test("Företagsrutan avbockas efter fakturaval", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.checkout({ company: company() });
  await buyer.choose("invoice");
  await expect(buyer.gateway("invoice")).toBeChecked();

  await page.locator("#repejo_is_company").uncheck();

  await expect(buyer.gateway("invoice")).toHaveCount(0);
  await expect(page.locator('input[name="payment_method"]:checked')).not.toHaveValue("repejo_invoice");
  await buyer.choose("card");
  await expect(buyer.cardNumber).toBeVisible();
});

test("Raderad faktura avbryter ordern", async ({ buyer, page, backOffice }) => {
  const buyerCompany = company();
  const before = stock(PRODUCTS.vara100.sku);
  await buyer.addToCart(PRODUCTS.vara100, 2);
  await buyer.openCart();
  await buyer.checkout({ company: buyerCompany });
  await buyer.choose("invoice");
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
