<?php
/**
 * De shortcode [kaarten domain=… id=…] als html.
 *
 * Het overzicht staat in een Shadow DOM (<kaarten-overzicht> met een
 * <template shadowrootmode="open">, "declarative Shadow DOM"): de css van het
 * WordPress-thema komt er niet in en die van de plugin niet uit. Alles wordt
 * server-side gerenderd; er is geen JavaScript nodig.
 *
 * Alleen eigenschappen die overerven (lettertype, tekstkleur van de pagina)
 * en CSS custom properties gaan door de grens heen. De kleuren zijn in te
 * stellen met --kaarten-* op het element; standaard die van de kaartsite.
 *
 * Alles wat van de API komt, wordt ge-escaped: de kaartsite is een andere
 * server, en wat beheerders daar typen hoort niet als html op deze site.
 */

if (!defined('ABSPATH')) {
  exit;
}

/** de kleuren die de pagina mag instellen (--kaarten-<naam>) en hun bron in theme.json */
const KAARTEN_COLOR_PROPERTIES = [
  'surface' => 'surface',
  'text' => 'on-surface',
  'heading' => 'heading',
  'muted' => 'muted',
  'border' => 'border',
  'primary' => 'primary',
  'button' => 'button',
  'on-button' => 'on-button',
  'warning' => 'warning',
  'error' => 'error',
];

/** standaardkleuren zonder thema, licht en donker (contrast minimaal 4,5:1 op surface) */
const KAARTEN_DEFAULT_COLORS = [
  'light' => [
    'surface' => '#ffffff',
    'text' => '#222222',
    'heading' => '#111111',
    'muted' => '#595959',
    'border' => '#d9d9d9',
    'primary' => '#2c4069',
    'button' => '#2c4069',
    'on-button' => '#ffffff',
    'warning' => '#8a4b00',
    'error' => '#b3261e',
  ],
  'dark' => [
    'surface' => '#2b2b2b',
    'text' => '#e0e0e0',
    'heading' => '#f2f2f2',
    'muted' => '#b0b0b0',
    'border' => '#444444',
    'primary' => '#9ab4ff',
    'button' => '#9ab4ff',
    'on-button' => '#111111',
    'warning' => '#ffc266',
    'error' => '#ff8a80',
  ],
];

/** tags die in locatie en opmerkingen mogen (de kaartsite gebruikt een rich-text-editor) */
const KAARTEN_ALLOWED_HTML = [
  'h3' => [],
  'p' => [],
  'br' => [],
  'strong' => [],
  'b' => [],
  'em' => [],
  'i' => [],
  'u' => [],
  'ul' => [],
  'ol' => [],
  'li' => [],
  'a' => ['href' => true],
];

/**
 * De shortcode. Opties:
 * - domain  de kaartsite, bv. https://kaarten.example.nl (verplicht)
 * - id      alleen deze voorstelling; anders alle actieve
 * - poster  met de poster ([kaarten domain=… poster]). Standaard
 *           zonder: de plugin staat meestal op een pagina die al afbeeldingen heeft.
 */
function kaarten_shortcode($atts)
{
  $args = shortcode_atts(['domain' => '', 'id' => ''], $atts, 'kaarten');
  $base_url = kaarten_base_url($args['domain']);
  if (!$base_url) {
    // alleen voor wie de pagina kan bewerken; bezoekers zien niets
    return current_user_can('edit_posts')
      ? '<p><strong>Kaarten:</strong> geef in de shortcode een domein op, bv. [kaarten domain=https://kaarten.example.nl]</p>'
      : '';
  }

  $with_poster = kaarten_has_flag($atts, 'poster');
  $id = absint($args['id']);
  $content = kaarten_render_content($base_url, $id, $with_poster);
  kaarten_enqueue_live_script();
  return kaarten_render_host($content, kaarten_get_theme($base_url), kaarten_live_attributes($base_url, $id, $with_poster));
}

/**
 * De inhoud van het overzicht (zonder het element eromheen); ook voor het
 * live bijwerken (includes/live.php). $max_age: zie kaarten_fetch_json.
 */
function kaarten_render_content($base_url, $id, $with_poster, $max_age = null)
{
  $now = new DateTimeImmutable('now');
  if ($id) {
    // de pagina gaat al over deze voorstelling: geen titel
    $voorstelling = kaarten_get_voorstelling($base_url, $id, $max_age);
    if (!$voorstelling) {
      return kaarten_render_unavailable($base_url);
    }
    // de API geeft met een id ook niet-actieve voorstellingen: die zijn niet te bestellen
    if (isset($voorstelling->active) && !$voorstelling->active) {
      return kaarten_render_message('Voor deze voorstelling zijn op dit moment geen kaarten te koop.');
    }
    return kaarten_render_voorstelling($voorstelling, $base_url, $now, false, $with_poster);
  }
  $voorstellingen = kaarten_get_voorstellingen($base_url, $max_age);
  if ($voorstellingen === null) {
    return kaarten_render_unavailable($base_url);
  }
  if (!$voorstellingen) {
    return kaarten_render_message('Er zijn op dit moment geen voorstellingen.');
  }
  if (count($voorstellingen) === 1) {
    return kaarten_render_voorstelling($voorstellingen[0], $base_url, $now, true, $with_poster);
  }
  return kaarten_render_list($voorstellingen, $base_url, $now, $with_poster);
}

/** het element met de Shadow DOM, de css en de kleuren; $attributes: naam => waarde */
function kaarten_render_host($content, array $theme, array $attributes = [])
{
  $css = file_get_contents(KAARTEN_PLUGIN_DIR . 'assets/kaarten.css');
  $html_attributes = '';
  foreach ($attributes as $name => $value) {
    $html_attributes .= ' ' . $name . '="' . esc_attr($value) . '"';
  }
  return '<kaarten-overzicht class="kaarten-overzicht"' . $html_attributes . '>'
    . '<template shadowrootmode="open">'
    . '<style>' . kaarten_color_css($theme) . $css . '</style>'
    . '<div class="kaarten" part="kaarten">' . $content . '</div>'
    . '</template>'
    . '</kaarten-overzicht>';
}

/**
 * :host { --_primary: var(--kaarten-primary, #F47E2C); … }: de kleuren van de
 * kaartsite als standaard, de pagina kan ze met --kaarten-* overschrijven.
 */
function kaarten_color_css(array $theme)
{
  $defaults = KAARTEN_DEFAULT_COLORS[$theme['dark'] ? 'dark' : 'light'];
  $declarations = [];
  foreach (KAARTEN_COLOR_PROPERTIES as $name => $source) {
    $color = isset($theme['colors'][$source]) ? kaarten_sanitize_color($theme['colors'][$source]) : null;
    $declarations[] = sprintf('--_%1$s: var(--kaarten-%1$s, %2$s);', $name, $color ?: $defaults[$name]);
  }
  return ':host{' . implode('', $declarations) . '}';
}

/** alleen #rgb(a), #rrggbb(aa), rgb()/rgba()/hsl()/hsla(): niets dat uit de css kan breken */
function kaarten_sanitize_color($color)
{
  $color = trim((string) $color);
  if (preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $color)) {
    return $color;
  }
  if (preg_match('/^(?:rgb|hsl)a?\(\s*[\d.,%\s\/]+\)$/i', $color)) {
    return $color;
  }
  return null;
}

/** een kale optie zonder waarde, zoals poster in [kaarten domain=… poster] */
function kaarten_has_flag($atts, $name)
{
  if (!is_array($atts)) {
    return false;
  }
  foreach ($atts as $key => $value) {
    if (is_int($key) && strtolower(trim((string) $value)) === $name) {
      return true;
    }
  }
  return false;
}

function kaarten_render_message($text)
{
  return '<p class="kaarten__message">' . esc_html($text) . '</p>';
}

/** de kaartsite is niet bereikbaar of gaf een fout: verwijs ernaar */
function kaarten_render_unavailable($base_url)
{
  return sprintf(
    '<p class="kaarten__message">Het kaartenoverzicht is nu niet beschikbaar. Je kunt je kaarten bestellen op <a href="%s">%s</a>.</p>',
    esc_url($base_url),
    esc_html(wp_parse_url($base_url, PHP_URL_HOST))
  );
}

/**
 * Tekst uit de rich-text-editor, zonder tags die niet mogen. De editor maakt
 * koppen als h3; staat er geen titel (h2) boven, dan wordt het een h2, zodat er
 * voor schermlezers geen niveau wordt overgeslagen.
 */
function kaarten_render_rich_text($html, $with_title = true)
{
  $html = wp_kses($html, KAARTEN_ALLOWED_HTML);
  return $with_title ? $html : preg_replace('#<(/?)h3\b#i', '<$1h2', $html);
}

function kaarten_voorstelling_url($base_url, $voorstelling)
{
  return $base_url . '/voorstelling/' . absint($voorstelling->id);
}

/** de poster (of de thumbnail), alleen als het een http(s)-adres is */
function kaarten_poster_url($voorstelling)
{
  foreach (['poster', 'thumbnail'] as $field) {
    if (!empty($voorstelling->$field)) {
      $url = esc_url($voorstelling->$field, ['http', 'https']);
      if ($url) {
        return $url;
      }
    }
  }
  return '';
}

/**
 * Een kaart per voorstelling. Zonder poster staan de speeldata meteen in beeld;
 * met poster (meer ruimte nodig) klappen ze uit, met daarboven een korte
 * opsomming van de data.
 */
function kaarten_render_list(array $voorstellingen, $base_url, DateTimeInterface $now, $with_poster)
{
  ob_start(); ?>
<div class="kaarten__grid">
  <?php foreach ($voorstellingen as $voorstelling) {
      $uitvoeringen = kaarten_upcoming_uitvoeringen($voorstelling, $now);
      $poster = $with_poster ? kaarten_poster_url($voorstelling) : '';
      ?>
  <article class="kaarten__card" data-voorstelling="<?php echo absint($voorstelling->id); ?>">
    <?php if ($with_poster) { ?>
    <div class="kaarten__poster">
      <?php if ($poster) { ?>
      <img src="<?php echo $poster; ?>" alt="<?php echo esc_attr('poster ' . $voorstelling->title); ?>" loading="lazy">
      <?php } ?>
    </div>
    <?php } ?>
    <div class="kaarten__body">
      <h2 class="kaarten__title"><?php echo esc_html($voorstelling->title); ?></h2>
      <?php if ($uitvoeringen && $with_poster) { ?>
      <p class="kaarten__meta"><?php echo esc_html(kaarten_format_date_list($uitvoeringen)); ?></p>
      <?php } ?>
      <?php if (!empty($voorstelling->locatie)) { ?>
      <div class="kaarten__meta"><?php echo kaarten_render_rich_text($voorstelling->locatie); ?></div>
      <?php } ?>
      <?php if ($uitvoeringen && $with_poster) { ?>
      <details class="kaarten__details">
        <summary>Speeldata en beschikbaarheid</summary>
        <?php echo kaarten_render_uitvoeringen($voorstelling, $uitvoeringen, $base_url, $now); ?>
      </details>
      <?php } elseif ($uitvoeringen) { ?>
      <div class="kaarten__details">
        <?php echo kaarten_render_uitvoeringen($voorstelling, $uitvoeringen, $base_url, $now); ?>
      </div>
      <?php } ?>
      <div class="kaarten__footer">
        <a class="kaarten__button" href="<?php echo esc_url(kaarten_voorstelling_url($base_url, $voorstelling)); ?>"
          aria-label="<?php echo esc_attr('Kaarten bestellen voor ' . $voorstelling->title); ?>">Kaarten bestellen</a>
      </div>
    </div>
  </article>
  <?php } ?>
</div>
<?php
  return ob_get_clean();
}

/**
 * Eén voorstelling: locatie, prijzen, opmerkingen en de speeldata.
 * $with_title: met titel (de pagina gaat niet over deze voorstelling).
 */
function kaarten_render_voorstelling($voorstelling, $base_url, DateTimeInterface $now, $with_title, $with_poster)
{
  $uitvoeringen = kaarten_upcoming_uitvoeringen($voorstelling, $now);
  $prijzen = kaarten_public_prijzen($voorstelling);
  $wachtlijst_hint = (bool) array_filter($uitvoeringen, function ($uitvoering) {
    return (int) $uitvoering->vrije_plaatsen <= KAARTEN_WACHTLIJST_HINT;
  });
  $poster = $with_poster ? kaarten_poster_url($voorstelling) : '';
  ob_start(); ?>
<div class="kaarten__voorstelling<?php echo $poster ? ' kaarten__voorstelling--poster' : ''; ?>" data-voorstelling="<?php echo absint($voorstelling->id); ?>">
  <?php if ($poster) { ?>
  <img class="kaarten__voorstelling-poster" src="<?php echo $poster; ?>" alt="<?php echo esc_attr('poster ' . $voorstelling->title); ?>" loading="lazy">
  <?php } ?>
  <div class="kaarten__voorstelling-info">
    <?php if ($with_title) { ?>
    <h2 class="kaarten__title"><?php echo esc_html($voorstelling->title); ?></h2>
    <?php } ?>
    <dl class="kaarten__facts">
      <?php if (!empty($voorstelling->locatie)) { ?>
      <div>
        <dt>Locatie</dt>
        <dd class="kaarten__rich"><?php echo kaarten_render_rich_text($voorstelling->locatie, $with_title); ?></dd>
      </div>
      <?php } ?>
      <?php if ($prijzen) { ?>
      <div>
        <dt><?php echo count($prijzen) > 1 ? 'Prijzen' : 'Prijs'; ?></dt>
        <dd>
          <ul class="kaarten__prijzen">
            <?php foreach ($prijzen as $prijs) { ?>
            <li><span><?php echo esc_html($prijs->description); ?></span> <span class="kaarten__bedrag"><?php echo esc_html(kaarten_format_money($prijs->prijs)); ?></span></li>
            <?php } ?>
          </ul>
        </dd>
      </div>
      <?php } ?>
      <?php if (!empty($voorstelling->opmerkingen)) { ?>
      <div>
        <dt>Opmerkingen</dt>
        <dd class="kaarten__rich"><?php echo kaarten_render_rich_text($voorstelling->opmerkingen, $with_title); ?></dd>
      </div>
      <?php } ?>
    </dl>
  </div>
</div>

<?php if ($uitvoeringen) { ?>
<?php echo kaarten_render_uitvoeringen($voorstelling, $uitvoeringen, $base_url, $now); ?>
<?php } else { ?>
<?php echo kaarten_render_message('Er zijn geen speeldata meer voor deze voorstelling.'); ?>
<?php } ?>

<?php if ($wachtlijst_hint) { ?>
<p class="kaarten__hint">
  Uitverkocht of bijna vol? Aarzel niet om een plaats op de wachtlijst te nemen.
  De ervaring leert dat er op het laatst nog veel plaatsen vrij kunnen komen.
</p>
<?php } ?>

<div class="kaarten__footer">
  <a class="kaarten__button" href="<?php echo esc_url(kaarten_voorstelling_url($base_url, $voorstelling)); ?>">Kaarten bestellen</a>
</div>
<?php
  return ob_get_clean();
}

/** de speeldata als tegels, zoals op de kaartsite; een tegel opent het bestellen voor die dag */
function kaarten_render_uitvoeringen($voorstelling, array $uitvoeringen, $base_url, DateTimeInterface $now)
{
  ob_start(); ?>
<ul class="kaarten__uitvoeringen">
  <?php foreach ($uitvoeringen as $uitvoering) {
      $aanvang = kaarten_date($uitvoering->aanvang);
      $deur_open = !empty($uitvoering->deur_open) ? kaarten_date($uitvoering->deur_open) : null;
      $verkoopbaar = kaarten_is_verkoopbaar($uitvoering, $now);
      $availability = kaarten_availability($uitvoering);
      $classes = 'kaarten__uitvoering' . ($availability ? ' kaarten__uitvoering--' . $availability : '') . ($verkoopbaar ? '' : ' kaarten__uitvoering--disabled');
      $tag = $verkoopbaar ? 'a' : 'div';
      $href = $verkoopbaar
        ? ' href="' . esc_url(kaarten_voorstelling_url($base_url, $voorstelling) . '?uitvoering_id=' . absint($uitvoering->id)) . '"'
        : '';
      ?>
  <li data-uitvoering="<?php echo absint($uitvoering->id); ?>">
    <<?php echo $tag . $href; ?> class="<?php echo esc_attr($classes); ?>">
      <span class="kaarten__date" aria-hidden="true">
        <span class="kaarten__weekday"><?php echo esc_html(kaarten_weekday($aanvang, true)); ?></span>
        <span class="kaarten__day"><?php echo esc_html($aanvang->format('j')); ?></span>
        <span class="kaarten__month"><?php echo esc_html(kaarten_month($aanvang, true)); ?></span>
      </span>
      <span class="kaarten__info">
        <span class="kaarten__when">
          <span class="kaarten__screenreader"><?php echo esc_html(kaarten_format_full_date($aanvang)); ?>,</span>
          <?php echo esc_html($aanvang->format('H:i')); ?> uur<?php if (!empty($uitvoering->extra_text)) { ?><span class="kaarten__extra"> · <?php echo esc_html($uitvoering->extra_text); ?></span><?php } ?>
        </span>
        <?php if ($deur_open) { ?>
        <span class="kaarten__door">zaal open <?php echo esc_html($deur_open->format('H:i')); ?> uur</span>
        <?php } ?>
        <span class="kaarten__status"><?php echo esc_html(kaarten_status_text($uitvoering, $verkoopbaar)); ?></span>
      </span>
    </<?php echo $tag; ?>>
  </li>
  <?php } ?>
</ul>
<?php
  return ob_get_clean();
}
