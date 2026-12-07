#!/bin/sh
# Een commando in de cli-container van de testomgeving (pnpm test:env), in de
# map van de plugin. Rechtstreeks met docker exec: `wp-env run` vraagt eerst
# bij api.wordpress.org de nieuwste WordPress-versie op, en dat faalt soms.
#   scripts/tests-cli.sh vendor/bin/phpunit
#   scripts/tests-cli.sh wp post list
# PHPUnit krijgt eigen tabellen (TABLE_PREFIX=wptests_): de testsuite van
# WordPress installeert zijn database opnieuw, en mag de site niet wissen.
set -e
container=$(docker ps --format '{{.Names}}' | grep -E '^wp-env-tickets_wordpress-tests-[0-9a-f]+-cli-1$' | head -n 1)
if [ -z "$container" ]; then
  echo "De testomgeving draait niet: pnpm test:env" >&2
  exit 1
fi
exec docker exec -e WORDPRESS_TABLE_PREFIX="${TABLE_PREFIX:-wp_}" -w /var/www/html/wp-content/plugins/tickets_wordpress "$container" "$@"
