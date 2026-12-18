import { expect, test } from "../helpers/test";
import { PRODUCTS } from "../helpers/shop";
import { orderCountByEmail } from "../helpers/wp";

test("Repejos kassa i stället för WooCommerce formulär", async ({ buyer, page }) => {
  await buyer.addToCart(PRODUCTS.get290);
  await buyer.openCart();
  await buyer.goToCheckout();

  await buyer.expectStep(1);
  for (const id of ["personal_identity_number", "first_name", "last_name", "email", "phone_number"]) {
    await expect(buyer.form.locator(`#${id}`)).toBeVisible();
  }
  await expect(buyer.summary).toBeVisible();
  await expect(buyer.summaryTotal).toHaveText(/290[.,]00/);
  await expect(page.locator("#customer_details")).toBeHidden();
  await expect(page.locator("#billing_first_name")).toBeHidden();
  await expect(page.locator("#billing_email")).toBeHidden();
  await expect(page.locator("#payment .wc_payment_methods")).toBeHidden();
  await expect(buyer.placeOrder).toBeHidden();
  await expect(buyer.form).toHaveAttribute("amount", "290.00");
});

test("Fel i steg 1 stoppar köparen", async ({ buyer }) => {
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.goToCheckout();
  await buyer.fillDetails({ email: "anna@", phone: "12" });

  await buyer.continue();
  await expect(buyer.fieldError("email")).toBeVisible();
  await buyer.expectStep(1);

  await buyer.form.locator("#email").fill(buyer.email);
  await buyer.continue();
  await expect(buyer.fieldError("phone_number")).toBeVisible();
  await buyer.expectStep(1);
  expect(orderCountByEmail(buyer.email)).toBe(0);
});

test("Butiken nekar e-postadressen", async ({ buyer, page }) => {
  // dev/mu-plugins/repejo-dev-reject-email.php rejects rejected.example.org.
  const email = `${buyer.email.split("@")[0]}@rejected.example.org`;
  await buyer.addToCart(PRODUCTS.vara100);
  await buyer.openCart();
  await buyer.toPayment({ email });
  await buyer.chooseMethod("swish_onetime");

  await buyer.pay();

  await expect(buyer.fieldError("email")).toHaveText("Butiken tar inte emot den här e-postadressen.");
  await buyer.expectStep(1);
  await expect(page).toHaveURL(/\/checkout\/$/);
  expect(orderCountByEmail(email)).toBe(0);
});

test.describe("Extra gåva avstängd", () => {
  test.afterEach(async ({ backOffice }) => {
    await backOffice.setExtraGift(true);
  });

  test("Ingen extra gåva när den är avstängd i Repejo", async ({ buyer, backOffice }) => {
    await backOffice.setExtraGift(false);
    await buyer.addToCart(PRODUCTS.get290);
    await buyer.openCart();
    await buyer.toPayment();

    await expect(buyer.form.locator('input[name="cover_transaction_cost"]')).toBeVisible();
    await expect(buyer.extraGift).toHaveCount(0);
  });
});

test("Sammanställningen ryms i sitt kort på en mobil", async ({ buyer, page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await buyer.addToCart(PRODUCTS.get290);
  await buyer.openCart();
  await buyer.toPayment();
  await buyer.chooseMethod("card");
  await buyer.chooseExtras({ gift: 75, cover: true });
  await expect(buyer.summary).toContainText("Transaktionskostnad");

  const overflow = await page.evaluate(() => {
    const card = document.querySelector(".repejo-checkout-page__summary") as HTMLElement;
    const table = card.querySelector("table.shop_table") as HTMLElement;
    const cardBox = card.getBoundingClientRect();
    const tableBox = table.getBoundingClientRect();
    const style = getComputedStyle(card);
    const inner = cardBox.right - parseFloat(style.borderRightWidth) - parseFloat(style.paddingRight);
    return { right: Math.max(0, tableBox.right - inner), scroll: card.scrollWidth - card.clientWidth };
  });
  expect(overflow).toEqual({ right: 0, scroll: 0 });
});

test("Varukorgen tömdes i en annan flik", async ({ buyer, page, context }) => {
  await buyer.addToCart(PRODUCTS.get290);
  await buyer.openCart();
  await buyer.toPayment();
  await buyer.chooseMethod("card");

  const other = await context.newPage();
  await other.goto("/cart/");
  await other.locator(".woocommerce-cart-form a.remove").first().click();
  await expect(other.getByText("Your cart is currently empty.")).toBeVisible();
  await other.close();

  await buyer.pay();
  await expect(buyer.form).toContainText("Varukorgen är tom. Ladda om sidan.");
  await expect(buyer.form).not.toContainText("Return to shop");
});
