#!/usr/bin/env bash
set -euo pipefail
mkdir prepared
commits=$(bash .github/scripts/commits.sh)
[[ -n "$commits" ]]
work=$(mktemp -d)
while read -r sha; do
    echo "::group::Testes e pacote $sha"
    git worktree add --detach "$work/src" "$sha"
    (
        cd "$work/src"
        composer install --no-interaction --prefer-dist --no-progress
        php vendor/bin/phpunit --do-not-cache-result
        ./build.sh
    )
    mv "$work/src/gaspar.zip" "prepared/$sha.zip"
    git worktree remove "$work/src"
    echo "::endgroup::"
done <<< "$commits"
rmdir "$work"
