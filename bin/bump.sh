#!/usr/bin/env bash
# writes the newest commits of everything in versions.txt
#
# SPDX-License-Identifier: GPL-2.0-or-later
set -euo pipefail

cd "$(dirname "$0")/.."
new=$(mktemp)
while read -r dir repo _; do
    if [[ $dir == extensions/VisualEditor/lib/ve ]]; then
        # Follow the submodule pinned by the extension, not the library's master.
        ve=$(awk '$1 == "extensions/VisualEditor" { print $3 }' "$new")
        commit=$(curl -fsSL --retry 3 "https://api.github.com/repos/wikimedia/mediawiki-extensions-VisualEditor/contents/lib/ve?ref=${ve:?missing VisualEditor}" |
            php -r 'echo json_decode(stream_get_contents(STDIN), true)["sha"] ?? "";')
        [[ $commit =~ ^[a-f0-9]{40}$ ]] || exit 1
    else
        commit=$(git ls-remote "https://github.com/wikimedia/$repo" refs/heads/master | cut -f1)
    fi
    echo "$dir $repo ${commit:?no master in $repo}"
done < versions.txt > "$new"
cat "$new" > versions.txt
rm "$new"
git diff --stat versions.txt
