#!/usr/bin/env bash
# every process of the wiki starts with this: web, jobrunner, autopromote or a maintenance script
#
# SPDX-License-Identifier: GPL-2.0-or-later
set -euo pipefail

cd "$(dirname "$0")/.."

function mwmaint() {
    php public/w/maintenance/run.php "$@"
}

# the image can be read only, so the messages are in /tmp
mkdir -p /tmp/l10n
[ -e /tmp/l10n/en.l10n.php ] || cp public/w/cache/l10n/* /tmp/l10n/

case "${1:-web}" in
    web)
        # a new version can need new tables. when this fails the old version stays online
        mwmaint update --quick
        exec env WEB_CONCURRENCY=8 heroku-php-apache2 public/
        ;;
    jobrunner)
        # bash ignores the stop signal of a deploy without this and gets killed after 30 seconds (exit code 137)
        trap 'kill $(jobs -p) 2>/dev/null || true; exit 0' TERM INT
        while true; do
            mwmaint runJobs --type=enotifNotify & wait $!
            mwmaint runJobs --wait --maxjobs=20 & wait $!
            sleep 60 & wait $!
        done
        ;;
    autopromote)
        # renamed users first, so that they are found by their new name
        code=0
        mwmaint "$PWD/public/w/extensions/WikimediaAccounts/maintenance/SyncAccounts.php" || code=1
        mwmaint "$PWD/bin/autopromote.php" || code=1
        exit $code
        ;;
    *)
        mwmaint "$@"
        ;;
esac
