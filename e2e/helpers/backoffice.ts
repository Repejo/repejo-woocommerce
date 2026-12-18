import { expect, type Browser, type BrowserContext, type Page } from "@playwright/test";

import { env } from "./env";

/** Repejo's back office, logged in as the seeded staff user. */
export class BackOffice {
  private constructor(
    private readonly context: BrowserContext,
    readonly page: Page,
  ) {}

  /**
   * Logs in the way Repejo's own loginViaPost does: POST the CSRF token and the credentials.
   * The token is read with a plain request: an open login LiveView would redirect to
   * /dashboard once its socket sees the new session, racing the next navigation.
   */
  static async open(browser: Browser): Promise<BackOffice> {
    const context = await browser.newContext({
      baseURL: env.repejoUrl,
      viewport: { width: 1400, height: 1000 },
    });
    const page = await context.newPage();
    const loginPage = await (await page.request.get("/users/log_in")).text();
    const csrf = /name="_csrf_token"[^>]*value="([^"]+)"/.exec(loginPage)?.[1];
    const response = await page.request.post("/users/log_in", {
      form: { _csrf_token: csrf!, "user[email]": env.repejoEmail, "user[password]": env.repejoPassword },
      maxRedirects: 0,
    });
    expect(response.status(), "the back-office login to redirect").toBe(302);
    return new BackOffice(context, page);
  }

  async close(): Promise<void> {
    await this.context.close();
  }

  private async gotoLive(path: string): Promise<void> {
    await this.page.goto(path);
    await expect(this.page.locator("[data-phx-main].phx-connected")).toBeVisible({ timeout: 15_000 });
  }

  /** Opens the invoice order of `companyName` on Beställningar. */
  private async openOrder(companyName: string): Promise<void> {
    await this.gotoLive("/orders");
    await this.page
      .locator("tbody tr", { hasText: companyName })
      .first()
      .getByRole("button", { name: "Se info" })
      .click();
    await expect(this.modal.getByRole("heading", { name: "Orderdetaljer" })).toBeVisible();
  }

  private get modal() {
    return this.page.locator("#order_details_modal-container");
  }

  async markInvoicePaid(companyName: string): Promise<void> {
    const row = this.page.locator("tbody tr", { hasText: companyName });
    await this.openOrder(companyName);
    await this.modal.getByRole("button", { name: "Markera som fakturerad" }).click();
    await expect(row).toContainText("Fakturerad");
    await this.openOrder(companyName);
    await this.modal.getByRole("button", { name: "Markera som betald" }).click();
    await expect(row).toContainText("Betald");
  }

  async deleteInvoice(companyName: string): Promise<void> {
    await this.openOrder(companyName);
    await this.modal.getByRole("button", { name: "Ta bort", exact: true }).click();
    await this.modal.getByRole("button", { name: "Ja, ta bort" }).click();
    await expect(this.page.locator("tbody tr", { hasText: companyName })).toHaveCount(0);
  }

  /** Credits the paid receivable on Transaktioner. */
  async credit(receivableId: string): Promise<void> {
    await this.gotoLive("/transactions");
    this.page.once("dialog", (dialog) => dialog.accept());
    await this.page.locator(`[data-credit-id="${receivableId}"]`).click();
    await expect(this.page.locator(`[data-credit-id="${receivableId}"]`)).toHaveCount(0);
  }

  /** Turns the extra gift of the e2e checkout's Webbutikskassa card on or off. */
  async setExtraGift(enabled: boolean): Promise<void> {
    await this.gotoLive(`/checkouts/${env.checkoutId}/branding`);
    const card = this.page.locator("#webshop_checkout_card");
    const checkbox = card.getByLabel("Låt köparen lägga till en extra gåva i varukorgen");
    if ((await checkbox.isChecked()) === enabled) return;
    await checkbox.setChecked(enabled);
    await this.page.locator("#branding_form").getByRole("button", { name: "Spara", exact: true }).click();
    await expect(
      this.page.locator("#branding_form").getByRole("button", { name: "Spara", exact: true }),
    ).toBeDisabled();
  }
}
