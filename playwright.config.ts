import { defineConfig, devices } from "@playwright/test";

/**
 * Browsertests tegen de testomgeving van wp-env (pnpm test:env, poort 8889).
 * global-setup.ts maakt daar de pagina's met de shortcode aan; de
 * kaartsites zijn nep (tests/fixtures/router.php).
 */
export default defineConfig({
  testDir: "tests/e2e",
  globalSetup: "./tests/e2e/global-setup.ts",
  fullyParallel: true,
  reporter: [["list"]],
  use: {
    baseURL: "http://localhost:8889",
    ...devices["Desktop Chrome"],
  },
});
