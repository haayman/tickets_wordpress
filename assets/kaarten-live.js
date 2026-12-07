/**
 * Live bijwerken van het kaartenoverzicht (<kaarten-overzicht>).
 *
 * De kaartsite meldt via Server-Sent Events welke uitvoering of voorstelling
 * is gewijzigd (data-events). Raakt dat dit overzicht, dan haalt het script de
 * inhoud opnieuw op bij WordPress (data-refresh, includes/live.php) en zet die
 * in de Shadow DOM. Na een onderbreking van de verbinding ook: er kan iets
 * gemist zijn.
 *
 * Staat de pagina in een paginacache, dan kan de html uren oud zijn: is hij
 * ouder dan een minuut (data-rendered-at), dan meteen de actuele inhoud.
 *
 * Zonder dit script (of zonder EventSource) werkt het overzicht gewoon, alleen
 * niet live: de html staat er al, server-side gerenderd.
 */
(() => {
  /**
   * Pas na 2 tot 4 seconden verversen: meldingen kort na elkaar (een reservering
   * raakt soms meer uitvoeringen) worden samen afgehandeld, niet alle bezoekers
   * komen tegelijk, en WordPress geeft zo nooit een antwoord van vóór de
   * wijziging uit zijn cache (die mag dan hooguit 1 seconde oud zijn, zie
   * KAARTEN_FRESH_SECONDS in includes/api.php).
   */
  const MIN_DELAY_MS = 2000;
  const SPREAD_MS = 2000;

  /** html die ouder is (uit een paginacache), bij het openen meteen bijwerken */
  const STALE_AFTER_MS = 60 * 1000;

  class KaartenOverzicht extends HTMLElement {
    connectedCallback() {
      if (!this.shadowRoot || !this.dataset.refresh) return;
      const renderedAt = Number(this.dataset.renderedAt) * 1000;
      if (renderedAt && Date.now() - renderedAt > STALE_AFTER_MS) this.refresh(false);
      if (!this.dataset.events || !window.EventSource) return;
      this.source = new EventSource(this.dataset.events);
      let connectedBefore = false;
      this.source.addEventListener("connected", () => {
        if (connectedBefore) this.scheduleRefresh();
        connectedBefore = true;
      });
      for (const type of ["uitvoering", "voorstelling"]) {
        this.source.addEventListener(type, (event) => {
          if (this.concerns(JSON.parse(event.data))) this.scheduleRefresh();
        });
      }
    }

    disconnectedCallback() {
      this.source?.close();
      clearTimeout(this.timer);
    }

    /** gaat de melding over iets dat in dit overzicht staat? */
    concerns(change) {
      if (!["uitvoering", "voorstelling"].includes(change.type)) return false;
      // een nieuwe voorstelling staat er nog niet in, maar hoort er wel bij
      if (change.type === "voorstelling" && this.dataset.all !== undefined) return true;
      return !!this.shadowRoot.querySelector(`[data-${change.type}="${Number(change.id)}"]`);
    }

    scheduleRefresh() {
      // al gepland en nog ver genoeg weg: die verversing neemt deze melding mee
      if (this.timer && this.refreshAt - Date.now() >= MIN_DELAY_MS) return;
      clearTimeout(this.timer);
      const delay = MIN_DELAY_MS + Math.random() * SPREAD_MS;
      this.refreshAt = Date.now() + delay;
      this.timer = setTimeout(() => {
        this.timer = undefined;
        this.refresh(true);
      }, delay);
    }

    /** fresh: na een melding, dan moet WordPress de gegevens vers ophalen */
    async refresh(fresh) {
      try {
        const url = new URL(this.dataset.refresh, location.href);
        if (fresh) url.searchParams.set("fresh", "1");
        const response = await fetch(url, { headers: { Accept: "application/json" } });
        if (!response.ok) return;
        const { html } = await response.json();
        const container = this.shadowRoot.querySelector(".kaarten");
        // uitgeklapte speeldata blijven uitgeklapt
        const open = [...container.querySelectorAll("details[open]")].map(
          (details) => details.closest("[data-voorstelling]")?.dataset.voorstelling,
        );
        container.innerHTML = html;
        for (const id of open) {
          container.querySelector(`[data-voorstelling="${Number(id)}"] details`)?.setAttribute("open", "");
        }
      } catch {
        // geen verbinding met WordPress: de volgende melding probeert het opnieuw
      }
    }
  }

  if (!customElements.get("kaarten-overzicht")) {
    customElements.define("kaarten-overzicht", KaartenOverzicht);
  }
})();
