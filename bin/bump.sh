#!/usr/bin/env bash
# writes the newest commits of everything in versions.txt
#
# SPDX-License-Identifier: GPL-2.0-or-later
set -euo pipefail

cd "$(dirname "$0")/.."
new=$(mktemp)
while read -r dir repo _; do
    commit=$(git ls-remote "https://github.com/wikimedia/$repo" refs/heads/master | cut -f1)
    echo "$dir $repo ${commit:?no master in $repo}"
done < versions.txt > "$new"
cat "$new" > versions.txt
rm "$new"
git diff --stat versions.txt
