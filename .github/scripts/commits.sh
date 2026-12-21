#!/usr/bin/env bash
set -euo pipefail
# Um merge na main é uma versão. Os commits internos do PR não são publicados em separado.
[[ "$GITHUB_SHA" =~ ^[a-f0-9]{40}$ ]] || exit 1
if [[ "$GITHUB_EVENT_NAME" != push || "$BEFORE" == 0000000000000000000000000000000000000000 ]]; then
    echo "$GITHUB_SHA"
    exit 0
fi
[[ "$BEFORE" =~ ^[a-f0-9]{40}$ ]] && git merge-base --is-ancestor "$BEFORE" "$GITHUB_SHA" || {
    echo 'Histórico da main reescrito. Confira o commit antes de executar manualmente.' >&2
    exit 1
}
git rev-list --first-parent --reverse "$BEFORE..$GITHUB_SHA" | while read -r sha; do
    if git cat-file -e "$sha:.github/workflows/release.yml" 2>/dev/null; then
        echo "$sha"
    fi
done
