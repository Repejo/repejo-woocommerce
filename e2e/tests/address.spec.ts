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
  await buyer.goToCheckout();

  await buyer.fetchAddress(KNOWN);

  const f = buyer.form;
  await expect(f.locator("#first_name")).toHaveAttribute("readonly", "");
  await expect(f.locator("#first_name")).toHaveValue(/^A\*+s$/);
  await expect(f.locator("#address_street")).toHaveValue(/^Sv\*+02$/);
  const shown = await Promise.all(
    ["#first_name", "#last_name", "#address_street", "#address_zip", "#address_city"].map((id) =>
      f.locator(id).inputValue(),
    ),
  );
  for (const real of ["Anders", "Svensson", "Sveavägen", "Stockholm"]) {
    expect(shown.join(" ")).not.toContain(real);
    expect(await page.content()).not.toContain(real);
  }

  await buyer.fillDetails({ addressFetched: true });
  await buyer.continue();
  await buyer.expectStep(2);
  await buyer.chooseMethod("card");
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
  expect(paid.meta).not.toContain("900425");
  expect(paid.notes.join(" ")).not.toContain("900425");
});

test("Okänt personnummer", async ({ buyer }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.goToCheckout();

  await buyer.fetchAddress(UNKNOWN);

  await expect(buyer.form.locator("[data-rp-address-not-found]")).toHaveText(
    "We found no address. Please fill it in yourself.",
  );
  await expect(buyer.form.locator("#address_street")).not.toHaveAttribute("readonly", "");
  await buyer.form.locator("#address_street").fill("Storgatan 1");
  await expect(buyer.form.locator("#address_street")).toHaveValue("Storgatan 1");
});

test("Fler adressuppslag än butiken tillåter", async ({ buyer }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.goToCheckout();

  for (let lookup = 0; lookup < 5; lookup++) {
    await buyer.fetchAddress(UNKNOWN);
    await expect(buyer.form.locator("[data-rp-address-not-found]")).toHaveText(
      "We found no address. Please fill it in yourself.",
    );
  }
  await buyer.fetchAddress(UNKNOWN);

  await expect(buyer.form.locator("[data-rp-address-not-found]")).toHaveText(
    "Du har hämtat adresser för många gånger. Fyll i adressen själv.",
  );
});
