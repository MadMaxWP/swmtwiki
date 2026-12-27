#!/usr/bin/env bash
# starts the built wiki with an empty sqlite database, to see if the versions work together
#
# SPDX-License-Identifier: GPL-2.0-or-later
set -euo pipefail

cd "$(dirname "$0")/.."
wiki=$PWD/public/w
tmp=$(mktemp -d)
trap 'kill $(jobs -p) 2>/dev/null || true; rm -rf "$tmp"' EXIT

export MW_L10N_DIR=$tmp/l10n MW_SECRET_KEY=check MW_UPGRADE_KEY=check OAUTH_CLIENT_ID=check OAUTH_CLIENT_SECRET=check
cp -r "$wiki/cache/l10n" "$MW_L10N_DIR"
mv "$wiki/LocalSettings.php" "$tmp/real.php"
php "$wiki/maintenance/run.php" install --dbtype=sqlite --dbname=check --dbpath="$tmp" --pass=check-only-password \
    --server=http://localhost:8123 --scriptpath=/w --confpath="$tmp" check Check > "$tmp/install.log" || { cat "$tmp/install.log"; exit 1; }
mv "$tmp/real.php" "$wiki/LocalSettings.php"

cat > "$tmp/check.php" <<PHP
<?php
require '$wiki/LocalSettings.php';
\$wgDBtype = 'sqlite';
\$wgDBname = 'check';
\$wgSQLiteDataDir = '$tmp';
\$wgServer = 'http://localhost:8123';
\$wgSearchType = null;
\$wgPluggableAuth_EnableAutoLogin = false;
\$wgGroupPermissions['*']['read'] = true;
PHP
export MW_CONFIG_FILE=$tmp/check.php
php "$wiki/maintenance/run.php" update --quick > "$tmp/update.log" || { cat "$tmp/update.log"; exit 1; }
php -S localhost:8123 -t public > "$tmp/server.log" 2>&1 &
sleep 2
curl -fsS --noproxy '*' 'http://localhost:8123/w/api.php?action=query&meta=siteinfo&siprop=extensions&format=json' |
    php -r '
        $info = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
        $loaded = array_column($info["query"]["extensions"], "name");
        $missing = array_diff(["InputBox", "Thanks", "VisualEditor", "Linter", "DiscussionTools"], $loaded);
        if ($missing) {
            fwrite(STDERR, "Missing extensions: " . implode(", ", $missing) . PHP_EOL);
            exit(1);
        }
    '
for title in Main_Page Special:Version Special:RecentChanges Special:UserLogin; do
    curl -fsS --noproxy '*' -o /dev/null "http://localhost:8123/w/index.php?title=$title" || { tail -50 "$tmp/server.log"; exit 1; }
    echo "$title works"
done
