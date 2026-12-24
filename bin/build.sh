#!/usr/bin/env bash
# puts mediawiki in public/w, runs while the image is built
#
# SPDX-License-Identifier: GPL-2.0-or-later
set -euo pipefail

cd "$(dirname "$0")/.."
wiki=$PWD/public/w
rm -rf "$wiki"

while read -r dir repo commit; do
    echo "$dir $commit"
    mkdir -p "$wiki/$dir"
    curl -fsSL --retry 5 --retry-all-errors "https://codeload.github.com/wikimedia/$repo/tar.gz/$commit" |
        tar -xz -C "$wiki/$dir" --strip-components=1
done < versions.txt

cp -r etc/images/. "$wiki/images/"
cp -r extensions/. "$wiki/extensions/"
cp etc/LocalSettings.php "$wiki/LocalSettings.php"
cp "$wiki/composer.local.json-sample" "$wiki/composer.local.json"
rm -rf "$wiki/tests" "$wiki/docs"
# public/.htaccess closes these
rm "$wiki"/{cache,includes,languages,maintenance}/.htaccess

# the buildpack sets these for the outer composer
unset COMPOSER COMPOSER_VENDOR_DIR COMPOSER_BIN_DIR
export COMPOSER_ALLOW_SUPERUSER=1
composer update --working-dir="$wiki" --no-dev --no-interaction --no-progress --optimize-autoloader

date -u +%Y%m%d%H%M%S > "$wiki/build-time"

# files in the image get this date, the messages are only used as long as it is the same
find "$wiki" -exec touch -h -d '1980-01-01 00:00:01 UTC' {} +
MW_L10N_DIR=$wiki/cache/l10n php "$wiki/maintenance/run.php" rebuildLocalisationCache --lang=en --force
