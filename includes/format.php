<?php
/**
 * Datums, bedragen en beschikbaarheid in het Nederlands, zoals de kaartsite ze
 * toont. Tijden van de API zijn UTC; hier in de Nederlandse tijd.
 */

if (!defined('ABSPATH')) {
  exit;
}

const KAARTEN_TIMEZONE = 'Europe/Amsterdam';

/** bij zoveel vrije plaatsen of minder: "bijna vol" (zoals de kaartsite) */
const KAARTEN_ALMOST_FULL = 10;

/** bij zoveel vrije plaatsen of minder: de uitleg over de wachtlijst tonen */
const KAARTEN_WACHTLIJST_HINT = 2;

/** tijdstip van de API (ISO 8601, UTC) in de Nederlandse tijd */
function kaarten_date($iso)
{
  $date = new DateTimeImmutable((string) $iso);
  return $date->setTimezone(new DateTimeZone(KAARTEN_TIMEZONE));
}

/** dagen en maanden in het Nederlands; zonder intl, dat op hosting niet altijd Nederlands kent */
const KAARTEN_WEEKDAYS = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'];
const KAARTEN_WEEKDAYS_SHORT = ['zo', 'ma', 'di', 'wo', 'do', 'vr', 'za'];
const KAARTEN_MONTHS = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
const KAARTEN_MONTHS_SHORT = ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'];

/** "zaterdag 14 maart 2099" */
function kaarten_format_full_date(DateTimeInterface $date)
{
  return sprintf('%s %d %s %d', kaarten_weekday($date), $date->format('j'), kaarten_month($date), $date->format('Y'));
}

/** "zaterdag", of kort "za" */
function kaarten_weekday(DateTimeInterface $date, $short = false)
{
  $names = $short ? KAARTEN_WEEKDAYS_SHORT : KAARTEN_WEEKDAYS;
  return $names[(int) $date->format('w')];
}

/** "maart", of kort "mrt" */
function kaarten_month(DateTimeInterface $date, $short = false)
{
  $names = $short ? KAARTEN_MONTHS_SHORT : KAARTEN_MONTHS;
  return $names[(int) $date->format('n') - 1];
}

/** € 7,50 */
function kaarten_format_money($amount)
{
  return '€ ' . number_format((float) $amount, 2, ',', '.');
}

/** de uitvoeringen van vandaag en later, op volgorde van aanvang */
function kaarten_upcoming_uitvoeringen($voorstelling, DateTimeInterface $now)
{
  $today = (new DateTimeImmutable('@' . $now->getTimestamp()))
    ->setTimezone(new DateTimeZone(KAARTEN_TIMEZONE))
    ->setTime(0, 0);
  $uitvoeringen = array_values(array_filter(
    isset($voorstelling->uitvoeringen) ? (array) $voorstelling->uitvoeringen : [],
    function ($uitvoering) use ($today) {
      return kaarten_date($uitvoering->aanvang) >= $today;
    }
  ));
  usort($uitvoeringen, function ($first, $second) {
    return strcmp($first->aanvang, $second->aanvang);
  });
  return $uitvoeringen;
}

/** te reserveren: de voorstelling is nog niet begonnen (zoals de kaartsite) */
function kaarten_is_verkoopbaar($uitvoering, DateTimeInterface $now)
{
  return kaarten_date($uitvoering->aanvang) > $now;
}

/** de prijzen voor bezoekers (zonder die voor spelers e.d.) */
function kaarten_public_prijzen($voorstelling)
{
  return array_values(array_filter(
    isset($voorstelling->prijzen) ? (array) $voorstelling->prijzen : [],
    function ($prijs) {
      return empty($prijs->role);
    }
  ));
}

/**
 * De beschikbaarheid in woorden, zoals de kaartsite (UitvoeringStatus.vue):
 * "40 vrije plaatsen", "Uitverkocht, wachtlijst: 3, te koop: 1".
 */
function kaarten_status_text($uitvoering, $verkoopbaar)
{
  $vrij = (int) $uitvoering->vrije_plaatsen;
  $wachtlijst = (int) $uitvoering->wachtlijst;
  $te_koop = (int) $uitvoering->te_koop;

  $parts = [$vrij ? sprintf('%d vrije plaats%s', $vrij, $vrij === 1 ? '' : 'en') : 'Uitverkocht'];
  if (!$vrij || $wachtlijst) {
    $parts[] = 'wachtlijst: ' . $wachtlijst;
  }
  if ($te_koop) {
    $parts[] = 'te koop: ' . $te_koop;
  }
  $text = implode(', ', $parts);
  return $verkoopbaar ? $text : $text . ' (gesloten)';
}

/** "few" (bijna vol), "full" (uitverkocht) of "" voor de vormgeving */
function kaarten_availability($uitvoering)
{
  $vrij = (int) $uitvoering->vrije_plaatsen;
  if (!$vrij) {
    return 'full';
  }
  return $vrij <= KAARTEN_ALMOST_FULL ? 'few' : '';
}

/** "a", "a en b", "a, b en c" */
function kaarten_join_dutch(array $items)
{
  if (count($items) < 2) {
    return implode('', $items);
  }
  $last = array_pop($items);
  return implode(', ', $items) . ' en ' . $last;
}

/**
 * De speeldagen in het kort, zoals de kaartsite (formatDateList.ts):
 * "zaterdag 14 maart 2099", of "14, 15 en 21 maart 2099, 1 april 2099"
 */
function kaarten_format_date_list(array $uitvoeringen)
{
  $days = [];
  foreach ($uitvoeringen as $uitvoering) {
    $date = kaarten_date($uitvoering->aanvang);
    $days[$date->format('Y-m-d')] = $date;
  }
  ksort($days);
  if (!$days) {
    return '';
  }
  if (count($days) === 1) {
    return kaarten_format_full_date(reset($days));
  }

  $months = [];
  foreach ($days as $date) {
    $months[$date->format('Y-m')][] = $date;
  }
  $keys = array_keys($months);
  $groups = [];
  foreach ($keys as $index => $month) {
    $dates = $months[$month];
    $next = isset($keys[$index + 1]) ? $keys[$index + 1] : null;
    $last_of_year = $next === null || substr($next, 0, 4) !== substr($month, 0, 4);
    $numbers = array_map(function ($date) {
      return $date->format('j');
    }, $dates);
    $month_name = kaarten_month($dates[0]) . ($last_of_year ? ' ' . $dates[0]->format('Y') : '');
    $groups[] = kaarten_join_dutch($numbers) . ' ' . $month_name;
  }
  return implode(', ', $groups);
}
