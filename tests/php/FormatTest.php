<?php

/**
 * Datums, bedragen en beschikbaarheid (includes/format.php): zonder API, met
 * uitvoeringen als losse objecten zoals de API ze geeft.
 */
class FormatTest extends WP_UnitTestCase
{
  /** een uitvoering zoals de API hem geeft; alleen de velden die ertoe doen */
  private static function uitvoering(array $fields)
  {
    return (object) array_merge(
      ['aanvang' => '2099-03-14T19:00:00.000Z', 'vrije_plaatsen' => 10, 'wachtlijst' => 0, 'te_koop' => 0],
      $fields
    );
  }

  /**
   * @testdox bedragen in euro met een komma: € 7,50 en € 1.234,00
   */
  public function test_money()
  {
    $this->assertSame('€ 7,50', kaarten_format_money(7.5));
    $this->assertSame('€ 1.234,00', kaarten_format_money(1234));
  }

  // de API geeft UTC; in maart is het in Nederland een uur later, in april (zomertijd) twee
  /**
   * @testdox tijden van de API staan in de Nederlandse tijd, ook in de zomertijd
   */
  public function test_dutch_time()
  {
    $this->assertSame('20:00', kaarten_date('2099-03-14T19:00:00.000Z')->format('H:i'));
    $this->assertSame('14:00', kaarten_date('2099-04-01T12:00:00.000Z')->format('H:i'));
  }

  public static function statussen()
  {
    return [
      'vrije plaatsen' => ['uitvoering' => ['vrije_plaatsen' => 40], 'verkoopbaar' => true, 'tekst' => '40 vrije plaatsen'],
      'één vrije plaats' => ['uitvoering' => ['vrije_plaatsen' => 1], 'verkoopbaar' => true, 'tekst' => '1 vrije plaats'],
      'uitverkocht' => ['uitvoering' => ['vrije_plaatsen' => 0], 'verkoopbaar' => true, 'tekst' => 'Uitverkocht, wachtlijst: 0'],
      'wachtlijst en te koop' => ['uitvoering' => ['vrije_plaatsen' => 0, 'wachtlijst' => 3, 'te_koop' => 1], 'verkoopbaar' => true, 'tekst' => 'Uitverkocht, wachtlijst: 3, te koop: 1'],
      'al begonnen' => ['uitvoering' => ['vrije_plaatsen' => 5], 'verkoopbaar' => false, 'tekst' => '5 vrije plaatsen (gesloten)'],
    ];
  }

  // dezelfde woorden als de kaartsite (UitvoeringStatus.vue)
  /**
   * @dataProvider statussen
   * @testdox beschikbaarheid in woorden: $_dataName
   */
  public function test_status_text(array $uitvoering, bool $verkoopbaar, string $tekst)
  {
    $this->assertSame($tekst, kaarten_status_text(self::uitvoering($uitvoering), $verkoopbaar));
  }

  // bij 10 vrije plaatsen of minder "bijna vol" (zoals de kaartsite), bij 0 uitverkocht
  /**
   * @testdox bijna vol bij tien vrije plaatsen of minder, vol bij nul
   */
  public function test_availability()
  {
    $this->assertSame('', kaarten_availability(self::uitvoering(['vrije_plaatsen' => 11])));
    $this->assertSame('few', kaarten_availability(self::uitvoering(['vrije_plaatsen' => 10])));
    $this->assertSame('full', kaarten_availability(self::uitvoering(['vrije_plaatsen' => 0])));
  }

  /**
   * @testdox alleen uitvoeringen van vandaag en later, op volgorde, ook die van vandaag die al begonnen is
   */
  public function test_upcoming_uitvoeringen()
  {
    $now = new DateTimeImmutable('2099-03-14T21:00:00+01:00');
    $voorstelling = (object) [
      'uitvoeringen' => [
        self::uitvoering(['id' => 3, 'aanvang' => '2099-03-21T19:00:00.000Z']),
        self::uitvoering(['id' => 1, 'aanvang' => '2099-03-13T19:00:00.000Z']), // gisteren
        self::uitvoering(['id' => 2, 'aanvang' => '2099-03-14T19:00:00.000Z']), // vanavond 20:00, al begonnen
      ],
    ];

    $ids = array_map(function ($uitvoering) {
      return $uitvoering->id;
    }, kaarten_upcoming_uitvoeringen($voorstelling, $now));

    $this->assertSame([2, 3], $ids);
  }

  /**
   * @testdox te reserveren tot de voorstelling begint
   */
  public function test_verkoopbaar()
  {
    $uitvoering = self::uitvoering(['aanvang' => '2099-03-14T19:00:00.000Z']); // 20:00 Nederlandse tijd

    $this->assertTrue(kaarten_is_verkoopbaar($uitvoering, new DateTimeImmutable('2099-03-14T19:59:00+01:00')));
    $this->assertFalse(kaarten_is_verkoopbaar($uitvoering, new DateTimeImmutable('2099-03-14T20:00:00+01:00')));
  }

  public static function datumlijsten()
  {
    return [
      'één dag' => ['aanvangen' => ['2099-03-14T19:00:00.000Z'], 'tekst' => 'zaterdag 14 maart 2099'],
      'twee voorstellingen op één dag' => ['aanvangen' => ['2099-03-14T13:00:00.000Z', '2099-03-14T19:00:00.000Z'], 'tekst' => 'zaterdag 14 maart 2099'],
      'meer maanden' => ['aanvangen' => ['2099-03-14T19:00:00.000Z', '2099-03-15T13:30:00.000Z', '2099-03-21T19:00:00.000Z', '2099-04-01T12:00:00.000Z'], 'tekst' => '14, 15 en 21 maart, 1 april 2099'],
      'over de jaarwisseling' => ['aanvangen' => ['2098-12-31T19:00:00.000Z', '2099-01-02T19:00:00.000Z'], 'tekst' => '31 december 2098, 2 januari 2099'],
    ];
  }

  // zoals de kaartsite (formatDateList.ts): het jaar alleen bij de laatste maand van dat jaar
  /**
   * @dataProvider datumlijsten
   * @testdox speeldagen in het kort: $_dataName
   */
  public function test_date_list(array $aanvangen, string $tekst)
  {
    $uitvoeringen = array_map(function ($aanvang) {
      return self::uitvoering(['aanvang' => $aanvang]);
    }, $aanvangen);

    $this->assertSame($tekst, kaarten_format_date_list($uitvoeringen));
  }

  /**
   * @testdox alleen prijzen voor bezoekers, niet die voor spelers
   */
  public function test_public_prijzen()
  {
    $voorstelling = (object) ['prijzen' => [
      (object) ['description' => 'volwassene', 'role' => null],
      (object) ['description' => 'vrijkaart', 'role' => 'speler'],
    ]];

    $this->assertSame(['volwassene'], array_column(kaarten_public_prijzen($voorstelling), 'description'));
  }
}
