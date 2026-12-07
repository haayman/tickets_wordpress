<?php
/**
 * PHPUnit met de testsuite van WordPress (wp-env zet WP_TESTS_DIR): een echte
 * WordPress met een eigen testdatabase. De plugin wordt geladen voordat
 * WordPress start; de nep-kaartsites (tests/fixtures/router.php) laadt de
 * mu-plugin van de testomgeving (tests/e2e/mu-plugin/kaarten-e2e.php).
 */

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$tests_dir = getenv('WP_TESTS_DIR') ?: '/wordpress-phpunit';
require_once $tests_dir . '/includes/functions.php';

tests_add_filter('muplugins_loaded', function () {
  require dirname(__DIR__, 2) . '/kaarten.php';
});

require $tests_dir . '/includes/bootstrap.php';
