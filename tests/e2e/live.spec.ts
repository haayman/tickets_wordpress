import { test, expect, type Page } from "@playwright/test";
import { execFileSync } from "node:child_process";

/**
 * Live bijwerken in de browser. De stroom van de kaartsite (https://live.test/api/events)
 * is nagebootst met page.route: hij blijft open tot de test een melding stuurt.
 * WordPress haalt de verse gegevens bij de nep-kaartsite live.test
 * (tests/fixtures/router.php); met de optie kaarten_test_vrije_plaatsen "reserveert" de
 * test daar, alsof er net kaarten verkocht zijn.
 */

// de optie geldt voor alle tests op live.test: na elkaar
test.describe.configure({ mode: "serial" });

function wp(...args: string[]) {
  execFileSync("scripts/tests-cli.sh", ["wp", ...args], { encoding: "utf8" });
}

/** er is net gereserveerd: uitvoering 101 (De Storm, za 14 maart) heeft nog `vrij` plaatsen */
function reserveer(vrij: number) {
  wp("option", "update", "kaarten_test_vrije_plaatsen", JSON.stringify({ 101: vrij }), "--format=json");
}

/**
 * De stroom van de kaartsite: eerst "connected", de melding pas als de test
 * `stuur(...)` aanroept. Daarna sluit de stroom; retry: 10 min, zodat de
 * browser in de test niet opnieuw verbindt.
 */
async function nepStroom(page: Page) {
  let stuur: (change: { type: string; id: number }) => void = () => undefined;
  const melding = new Promise<{ type: string; id: number }>((resolve) => (stuur = resolve));
  await page.route("https://live.test/api/events", async (route) => {
    const change = await melding;
    await route.fulfill({
      status: 200,
      headers: { "Content-Type": "text/event-stream", "Access-Control-Allow-Origin": "*" },
      body: `retry: 600000\n\nevent: connected\ndata: {}\n\nevent: ${change.type}\ndata: ${JSON.stringify(change)}\n\n`,
    });
  });
  return { stuur };
}

/** de beschikbaarheid bij uitvoering 101 */
const status101 = (page: Page) => page.locator("kaarten-overzicht").locator('[data-uitvoering="101"] .kaarten__status');

test.beforeEach(() => {
  wp("option", "delete", "kaarten_test_vrije_plaatsen");
  wp("transient", "delete", "--all");
});

test.afterAll(() => {
  wp("option", "delete", "kaarten_test_vrije_plaatsen");
});

test("na een melding over een uitvoering staat de nieuwe beschikbaarheid er", async ({ page }) => {
  const { stuur } = await nepStroom(page);
  await page.goto("/kaarten-live-detail/");
  await expect(status101(page)).toHaveText("40 vrije plaatsen");

  reserveer(3);
  stuur({ type: "uitvoering", id: 101 });

  // het script wacht 2 tot 4 seconden voordat het ververst
  await expect(status101(page)).toHaveText("3 vrije plaatsen", { timeout: 10_000 });
});

test("een melding over een andere uitvoering ververst niets", async ({ page }) => {
  const { stuur } = await nepStroom(page);
  const verversingen: string[] = [];
  page.on("request", (request) => {
    if (request.url().includes("kaarten%2Fv1%2Foverzicht") || request.url().includes("kaarten/v1/overzicht")) {
      verversingen.push(request.url());
    }
  });
  await page.goto("/kaarten-live-detail/");

  stuur({ type: "uitvoering", id: 999 });
  await page.waitForTimeout(5_000);

  expect(verversingen).toEqual([]);
});

test("uitgeklapte speeldata blijven uitgeklapt na het verversen", async ({ page }) => {
  const { stuur } = await nepStroom(page);
  await page.goto("/kaarten-live-poster/");
  const storm = page.locator("kaarten-overzicht").getByRole("article").filter({ hasText: "De Storm" });
  await storm.getByText("Speeldata en beschikbaarheid").click();
  await expect(status101(page)).toBeVisible();

  reserveer(5);
  stuur({ type: "uitvoering", id: 101 });

  await expect(status101(page)).toHaveText("5 vrije plaatsen", { timeout: 10_000 });
  await expect(status101(page)).toBeVisible();
});

// een paginacache (plugin of hosting) kan een uren oude pagina geven
test("een oude pagina uit de paginacache werkt zich bij het openen bij", async ({ page }) => {
  // zo ziet een pagina uit de paginacache eruit: gemaakt (data-rendered-at) een uur geleden
  const html = (await (await page.request.get("/kaarten-live-detail/")).text()).replace(/data-rendered-at="\d+"/, `data-rendered-at="${Math.floor(Date.now() / 1000) - 3600}"`);
  reserveer(7);
  wp("transient", "delete", "--all");
  await page.route("**/kaarten-live-detail/", (route) => route.fulfill({ status: 200, contentType: "text/html", body: html }));

  await page.goto("/kaarten-live-detail/");

  await expect(status101(page)).toHaveText("7 vrije plaatsen", { timeout: 5_000 });
});
