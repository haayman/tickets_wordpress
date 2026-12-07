<?php

/**
 * Live bijwerken (includes/live.php): de attributen voor het script en het
 * REST-endpoint dat de verse inhoud geeft. Echte WordPress, nep-kaartsites
 * (tests/fixtures/router.php).
 */
class LiveTest extends WP_UnitTestCase
{
  public function set_up()
  {
    parent::set_up();
    $GLOBALS['kaarten_test_requests'] = [];
    delete_option('kaarten_test_vrije_plaatsen');
  }

  /** de waarde van een attribuut van <kaarten-overzicht>, of null */
  private static function attribute($html, $name)
  {
    if (!preg_match('#<kaarten-overzicht[^>]*\s' . preg_quote($name, '#') . '="([^"]*)"#', $html, $match)) {
      return null;
    }
    return html_entity_decode($match[1], ENT_QUOTES);
  }

  /** GET /wp-json/kaarten/v1/overzicht met de parameters uit de data-refresh van een overzicht */
  private static function refresh(array $params)
  {
    $request = new WP_REST_Request('GET', '/kaarten/v1/overzicht');
    $request->set_query_params($params);
    return rest_get_server()->dispatch($request);
  }

  /** de parameters uit data-refresh van de shortcode */
  private static function refresh_params($shortcode_attributes)
  {
    $url = self::attribute(do_shortcode('[kaarten ' . $shortcode_attributes . ']'), 'data-refresh');
    parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $params);
    unset($params['rest_route']);
    return $params;
  }

  /**
   * @testdox het overzicht weet waar de meldingen vandaan komen en waar de verse inhoud staat
   */
  public function test_attributes()
  {
    $html = do_shortcode('[kaarten domain=https://kaarten.test id=26]');

    $this->assertSame('https://kaarten.test/api/events', self::attribute($html, 'data-events'));
    $this->assertStringContainsString('kaarten/v1/overzicht', urldecode(self::attribute($html, 'data-refresh')));
    $this->assertNull(self::attribute($html, 'data-all'));
  }

  /**
   * @testdox zonder id telt ook een nieuwe voorstelling (data-all)
   */
  public function test_all()
  {
    $this->assertSame('', self::attribute(do_shortcode('[kaarten domain=https://kaarten.test]'), 'data-all'));
  }

  /**
   * @testdox de speeldata en voorstellingen zijn te herkennen aan hun id
   */
  public function test_data_ids()
  {
    $html = do_shortcode('[kaarten domain=https://kaarten.test id=26]');

    $this->assertStringContainsString('data-voorstelling="26"', $html);
    $this->assertStringContainsString('<li data-uitvoering="101">', $html);
  }

  /**
   * @testdox het script komt alleen op pagina's met een overzicht
   */
  public function test_script()
  {
    wp_dequeue_script('kaarten-live'); // van een eerdere test
    $this->assertFalse(wp_script_is('kaarten-live', 'enqueued'));

    do_shortcode('[kaarten domain=https://kaarten.test]');

    $this->assertTrue(wp_script_is('kaarten-live', 'enqueued'));
  }

  /**
   * @testdox het endpoint geeft de inhoud van het overzicht, niet uit de cache van de browser
   */
  public function test_refresh()
  {
    $response = self::refresh(self::refresh_params('domain=https://kaarten.test id=26'));

    $this->assertSame(200, $response->get_status());
    $this->assertStringContainsString('40 vrije plaatsen', $response->get_data()['html']);
    $this->assertSame('no-store', $response->get_headers()['Cache-Control']);
  }

  /**
   * @testdox met de optie poster ook in de verse inhoud de poster
   */
  public function test_refresh_poster()
  {
    $response = self::refresh(self::refresh_params('domain=https://een.test poster'));

    $this->assertStringContainsString('<img', $response->get_data()['html']);
  }

  public function tampered()
  {
    return [
      'ander domein' => ['wijziging' => ['domain' => 'https://169.254.169.254']],
      'andere voorstelling' => ['wijziging' => ['id' => 27]],
      'poster erbij' => ['wijziging' => ['poster' => 1]],
      'zelfgemaakt token' => ['wijziging' => ['token' => 'abc']],
    ];
  }

  // anders kon iedereen deze server elk adres laten ophalen (SSRF)
  /**
   * @dataProvider tampered
   * @testdox alleen wat de shortcode op de pagina zette: $_dataName geeft 403 zonder verzoek naar buiten
   */
  public function test_tampered(array $wijziging)
  {
    $params = array_merge(self::refresh_params('domain=https://kaarten.test id=26'), $wijziging);
    $GLOBALS['kaarten_test_requests'] = [];

    $response = self::refresh($params);

    $this->assertSame(403, $response->get_status());
    $this->assertSame([], $GLOBALS['kaarten_test_requests']);
  }

  /**
   * @testdox na een melding verse gegevens, ook als de pagina ze net uit de cache had
   */
  public function test_fresh_after_change()
  {
    $params = self::refresh_params('domain=https://live.test id=26'); // vult de cache: 40 vrij
    update_option('kaarten_test_vrije_plaatsen', [101 => 3]); // er is gereserveerd
    // het script vraagt pas 2 s na de melding om verse inhoud; zo oud is de cache dan zeker
    $cache_key = 'kaarten_' . md5('https://live.test/api/voorstelling/26');
    $cached = get_transient($cache_key);
    $cached['fetched_at'] -= 2;
    set_transient($cache_key, $cached, MINUTE_IN_SECONDS);

    $html = self::refresh(array_merge($params, ['fresh' => 1]))->get_data()['html'];

    $this->assertStringContainsString('3 vrije plaatsen', $html);
    $this->assertStringNotContainsString('40 vrije plaatsen', $html);
  }

  // een pagina uit de paginacache vraagt bij het openen de actuele inhoud; dat
  // mag uit de gewone cache, anders werd het een verzoek per bezoeker
  /**
   * @testdox zonder melding (pagina uit de paginacache) uit de gewone cache van een minuut
   */
  public function test_refresh_without_change_uses_cache()
  {
    $params = self::refresh_params('domain=https://live.test id=26');
    $GLOBALS['kaarten_test_requests'] = [];
    $cache_key = 'kaarten_' . md5('https://live.test/api/voorstelling/26');
    $cached = get_transient($cache_key);
    $cached['fetched_at'] -= 30;
    set_transient($cache_key, $cached, MINUTE_IN_SECONDS);

    self::refresh($params);

    $this->assertSame([], $GLOBALS['kaarten_test_requests']);
  }

  /**
   * @testdox het overzicht weet wanneer het gemaakt is (voor een pagina uit de paginacache)
   */
  public function test_rendered_at()
  {
    $rendered_at = (int) self::attribute(do_shortcode('[kaarten domain=https://kaarten.test]'), 'data-rendered-at');

    $this->assertEqualsWithDelta(time(), $rendered_at, 5);
  }

  /**
   * @testdox open pagina's die vlak na elkaar verversen, delen één verzoek naar de kaartsite
   */
  public function test_refreshes_share_request()
  {
    $params = self::refresh_params('domain=https://kaarten.test id=26');
    $GLOBALS['kaarten_test_requests'] = [];

    self::refresh(array_merge($params, ['fresh' => 1]));
    self::refresh(array_merge($params, ['fresh' => 1]));

    $this->assertCount(0, $GLOBALS['kaarten_test_requests']); // de cache van de shortcode is nog vers
  }
}
