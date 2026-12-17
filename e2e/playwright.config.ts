import { defineConfig, devices } from "@playwright/test";

import { env } from "./helpers/env";

// One shop and one Repejo server, so the tests run one at a time.
export default defineConfig({
  testDir: "./tests",
  workers: 1,
  fullyParallel: false,
  retries: 0,
  timeout: 120_000,
  expect: { timeout: 20_000 },
  reporter: [["list"], ["html", { open: "never" }]],
  use: {
    ...devices["Desktop Chrome"],
    baseURL: env.shopUrl,
    viewport: { width: 1400, height: 1000 },
    locale: "sv-SE",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
});
