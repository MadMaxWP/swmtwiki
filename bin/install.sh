#!/usr/bin/env bash
# Update git clones, composer libraries, and database.
#
# SPDX-License-Identifier: GPL-2.0-or-later
set -euxo pipefail

WIKI_DIR=$HOME/public_html/w
DB_USER=$(grep user $HOME/replica.my.cnf | awk '{print $3}')
DB_PASS=$(grep password $HOME/replica.my.cnf | awk '{print $3}')
TOOL=$(whoami | cut -d. -f2)

if [[ -d $WIKI_DIR ]]; then
    echo "ERROR: $WIKI_DIR exists." 1>&2
    echo "ERROR: cowardly refusing to continue." 1>&2
    exit 1
fi

mkdir -p $WIKI_DIR
cd $WIKI_DIR

git clone https://gerrit.wikimedia.org/r/mediawiki/core .

cd $WIKI_DIR/skins
git clone https://gerrit.wikimedia.org/r/mediawiki/skins/Vector

cd $WIKI_DIR/extensions
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/CodeEditor
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/CodeMirror
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/Gadgets
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/Interwiki
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/ParserFunctions
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/PluggableAuth
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/QuickInstantCommons
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/Scribunto
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/SyntaxHighlight_GeSHi
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/TemplateData
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/TemplateStyles
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/WSOAuth
git clone https://gerrit.wikimedia.org/r/mediawiki/extensions/WikiEditor

cd $WIKI_DIR
cp composer.local.json-sample composer.local.json
composer update --no-interaction --no-dev --optimize-autoloader

php maintenance/run.php install \
    --dbname="${DB_USER}__mediawiki" \
    --dbserver="tools.db.svc.wikimedia.cloud" \
    --dbuser="${DB_USER}" \
    --dbpass="${DB_PASS}" \
    --server="https://${TOOL}.toolforge.org" \
    --scriptpath="/w" \
    --pass="${DB_PASS}" \
    "${TOOL}" \
    "Admin"
