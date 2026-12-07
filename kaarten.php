<?php

/**
 * Plugin Name: Kaarten
 * Plugin URI: https://github.com/haayman/tickets_wordpress
 * Description: Overzicht van voorstellingen en speeldata van een kaartsite (theater-tickets), met de shortcode [kaarten domain=https://kaarten.example.nl id=26].
 * Version: 2.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Arjen Haayman
 **/

// niet rechtstreeks aanroepen
if (!defined('WPINC')) {
  die;
}

define('KAARTEN_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('KAARTEN_VERSION', '2.0.0');

require_once KAARTEN_PLUGIN_DIR . 'includes/api.php';
require_once KAARTEN_PLUGIN_DIR . 'includes/format.php';
require_once KAARTEN_PLUGIN_DIR . 'includes/render.php';
require_once KAARTEN_PLUGIN_DIR . 'includes/live.php';

add_shortcode('kaarten', 'kaarten_shortcode');
