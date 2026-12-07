#!/usr/bin/env bash
# Maakt dist/kaarten-<versie>.zip om in WordPress te installeren (Plugins →
# Nieuwe plugin → Plugin uploaden). In de zip staat de map kaarten/ met alleen
# de plugin (zie .gitattributes). Alleen wat gecommit is: git archive van HEAD.
set -euo pipefail
cd "$(dirname "$0")/.."

if [ -n "$(git status --porcelain -- kaarten.php index.php includes assets README.md)" ]; then
  echo "Let op: niet-gecommitte wijzigingen in de plugin; de zip bevat HEAD." >&2
fi

version=$(sed -n "s/^define('KAARTEN_VERSION', *'\([^']*\)');/\1/p" kaarten.php)
header=$(sed -n 's/^ \* Version: *\(.*\)$/\1/p' kaarten.php)
if [ -z "$version" ] || [ "$version" != "$header" ]; then
  echo "KAARTEN_VERSION ($version) en Version: in de kop ($header) van kaarten.php moeten gelijk zijn" >&2
  exit 1
fi
# in CI: de tag (v2.0.0) moet bij de versie passen
if [ -n "${RELEASE_TAG:-}" ] && [ "$RELEASE_TAG" != "v$version" ]; then
  echo "Tag $RELEASE_TAG past niet bij versie $version in kaarten.php" >&2
  exit 1
fi

mkdir -p dist
zip="dist/kaarten-$version.zip"
git archive --format=zip --prefix=kaarten/ -o "$zip" HEAD
echo "$zip"
