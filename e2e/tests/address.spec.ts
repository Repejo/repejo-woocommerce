import { confirms, forgeCardPaid } from "../helpers/stripe";
import { expect, test } from "../helpers/test";
import { expectOrderReceived, expectOrderStatus, PRODUCTS } from "../helpers/shop";

// Repejo's dev server answers address lookups with Nusvar.MockClient: this
// personnummer is Anders Svensson, and the other one is a person it does not know.
const KNOWN = "19900425-2392";
const UNKNOWN = "19990909-9997";

test("Adress via personnummer", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await page.locator(".wc-proceed-to-checkout a.checkout-button").click();

  await page.locator("#repejo_personal_identity_number").fill(KNOWN);
  await page.getByRole("button", { name: "Hämta adress" }).click();

  const box = page.locator(".repejo-address-box");
  await expect(box).toBeVisible();
  await expect(box).not.toContainText("Anders");
  await expect(box).not.toContainText("Sveavägen");
  await expect(page.locator("#billing_address_1_field")).toBeHidden();

  await page.locator("#billing_phone").fill("0701234567");
  await page.locator("#billing_email").fill(buyer.email);
  await buyer.fillCard();
  await buyer.pay();
  await expect.poll(() => confirms(page)).toHaveLength(1);
  const placed = await buyer.orderWithSession();
  await forgeCardPaid(placed.sessionToken, 10000);

  await expectOrderReceived(page, placed.id);
  const paid = await expectOrderStatus(placed.id, "processing");
  expect(paid.billing).toEqual({
    firstName: "Anders",
    lastName: "Svensson",
    address1: "Sveavägen 3 D lgh 1402",
    postcode: "111 53",
    city: "Stockholm",
  });
  expect(paid.meta).not.toContain("2392");
});

test("Okänt personnummer", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await page.locator(".wc-proceed-to-checkout a.checkout-button").click();

  await page.locator("#repejo_personal_identity_number").fill(UNKNOWN);
  await page.getByRole("button", { name: "Hämta adress" }).click();

  await expect(page.locator(".repejo-address-status")).toHaveText(
    "Vi hittade ingen adress för personnumret. Fyll i adressen själv.",
  );
  await expect(page.locator(".repejo-address-box")).toBeHidden();
  await expect(page.locator("#billing_address_1_field")).toBeVisible();
});
