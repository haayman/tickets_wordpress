import { test, expect, type Page } from "@playwright/test";
import AxeBuilder from "@axe-core/playwright";

/**
 * Het kaartenoverzicht in een echte browser, op pagina's van de testomgeving
 * (zie global-setup.ts). Met ?agressief=1 zet de mu-plugin css op de pagina
 * zoals een slordig WordPress-thema die heeft (tests/e2e/mu-plugin).
 */

/** stijlen van de elementen in het overzicht, om met en zonder thema-css te vergelijken */
async function computedStyles(page: Page) {
  return page.locator("kaarten-overzicht").evaluate((host) => {
    // eigenschappen die niet overerven: daar mag het thema niet aan komen.
    // Lettertype en tekstkleur van de pagina erven wel (bewust: dan past het overzicht bij de site).
    // margin-bottom en niet margin-top: de knop onderaan een kaart heeft margin-top: auto, en
    // die hangt af van de hoogte van de tekst, dus van het lettertype van de pagina.
    const properties = ["display", "margin-bottom", "padding-top", "border-top-style", "background-color", "color", "text-decoration-line"];
    return [...host.shadowRoot!.querySelectorAll("*")]
      .filter((element) => !["STYLE", "TEMPLATE"].includes(element.tagName))
      .map((element) => {
        const style = getComputedStyle(element);
        return `${element.tagName.toLowerCase()}.${element.className}: ${properties.map((name) => style.getPropertyValue(name)).join(" | ")}`;
      });
  });
}

test.describe("isolatie van het thema", () => {
  test("het overzicht staat in een Shadow DOM, niet in de pagina", async ({ page }) => {
    await page.goto("/kaarten-lijst/");

    expect(await page.locator("kaarten-overzicht").evaluate((host) => host.shadowRoot?.mode)).toBe("open");
    // de css van de pagina kan de elementen niet vinden: ze staan niet in het document zelf
    expect(await page.evaluate(() => document.querySelectorAll(".kaarten, .kaarten__card").length)).toBe(0);
  });

  for (const slug of ["lijst", "detail"]) {
    test(`agressieve css van het thema verandert niets aan het overzicht (${slug})`, async ({ page }) => {
      await page.goto(`/kaarten-${slug}/`);
      const without = await computedStyles(page);

      await page.goto(`/kaarten-${slug}/?agressief=1`);
      await expect(page.locator("#agressief")).toHaveCount(1);
      const withThemeCss = await computedStyles(page);

      expect(withThemeCss).toEqual(without);
    });
  }
});

// zo laat een WordPress-site het blok opvallen: een eigen achtergrond in de Extra CSS
test("de achtergrond is met een CSS-variabele op de pagina in te stellen", async ({ page }) => {
  await page.goto("/kaarten-detail/?blokkleur=1");

  const background = await page.locator("kaarten-overzicht").locator(".kaarten").evaluate((element) => getComputedStyle(element).backgroundColor);

  expect(background).toBe("rgb(243, 234, 216)"); // #f3ead8
});

test.describe("lijst met voorstellingen", () => {
  test("de speeldata staan meteen in beeld, met een link naar bestellen per dag", async ({ page }) => {
    await page.goto("/kaarten-lijst/");
    const storm = page.locator("kaarten-overzicht").getByRole("article").filter({ hasText: "De Storm" });
    const matinee = storm.getByRole("link", { name: /zondag 15 maart 2099, 14:30 uur/ });

    await expect(matinee).toBeVisible();
    await expect(matinee).toHaveAttribute("href", "https://kaarten.test/voorstelling/26?uitvoering_id=102");
  });

  // met poster is er minder ruimte: dan klappen de speeldata uit
  test("met poster klappen de speeldata uit", async ({ page }) => {
    await page.goto("/kaarten-lijst-poster/");
    const storm = page.locator("kaarten-overzicht").getByRole("article").filter({ hasText: "De Storm" });
    const matinee = storm.getByRole("link", { name: /zondag 15 maart 2099, 14:30 uur/ });

    await expect(matinee).toBeHidden();
    await storm.getByText("Speeldata en beschikbaarheid").click();

    await expect(matinee).toBeVisible();
  });

  test("elke voorstelling heeft een knop naar de kaartsite", async ({ page }) => {
    await page.goto("/kaarten-lijst/");

    await expect(page.getByRole("link", { name: "Kaarten bestellen voor De Storm" })).toHaveAttribute(
      "href",
      "https://kaarten.test/voorstelling/26",
    );
    await expect(page.getByRole("link", { name: "Kaarten bestellen voor Kinderen van de Zee" })).toBeVisible();
  });
});

test("html en scripts uit de API worden niet uitgevoerd", async ({ page }) => {
  const dialogs: string[] = [];
  page.on("dialog", async (dialog) => {
    dialogs.push(dialog.message());
    await dialog.dismiss();
  });

  await page.goto("/kaarten-kwaadaardig/");
  await page.locator("kaarten-overzicht").getByText("Kwaadaardig").hover();

  await expect(page.locator("kaarten-overzicht").getByRole("heading", { level: 2 })).toContainText("<script>");
  expect(dialogs).toEqual([]);
});

// de locatie komt uit een rich-text-editor (<p>…</p>): de marge daarvan zette de tekst lager dan het label
test("het label Locatie staat op gelijke hoogte met de locatie zelf", async ({ page }) => {
  await page.goto("/kaarten-detail/");
  const facts = page.locator("kaarten-overzicht").locator(".kaarten__facts > div").filter({ hasText: "Locatie" });

  const label = await facts.locator("dt").boundingBox();
  const locatie = await facts.locator("dd p").boundingBox();

  expect(locatie!.y).toBeCloseTo(label!.y, 0);
});

test("koppen en opsommingen in de locatie hebben in de lijst geen marge van de browser", async ({ page }) => {
  await page.goto("/kaarten-lijst/");
  const locatie = page.locator("kaarten-overzicht").locator(".kaarten__meta").filter({ hasText: "Buitentheater" });

  await expect(locatie.locator("h3")).toHaveCSS("margin", "0px");
  await expect(locatie.locator("ul")).toHaveCSS("margin", "0px");
});

test.describe("toegankelijkheid (axe)", () => {
  // alleen het overzicht: wat het WordPress-thema doet, valt buiten deze plugin
  for (const slug of ["lijst", "lijst-poster", "detail", "een", "leeg", "kapot"]) {
    test(`geen meldingen op ${slug}`, async ({ page }) => {
      await page.goto(`/kaarten-${slug}/`);
      // uitgeklapt, zodat axe ook de speeldata in de lijst controleert
      await page.locator("kaarten-overzicht").evaluate((host) =>
        host.shadowRoot!.querySelectorAll("details").forEach((details) => (details.open = true)),
      );

      const results = await new AxeBuilder({ page }).include("kaarten-overzicht").analyze();

      expect(results.violations.map((violation) => `${violation.id}: ${violation.nodes.map((node) => node.target.join(" ")).join(", ")}`)).toEqual([]);
    });
  }
});
