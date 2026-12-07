<?php
/**
 * Live bijwerken: de kaartsite meldt via Server-Sent Events (/api/events)
 * welke uitvoering of voorstelling is gewijzigd. assets/kaarten-live.js luistert
 * daarnaar en haalt bij een wijziging die het overzicht raakt de inhoud opnieuw
 * op bij het REST-endpoint hieronder, dat dezelfde PHP gebruikt als de
 * shortcode.
 *
 * Pagina's staan vaak in een paginacache (een plugin of de hosting): de html
 * kan uren oud zijn. Daarom ook: is de html bij het openen ouder dan een minuut
 * (data-rendered-at), dan haalt het script meteen de actuele inhoud op. Het
 * token verloopt niet (geen WordPress-nonce), zodat het ook in een oude,
 * gecachte pagina werkt.
 *
 * Het endpoint haalt alleen op wat de shortcode zelf op de pagina heeft gezet:
 * elk overzicht krijgt een token (wp_hash, met de geheime sleutels van deze
 * site) over domein, id en poster. Zonder geldig token geen verzoek naar buiten
 * (anders kon iedereen deze server elk adres laten ophalen).
 */

if (!defined('ABSPATH')) {
  exit;
}

const KAARTEN_REST_NAMESPACE = 'kaarten/v1';
const KAARTEN_REST_ROUTE = '/overzicht';

/** het token voor dit overzicht */
function kaarten_live_token($base_url, $id, $with_poster)
{
  return wp_hash(implode('|', ['kaarten', $base_url, absint($id), $with_poster ? 1 : 0]));
}

/** de data-attributen van <kaarten-overzicht> voor het script */
function kaarten_live_attributes($base_url, $id, $with_poster)
{
  $refresh = add_query_arg(
    [
      'domain' => rawurlencode($base_url),
      'id' => absint($id),
      'poster' => $with_poster ? 1 : 0,
      'token' => kaarten_live_token($base_url, $id, $with_poster),
    ],
    rest_url(KAARTEN_REST_NAMESPACE . KAARTEN_REST_ROUTE)
  );
  $attributes = [
    'data-events' => $base_url . '/api/events',
    'data-refresh' => $refresh,
    // wanneer deze html gemaakt is (Unix-tijd), om een gecachte pagina te herkennen
    'data-rendered-at' => (string) time(),
  ];
  if (!$id) {
    // alle voorstellingen: ook een nieuwe of weggehaalde voorstelling telt
    $attributes['data-all'] = '';
  }
  return $attributes;
}

/** het script alleen op pagina's met een overzicht, onderaan en zonder te blokkeren */
function kaarten_enqueue_live_script()
{
  wp_enqueue_script(
    'kaarten-live',
    plugins_url('assets/kaarten-live.js', KAARTEN_PLUGIN_DIR . 'kaarten.php'),
    [],
    KAARTEN_VERSION,
    ['in_footer' => true, 'strategy' => 'defer']
  );
}

add_action('rest_api_init', function () {
  register_rest_route(KAARTEN_REST_NAMESPACE, KAARTEN_REST_ROUTE, [
    'methods' => 'GET',
    // openbaar, net als de pagina zelf; het token bepaalt wat er mag
    'permission_callback' => '__return_true',
    'args' => [
      'domain' => ['type' => 'string', 'required' => true],
      'id' => ['type' => 'integer', 'default' => 0],
      'poster' => ['type' => 'integer', 'default' => 0],
      'token' => ['type' => 'string', 'required' => true],
      // 1 na een melding van de kaartsite: dan moeten de gegevens vers zijn
      'fresh' => ['type' => 'integer', 'default' => 0],
    ],
    'callback' => 'kaarten_rest_overzicht',
  ]);
});

/**
 * GET /wp-json/kaarten/v1/overzicht: de actuele inhoud van één overzicht, als
 * { html }. Met fresh=1 (na een melding) hooguit KAARTEN_FRESH_SECONDS oud,
 * anders uit de gewone cache (een minuut).
 */
function kaarten_rest_overzicht(WP_REST_Request $request)
{
  $base_url = kaarten_base_url($request['domain']);
  $id = absint($request['id']);
  $with_poster = (bool) $request['poster'];
  if (!$base_url || !hash_equals(kaarten_live_token($base_url, $id, $with_poster), (string) $request['token'])) {
    return new WP_Error('kaarten_token', 'Ongeldig token', ['status' => 403]);
  }

  $max_age = $request['fresh'] ? KAARTEN_FRESH_SECONDS : null;
  $response = new WP_REST_Response(['html' => kaarten_render_content($base_url, $id, $with_poster, $max_age)]);
  $response->header('Cache-Control', 'no-store');
  return $response;
}
