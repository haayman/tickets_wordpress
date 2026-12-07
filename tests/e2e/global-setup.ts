import { execFileSync } from "node:child_process";

/**
 * De testpagina's in de testomgeving: per pagina een shortcode. Bestaat een
 * pagina al (vorige run), dan wordt hij bijgewerkt.
 */
export const PAGES: Record<string, string> = {
  lijst: "[kaarten domain=https://kaarten.test]",
  "lijst-poster": "[kaarten domain=https://kaarten.test poster]",
  detail: "[kaarten domain=https://kaarten.test id=26]",
  een: "[kaarten domain=https://een.test]",
  leeg: "[kaarten domain=https://leeg.test]",
  kapot: "[kaarten domain=https://kapot.test]",
  kwaadaardig: "[kaarten domain=https://kwaadaardig.test poster]",
  live: "[kaarten domain=https://live.test]",
  "live-poster": "[kaarten domain=https://live.test poster]",
  "live-detail": "[kaarten domain=https://live.test id=26]",
};

/** wp-cli in de testomgeving */
function wp(...args: string[]): string {
  return execFileSync("scripts/tests-cli.sh", ["wp", ...args], { encoding: "utf8" });
}

export default function globalSetup() {
  // een standaardthema en de plugin aan, ook als de omgeving net (opnieuw) is geïnstalleerd
  wp("theme", "activate", "twentytwentyfive");
  wp("plugin", "activate", "tickets_wordpress");
  wp("rewrite", "structure", "/%postname%/");
  wp("transient", "delete", "--all");
  wp("option", "delete", "kaarten_test_vrije_plaatsen");
  for (const [slug, shortcode] of Object.entries(PAGES)) {
    const name = `kaarten-${slug}`;
    const existing = wp("post", "list", "--post_type=page", `--name=${name}`, "--field=ID").trim().split("\n").filter((line) => /^\d+$/.test(line));
    if (existing.length) {
      wp("post", "update", existing[0], `--post_content=${shortcode}`);
    } else {
      wp("post", "create", "--post_type=page", "--post_status=publish", `--post_title=Kaarten ${slug}`, `--post_name=${name}`, `--post_content=${shortcode}`);
    }
  }
}
