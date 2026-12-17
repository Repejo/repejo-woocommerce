import { test as base } from "@playwright/test";

import { BackOffice } from "./backoffice";
import { Buyer } from "./shop";
import { mockStripe } from "./stripe";

export { expect } from "@playwright/test";

export const test = base.extend<{ buyer: Buyer; backOffice: BackOffice }>({
  buyer: async ({ page }, use) => {
    await mockStripe(page);
    await use(new Buyer(page));
  },
  backOffice: async ({ browser }, use) => {
    const backOffice = await BackOffice.open(browser);
    await use(backOffice);
    await backOffice.close();
  },
});
