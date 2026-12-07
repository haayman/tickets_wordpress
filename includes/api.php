<?php
/**
 * Gegevens van de kaartsite (theater-tickets) ophalen, server-side.
 *
 * Alleen de domeinen uit de shortcodes worden opgehaald: er is geen endpoint
 * dat een bezoeker een adres laat kiezen. Antwoorden blijven een minuut in de
 * cache (transient), zodat niet elke bezoeker een verzoek naar de kaartsite
 * doet; het thema een uur.
 */

if (!defined('ABSPATH')) {
  exit;
}

const KAARTEN_CACHE_SECONDS = MINUTE_IN_SECONDS;
/**
 * Na een melding van de kaartsite (live bijwerken) mag een antwoord hooguit zo
 * oud zijn. Het script vraagt pas 2 seconden of later na de melding om de verse
 * inhoud (assets/kaarten-live.js), dus een antwoord van hooguit 1 seconde oud
 * is altijd van na de wijziging. Open pagina's die vlak na elkaar verversen,
 * delen zo één verzoek naar de kaartsite.
 */
const KAARTEN_FRESH_SECONDS = 1.0;
const KAARTEN_THEME_CACHE_SECONDS = HOUR_IN_SECONDS;
const KAARTEN_TIMEOUT_SECONDS = 5;

/**
 * Het domein uit de shortcode als basisadres (https://kaarten.example.nl), of
 * null als het geen http(s)-adres is.
 */
function kaarten_base_url($domain)
{
  $url = esc_url_raw(trim((string) $domain), ['http', 'https']);
  if (!$url || !wp_parse_url($url, PHP_URL_HOST)) {
    return null;
  }
  return untrailingslashit($url);
}

/**
 * JSON van $url als objecten, of null bij een fout (geen verbinding, geen 200,
 * geen JSON). Fouten blijven niet in de cache: de volgende bezoeker probeert
 * het opnieuw. $max_age: hoe oud een antwoord uit de cache hooguit mag zijn
 * (standaard zo lang als het bewaard wordt).
 */
function kaarten_fetch_json($url, $cache_seconds = KAARTEN_CACHE_SECONDS, $max_age = null)
{
  $cache_key = 'kaarten_' . md5($url);
  $cached = get_transient($cache_key);
  if (is_array($cached) && isset($cached['fetched_at']) && ($max_age === null || microtime(true) - $cached['fetched_at'] <= $max_age)) {
    return $cached['data'];
  }

  $response = wp_remote_get($url, [
    'timeout' => KAARTEN_TIMEOUT_SECONDS,
    'headers' => ['Accept' => 'application/json'],
  ]);
  if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
    return null;
  }
  $data = json_decode(wp_remote_retrieve_body($response), false);
  if ($data === null) {
    return null;
  }

  set_transient($cache_key, ['fetched_at' => microtime(true), 'data' => $data], $cache_seconds);
  return $data;
}

/** de actieve voorstellingen, of null bij een fout */
function kaarten_get_voorstellingen($base_url, $max_age = null)
{
  $voorstellingen = kaarten_fetch_json($base_url . '/api/voorstelling', KAARTEN_CACHE_SECONDS, $max_age);
  return is_array($voorstellingen) ? $voorstellingen : null;
}

/** één voorstelling (ook een niet-actieve), of null bij een fout of als hij niet bestaat */
function kaarten_get_voorstelling($base_url, $id, $max_age = null)
{
  $voorstelling = kaarten_fetch_json($base_url . '/api/voorstelling/' . absint($id), KAARTEN_CACHE_SECONDS, $max_age);
  return is_object($voorstelling) && isset($voorstelling->id) ? $voorstelling : null;
}

/**
 * Het thema van de kaartsite (theme.json): of het donker is en de kleuren.
 * Zonder thema: licht en geen kleuren (de plugin heeft eigen standaardkleuren).
 */
function kaarten_get_theme($base_url)
{
  $theme = kaarten_fetch_json($base_url . '/theme/theme.json', KAARTEN_THEME_CACHE_SECONDS);
  if (!is_object($theme)) {
    return ['dark' => false, 'colors' => []];
  }
  return [
    'dark' => !empty($theme->dark),
    'colors' => isset($theme->colors) && is_object($theme->colors) ? (array) $theme->colors : [],
  ];
}
