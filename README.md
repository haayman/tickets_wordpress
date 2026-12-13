# Kaarten

WordPress-plugin die het overzicht van voorstellingen en speeldata van een
kaartsite ([theater-tickets](https://github.com/haayman/theater-tickets)) op een
WordPress-pagina zet.

## Gebruik

Zet de shortcode op een pagina:

```
[kaarten domain=https://kaarten.jatheater.nl]            alle actieve voorstellingen
[kaarten domain=https://kaarten.jatheater.nl poster]     idem, met de posters
[kaarten domain=https://kaarten.jatheater.nl id=41]      alleen voorstelling 41
```

| Optie | |
|---|---|
| `domain` | de kaartsite (verplicht) |
| `id` | alleen deze voorstelling, zonder titel: de pagina gaat er al over. Zonder `id`: alle actieve voorstellingen; bij één voorstelling meteen de details met titel, bij meer een kaart per voorstelling, met de speeldata meteen in beeld |
| `poster` | met de poster. Standaard zonder: de plugin staat meestal op een pagina die al afbeeldingen heeft. In de lijst klappen de speeldata dan uit (er is minder ruimte) |

Per voorstelling staan er de locatie, de prijzen, de opmerkingen en de speeldata
van vandaag en later, met de beschikbaarheid. Een speeldatum en de knop
"Kaarten bestellen" gaan naar de kaartsite.

## Hoe het werkt

- **Server-side**: de plugin haalt `/api/voorstelling` (of
  `/api/voorstelling/<id>`) en `/theme/theme.json` op bij de kaartsite en maakt
  er html van. Er is geen JavaScript nodig. De antwoorden blijven een minuut in
  de cache (een uur voor het thema); een fout blijft niet in de cache.
- **Eigen opmaak, los van het thema**: het overzicht staat in een Shadow DOM
  (`<kaarten-overzicht>` met `<template shadowrootmode="open">`). De css van het
  WordPress-thema komt er niet in, en die van de plugin niet uit. Alleen het
  lettertype en de lettergrootte van de pagina erven door.
- **Kleuren**: standaard die van de kaartsite (`colors` in `theme.json`). Op de
  WordPress-site zijn ze te overschrijven met CSS custom properties, bv. in de
  Extra CSS (Customizer → Extra CSS, of bij een blokthema Weergave → Editor →
  Stijlen → Extra CSS). Zo krijgt het blok een eigen achtergrond die opvalt op
  de pagina; let dan op het contrast van de tekst:

  ```css
  kaarten-overzicht {
    --kaarten-surface: #ffffff;   /* achtergrond */
    --kaarten-text: #222222;
    --kaarten-heading: #111111;
    --kaarten-muted: #595959;     /* bijzaken: zaal open, beschikbaarheid */
    --kaarten-border: #d9d9d9;
    --kaarten-primary: #2c4069;   /* links, datumblaadjes */
    --kaarten-button: #2c4069;
    --kaarten-on-button: #ffffff;
    --kaarten-warning: #8a4b00;   /* bijna vol */
    --kaarten-error: #b3261e;     /* uitverkocht */
  }
  ```

- **Live bijwerken**: de kaartsite meldt via Server-Sent Events (`/api/events`)
  welke uitvoering of voorstelling is gewijzigd. Een klein script
  (`assets/kaarten-live.js`) luistert daarnaar en haalt, als de melding dit
  overzicht raakt, na 2 tot 4 seconden de nieuwe inhoud op bij WordPress
  (`/wp-json/kaarten/v1/overzicht`). WordPress haalt de gegevens dan vers op
  (hooguit een seconde oud); bezoekers die tegelijk verversen delen dat ene
  verzoek. Zonder script werkt het overzicht gewoon, alleen niet live. De
  kaartsite moet `/api/events` met CORS toestaan (theater-tickets doet dat).
- **Paginacache**: pagina's kunnen uren oud uit een cache (plugin of hosting)
  komen. Is de html ouder dan een minuut (`data-rendered-at`), dan haalt het
  script bij het openen meteen de actuele inhoud op.
- **Veilig**: alles van de kaartsite wordt ge-escaped. Het REST-endpoint haalt
  alleen op wat een shortcode op de pagina zette: elk overzicht heeft een token
  (`wp_hash` over domein, id en poster); zonder geldig token geen verzoek naar
  buiten. In locatie en opmerkingen
  mag alleen eenvoudige opmaak (koppen, vet, cursief, lijsten, links); kleuren uit
  `theme.json` worden gecontroleerd. Alleen de domeinen uit de shortcodes worden
  opgehaald.

Vereist WordPress 6.4 en PHP 7.4 of nieuwer, en een browser met declarative
Shadow DOM (alle gangbare browsers sinds 2024). Een thema dat pagina's met
JavaScript inlaadt (`innerHTML`), toont het overzicht niet: declarative Shadow
DOM werkt alleen in html die de browser zelf laadt.

## Ontwikkelen en testen

Vereisten: pnpm en Docker. pnpm installeert de Node-versie uit `.nvmrc` zelf.
WordPress draait in Docker met [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/).

```sh
pnpm install
pnpm env:start          # WordPress op http://localhost:8888 (standaardlogin van wp-env)
pnpm test:env           # aparte testomgeving op http://localhost:8889
pnpm test:php           # PHPUnit met de testsuite van WordPress
pnpm test:e2e           # Playwright: isolatie, toegankelijkheid (axe), XSS
pnpm test               # alles
```

De eerste keer ook de PHP-dependencies en de browser voor Playwright:

```sh
scripts/tests-cli.sh composer install
pnpm exec playwright install chromium
```

- **Nep-kaartsites**: in beide omgevingen onderschept
  `tests/fixtures/router.php` verzoeken naar `*.test` en geeft de JSON uit
  `tests/fixtures` terug (`kaarten.test`, `een.test`, `leeg.test`,
  `kapot.test`, `onbereikbaar.test`, `kwaadaardig.test`). Echte kaartsites
  werken gewoon, bv. `[kaarten domain=https://kaarten.jatheater.nl]`.
- **Thema-css testen**: zet `?agressief=1` achter een pagina. Er komt dan css op
  de pagina zoals een slordig thema die heeft
  (`tests/e2e/mu-plugin/kaarten-e2e.php`); het overzicht hoort er niets van te
  merken.
- **Twee omgevingen**: de testsuite van WordPress installeert zijn database
  opnieuw. PHPUnit draait daarom in de testomgeving met eigen tabellen
  (`wptests_`), en de pagina's op :8888 blijven staan.
- `scripts/tests-cli.sh <commando>` voert een commando uit in de testomgeving
  (bv. `scripts/tests-cli.sh wp post list`), met `docker exec`: `wp-env run`
  vraagt eerst online de nieuwste WordPress-versie op.

## Installeren op een site

Download `kaarten-<versie>.zip` bij de nieuwste
[release](https://github.com/haayman/tickets_wordpress/releases) en upload die
in WordPress (Plugins → Nieuwe plugin → Plugin uploaden).

Een nieuwe versie uitbrengen: verhoog de versie in `kaarten.php` (`Version:` in
de kop en `KAARTEN_VERSION`, gelijk), commit, en push een tag met dat nummer:

```sh
git tag v2.0.1 && git push origin v2.0.1
```

GitHub Actions (`.github/workflows/release.yml`) maakt dan de release met de
zip; past de tag niet bij de versie, dan stopt hij. Zelf een zip maken kan ook:

```sh
pnpm plugin-zip         # dist/kaarten-<versie>.zip
```

De zip bevat de map `kaarten/` met alleen de plugin (`kaarten.php`,
`index.php`, `includes/`, `assets/` en deze README; zie `.gitattributes`). Hij
wordt met `git archive` gemaakt uit de laatste commit: commit dus eerst. Het
versienummer komt uit `KAARTEN_VERSION` in `kaarten.php`; verhoog dat (en
`Version:` in de kop) bij een nieuwe versie.

Bijwerken: upload de nieuwe zip; WordPress biedt aan de geïnstalleerde versie
te vervangen. Dat werkt alleen als de plugin al in de map `kaarten/` staat.
Staat een oude versie in een andere map (bv. `tickets_wordpress/`), deactiveer
en verwijder die dan eerst; de shortcodes op de pagina's blijven staan.
