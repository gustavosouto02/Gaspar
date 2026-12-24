#!/usr/bin/env bash
set -euo pipefail
commits=$(bash .github/scripts/commits.sh)
[[ -n "$commits" ]]
mkdir prepared
work=$(mktemp -d)
cleanup_build() {
    if [[ -f "$work/src/.git" ]]; then
        git worktree remove --force "$work/src"
    fi
    rmdir "$work"
}
trap cleanup_build EXIT

updater=(bin/release.php bin/prepare.php bin/verify-update.php bootstrap/access.php
         bootstrap/{hosting,host-entry,host-setup,host-view,browser-progress,browser-work}.php
         entrada-cpanel/{index.php,.htaccess}
         app/Updates/{Release,Repository,UpdateManager,DatabaseCopy,LocalData,HostedDatabase}.php
         app/Updates/{BrowserDiagnostics,BrowserInstallation,BrowserUninstall,BrowserUpdate,CodeArchive}.php
         app/Console/Commands/UpdateGaspar.php app/Filament/Pages/Updates.php config/updates.php)
while read -r sha; do
    echo "::group::Testes e pacote $sha"
    git worktree add --detach "$work/src" "$sha"
    missing=()
    for file in "${updater[@]}"; do
        [[ -f "$work/src/$file" ]] || missing+=("$file")
    done
    if (( ${#missing[@]} )); then
        # Só admite ausência total no PR se a base também estiver sem o atualizador.
        if [[ "$GITHUB_EVENT_NAME" != pull_request || ${#missing[@]} != ${#updater[@]} ]]; then
            echo "::error::Atualizador ausente ou incompleto em $sha. Faltam ${missing[*]}" >&2
            exit 1
        fi
        original=$(git ls-tree --name-only "${BASE_SHA:?}" -- "${updater[@]}")
        if [[ -n "$original" ]]; then
            echo "::error::O PR removeu o atualizador." >&2
            exit 1
        fi
        echo "::warning::A main ainda não contém o atualizador. Repita o ensaio após integrar a develop e antes do merge."
        if [[ -n "${GITHUB_OUTPUT:-}" ]]; then
            echo 'tests_only=true' >> "$GITHUB_OUTPUT"
        fi
    fi
    (
        cd "$work/src"
        composer install --no-interaction --prefer-dist --no-progress
        php vendor/bin/phpunit --do-not-cache-result
        if (( ${#missing[@]} == 0 )); then
            node tests/Integration/browser-progress.mjs
            ./build.sh
            mv gaspar.zip "$OLDPWD/prepared/$sha.zip"
        fi
    )
    git worktree remove "$work/src"
    echo "::endgroup::"
done <<< "$commits"
