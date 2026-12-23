<?php
/**
 * Nep-kaartsites voor de tests: onderschept wp_remote_get naar *.test en geeft
 * de JSON uit deze map terug, zodat de tests nooit het internet op gaan.
 *
 * - kaarten.test       twee voorstellingen (voorstellingen.json) en een thema
 * - een.test           alleen De Storm
 * - leeg.test          geen voorstellingen
 * - kapot.test         de API geeft een fout (500)
 * - onbereikbaar.test  geen verbinding
 * - kwaadaardig.test   html en scripts in alle velden (kwaadaardig.json)
 * - live.test          als kaarten.test, voor het live bijwerken (zie hieronder)
 * - inactief.test      De Storm, niet actief (de lijst is leeg, met id is hij er wel)
 *
 * Elke aanvraag wordt geteld in $GLOBALS['kaarten_test_requests'] (voor de
 * cachetest). Met de optie kaarten_test_vrije_plaatsen ({"101": 3}) krijgen
 * uitvoeringen van live.test een ander aantal vrije plaatsen, alsof er net
 * gereserveerd is. Alleen live.test: andere tests draaien tegelijk.
 */

function kaarten_test_fixture($file)
{
  return json_decode(file_get_contents(__DIR__ . '/' . $file), false);
}

function kaarten_test_response($status, $body)
{
  return [
    'headers' => [],
    'body' => is_string($body) ? $body : wp_json_encode($body),
    'response' => ['code' => $status, 'message' => ''],
    'cookies' => [],
    'filename' => null,
  ];
}

/** het antwoord van een nep-kaartsite op $url, of null als het geen nep-site is */
function kaarten_test_route($url)
{
  $host = wp_parse_url($url, PHP_URL_HOST);
  $path = rtrim((string) wp_parse_url($url, PHP_URL_PATH), '/');
  if (!$host || substr($host, -5) !== '.test') {
    return null;
  }
  $GLOBALS['kaarten_test_requests'][] = $url;

  if ($host === 'onbereikbaar.test') {
    return new WP_Error('http_request_failed', 'cURL error 6: Could not resolve host');
  }
  if ($host === 'kapot.test') {
    return kaarten_test_response(500, '{"message":"Internal server error"}');
  }
  if ($path === '/theme/theme.json') {
    return $host === 'kaarten.test'
      ? kaarten_test_response(200, kaarten_test_fixture('theme.json'))
      : kaarten_test_response(404, '{"message":"niet gevonden"}');
  }

  $voorstellingen = [
    'kaarten.test' => kaarten_test_fixture('voorstellingen.json'),
    'een.test' => array_slice(kaarten_test_fixture('voorstellingen.json'), 0, 1),
    'leeg.test' => [],
    'kwaadaardig.test' => kaarten_test_fixture('kwaadaardig.json'),
    'live.test' => kaarten_test_fixture('voorstellingen.json'),
    'inactief.test' => array_map(function ($voorstelling) {
      $voorstelling->active = false;
      return $voorstelling;
    }, array_slice(kaarten_test_fixture('voorstellingen.json'), 0, 1)),
  ];
  $all = isset($voorstellingen[$host]) ? $voorstellingen[$host] : [];
  $vrije_plaatsen = $host === 'live.test' ? (array) get_option('kaarten_test_vrije_plaatsen', []) : [];
  foreach ($all as $voorstelling) {
    foreach ($voorstelling->uitvoeringen as $uitvoering) {
      if (isset($vrije_plaatsen[$uitvoering->id])) {
        $uitvoering->vrije_plaatsen = (int) $vrije_plaatsen[$uitvoering->id];
      }
    }
  }

  if ($path === '/api/voorstelling') {
    return kaarten_test_response(200, array_values(array_filter($all, function ($voorstelling) {
      return $voorstelling->active;
    })));
  }
  if (preg_match('#^/api/voorstelling/(\d+)$#', $path, $match)) {
    foreach ($all as $voorstelling) {
      if ($voorstelling->id === (int) $match[1]) {
        return kaarten_test_response(200, $voorstelling);
      }
    }
    return kaarten_test_response(404, '{"message":"niet gevonden"}');
  }
  return kaarten_test_response(404, '{"message":"niet gevonden"}');
}

add_filter('pre_http_request', function ($preempt, $args, $url) {
  $response = kaarten_test_route($url);
  return $response === null ? $preempt : $response;
}, 10, 3);
