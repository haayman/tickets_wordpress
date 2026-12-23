<?php

/**
 * De shortcode in een echte WordPress (testsuite van WordPress). De
 * kaartsites zijn nep: tests/fixtures/router.php onderschept wp_remote_get naar
 * *.test en geeft de JSON uit tests/fixtures (De Storm met vier uitvoeringen,
 * waarvan één in 2020; Kinderen van de Zee met één).
 */
class ShortcodeTest extends WP_UnitTestCase
{
  public function set_up()
  {
    parent::set_up();
    $GLOBALS['kaarten_test_requests'] = [];
  }

  private static function shortcode($attributes)
  {
    return do_shortcode('[kaarten ' . $attributes . ']');
  }

  /**
   * @testdox het overzicht staat in een Shadow DOM, met de css erin
   */
  public function test_shadow_dom()
  {
    $html = self::shortcode('domain=https://kaarten.test');

    $this->assertMatchesRegularExpression('#^<kaarten-overzicht class="kaarten-overzicht"[^>]*><template shadowrootmode="open"><style>#', $html);
    $this->assertStringEndsWith('</template></kaarten-overzicht>', $html);
  }

  /**
   * @testdox zonder id: een kaart per actieve voorstelling, met een knop naar de kaartsite
   */
  public function test_list()
  {
    $html = self::shortcode('domain=https://kaarten.test');

    $this->assertStringContainsString('De Storm', $html);
    $this->assertStringContainsString('Kinderen van de Zee', $html);
    $this->assertStringContainsString('href="https://kaarten.test/voorstelling/26"', $html);
    $this->assertStringContainsString('href="https://kaarten.test/voorstelling/27"', $html);
  }

  /**
   * @testdox in de lijst zonder poster staan de speeldata meteen in beeld
   */
  public function test_list_speeldata_visible()
  {
    $html = self::shortcode('domain=https://kaarten.test');

    $this->assertStringNotContainsString('<details', $html);
    $this->assertStringContainsString('<li data-uitvoering="102">', $html);
  }

  /**
   * @testdox in de lijst met poster klappen de speeldata uit
   */
  public function test_list_poster_speeldata_collapsed()
  {
    $this->assertMatchesRegularExpression('#<details[^>]*>.*?data-uitvoering="102"#s', self::shortcode('domain=https://kaarten.test poster'));
  }

  // de plugin staat meestal op een pagina die al afbeeldingen heeft
  /**
   * @testdox standaard zonder poster; met de optie poster wel
   */
  public function test_poster_flag()
  {
    $this->assertStringNotContainsString('<img', self::shortcode('domain=https://kaarten.test'));
    $this->assertStringContainsString('src="https://theater.test/poster-de-storm.jpg"', self::shortcode('domain=https://kaarten.test poster'));
  }

  /**
   * @testdox met id: die voorstelling zonder titel (de pagina gaat er al over)
   */
  public function test_detail_without_title()
  {
    $html = self::shortcode('domain=https://kaarten.test id=26');

    $this->assertStringNotContainsString('class="kaarten__title"', $html);
    $this->assertStringContainsString('Theater Fazant, Deventer', $html);
  }

  /**
   * @testdox met id van een niet-actieve voorstelling: een melding, niets te bestellen
   */
  public function test_detail_inactive()
  {
    $html = self::shortcode('domain=https://inactief.test id=26');

    $this->assertStringContainsString('geen kaarten te koop', $html);
    $this->assertStringNotContainsString('uitvoering_id=', $html);
    $this->assertStringNotContainsString('Kaarten bestellen', $html);
  }

  /**
   * @testdox één actieve voorstelling: meteen de details, met titel
   */
  public function test_single_voorstelling()
  {
    $html = self::shortcode('domain=https://een.test');

    $this->assertMatchesRegularExpression('#<h2 class="kaarten__title">De Storm</h2>#', $html);
    $this->assertStringContainsString('kaarten__facts', $html);
  }

  /**
   * @testdox de prijzen voor bezoekers, niet de vrijkaart voor spelers
   */
  public function test_prijzen()
  {
    $html = self::shortcode('domain=https://kaarten.test id=26');

    $this->assertStringContainsString('volwassene', $html);
    $this->assertStringContainsString('€ 7,50', $html);
    $this->assertStringNotContainsString('vrijkaart', $html);
  }

  /**
   * @testdox opmerkingen houden hun opmaak (vet), maar niets gevaarlijks
   */
  public function test_opmerkingen()
  {
    $html = self::shortcode('domain=https://kaarten.test id=26');

    $this->assertStringContainsString('<strong>rolstoeltoegankelijk</strong>', $html);
  }

  /**
   * @testdox een kop in de opmerkingen is h3 onder de titel, en h2 als er geen titel is
   */
  public function test_heading_level()
  {
    $this->assertStringContainsString('<h3>Toegankelijkheid</h3>', self::shortcode('domain=https://een.test'));
    $this->assertStringContainsString('<h2>Toegankelijkheid</h2>', self::shortcode('domain=https://kaarten.test id=26'));
  }

  /**
   * @testdox voorbije uitvoeringen staan er niet in; de andere linken naar bestellen voor die dag
   */
  public function test_uitvoeringen()
  {
    $html = self::shortcode('domain=https://kaarten.test id=26');

    $this->assertStringNotContainsString('uitvoering_id=100', $html); // 14 maart 2020
    foreach ([101, 102, 103] as $id) {
      $this->assertStringContainsString('href="https://kaarten.test/voorstelling/26?uitvoering_id=' . $id . '"', $html);
    }
    $this->assertStringContainsString('20:00 uur', $html);
    $this->assertStringContainsString('zaal open 19:30 uur', $html);
    $this->assertStringContainsString('matinee', $html);
  }

  /**
   * @testdox per uitvoering de beschikbaarheid, bijna vol en uitverkocht apart gemarkeerd
   */
  public function test_status()
  {
    $html = self::shortcode('domain=https://kaarten.test id=26');

    $this->assertStringContainsString('40 vrije plaatsen', $html);
    $this->assertMatchesRegularExpression('#kaarten__uitvoering--few".*?2 vrije plaatsen#s', $html);
    $this->assertMatchesRegularExpression('#kaarten__uitvoering--full".*?Uitverkocht, wachtlijst: 3, te koop: 1#s', $html);
  }

  // bij 2 vrije plaatsen of minder (De Storm heeft een matinee met 2)
  /**
   * @testdox bijna uitverkocht: uitleg over de wachtlijst
   */
  public function test_wachtlijst_hint()
  {
    $this->assertStringContainsString('wachtlijst te nemen', self::shortcode('domain=https://kaarten.test id=26'));
    $this->assertStringNotContainsString('wachtlijst te nemen', self::shortcode('domain=https://kaarten.test id=27'));
  }

  /**
   * @testdox geen voorstellingen: een melding
   */
  public function test_no_voorstellingen()
  {
    $this->assertStringContainsString('Er zijn op dit moment geen voorstellingen.', self::shortcode('domain=https://leeg.test'));
  }

  public static function failingSites()
  {
    return [
      'een fout van de API' => ['domein' => 'kapot.test'],
      'geen verbinding' => ['domein' => 'onbereikbaar.test'],
      'onbekende voorstelling' => ['domein' => 'kaarten.test', 'id' => 999],
    ];
  }

  /**
   * @dataProvider failingSites
   * @testdox kaartsite niet beschikbaar ($_dataName): een link naar de kaartsite
   */
  public function test_unavailable(string $domein, int $id = 0)
  {
    $html = self::shortcode('domain=https://' . $domein . ($id ? ' id=' . $id : ''));

    $this->assertStringContainsString('Het kaartenoverzicht is nu niet beschikbaar', $html);
    $this->assertStringContainsString('<a href="https://' . $domein . '">' . $domein . '</a>', $html);
  }

  /**
   * @testdox zonder domein ziet een bezoeker niets, een redacteur een uitleg
   */
  public function test_missing_domain()
  {
    $this->assertSame('', self::shortcode(''));

    wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
    $this->assertStringContainsString('geef in de shortcode een domein op', self::shortcode(''));
  }

  /**
   * @testdox alleen http(s): een javascript:-domein wordt niet gebruikt
   */
  public function test_javascript_domain()
  {
    $html = self::shortcode('domain=javascript:alert(1)');

    $this->assertSame('', $html);
    $this->assertSame([], $GLOBALS['kaarten_test_requests']);
  }

  // de kaartsite is een andere server: wat daar wordt ingevuld, mag hier geen script worden
  /**
   * @testdox html en scripts uit de API worden onschadelijk gemaakt
   */
  public function test_escaping()
  {
    $html = self::shortcode('domain=https://kwaadaardig.test poster');

    $this->assertStringNotContainsString('<script', $html);
    $this->assertStringNotContainsString('<img src=x', $html);
    // geen event-attributen in echte tags; als ge-escapete tekst (&lt;b onmouseover…) is het onschadelijk
    $this->assertDoesNotMatchRegularExpression('/<[^>]*\son\w+=/i', $html);
    $this->assertStringNotContainsString('javascript:', $html);
    // de tekst zelf blijft zichtbaar, als tekst
    $this->assertStringContainsString('&lt;script&gt;alert(&#039;titel&#039;)&lt;/script&gt;Kwaadaardig', $html);
  }

  /**
   * @testdox de kleuren komen uit het thema van de kaartsite, en zijn op de pagina te overschrijven
   */
  public function test_theme_colors()
  {
    $html = self::shortcode('domain=https://kaarten.test');

    $this->assertStringContainsString('--_primary: var(--kaarten-primary, #F47E2C);', $html);
    $this->assertStringContainsString('--_surface: var(--kaarten-surface, #2b2b2b);', $html);
  }

  // theme.json in de testdata heeft een "kleur" die uit de css probeert te breken
  /**
   * @testdox een ongeldige kleur uit het thema wordt niet gebruikt
   */
  public function test_invalid_theme_color()
  {
    $html = self::shortcode('domain=https://kaarten.test');

    $this->assertStringNotContainsString('red; }', $html);
    $this->assertStringContainsString('--_warning: var(--kaarten-warning, #ffc266);', $html); // standaard voor donker
  }

  /**
   * @testdox zonder thema: de lichte standaardkleuren
   */
  public function test_without_theme()
  {
    $html = self::shortcode('domain=https://leeg.test');

    $this->assertStringContainsString('--_surface: var(--kaarten-surface, #ffffff);', $html);
  }

  /**
   * @testdox een tweede bezoeker krijgt het overzicht uit de cache, zonder verzoek naar de kaartsite
   */
  public function test_cache()
  {
    self::shortcode('domain=https://kaarten.test');
    $first = count($GLOBALS['kaarten_test_requests']);

    self::shortcode('domain=https://kaarten.test');

    $this->assertSame(2, $first); // voorstellingen en thema
    $this->assertCount($first, $GLOBALS['kaarten_test_requests']);
  }

  /**
   * @testdox een fout blijft niet in de cache: de volgende bezoeker probeert het opnieuw
   */
  public function test_error_not_cached()
  {
    self::shortcode('domain=https://kapot.test');
    $first = count($GLOBALS['kaarten_test_requests']);

    self::shortcode('domain=https://kapot.test');

    $this->assertGreaterThan($first, count($GLOBALS['kaarten_test_requests']));
  }
}
