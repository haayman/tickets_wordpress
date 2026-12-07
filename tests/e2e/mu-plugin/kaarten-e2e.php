<?php
/**
 * Alleen in de testomgeving (wp-env): nep-kaartsites op *.test (zie
 * tests/fixtures/router.php), en op pagina's met ?agressief=1 css zoals een
 * slordig WordPress-thema die heeft, om te bewijzen dat het overzicht daar
 * niets van merkt. Met ?blokkleur=1 een eigen achtergrond voor het overzicht,
 * zoals een beheerder die in de Extra CSS van WordPress zet.
 */
require_once __DIR__ . '/kaarten-fixtures/router.php';

add_action('wp_head', function () {
  if (!isset($_GET['agressief'])) {
    return;
  }
  echo '<style id="agressief">
    * { font-family: "Comic Sans MS", cursive !important; letter-spacing: 3px !important; }
    div, p, li, ul, dl, dd, dt, span, article, a, h2 { margin: 40px !important; padding: 30px !important; border: 5px dotted lime !important; background: yellow !important; color: magenta !important; }
    a { text-decoration: line-through !important; }
    img { display: none !important; }
    .kaarten, .kaarten__card, .kaarten__uitvoering, .kaarten__button { display: none !important; }
  </style>';
});

add_action('wp_head', function () {
  if (!isset($_GET['blokkleur'])) {
    return;
  }
  echo '<style id="blokkleur">kaarten-overzicht { --kaarten-surface: #f3ead8; }</style>';
});
