#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
project=$PWD
work=$(mktemp -d "${TMPDIR:-/tmp}/gaspar-build.XXXXXXXX")
trap 'rm -rf -- "$work"' EXIT
mkdir "$work/gaspar"
ref=HEAD
if (( $# )); then
    [[ $1 =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo 'Use ./build.sh vX.Y.Z [pastas de versões anteriores...]'; exit 1; }
    ref=$(git rev-parse --verify "refs/tags/$1^{commit}")
    [[ $ref == "$(git rev-parse HEAD)" ]] || { echo 'Confira o commit da tag antes de gerar a versão.'; exit 1; }
fi
git archive --format=tar "$ref" | tar -xf - -C "$work/gaspar"
(
    cd "$work/gaspar"
    unset GASPAR_SIGNING_KEY
    DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=file composer install --no-dev --optimize-autoloader --no-interaction
    composer check-platform-reqs --no-dev
    mkdir -p storage/framework/{sessions,views,cache/data} storage/app/{public,private} storage/logs bootstrap/cache
    [[ ! -e .env && ! -e storage/app/installed.txt ]]
)
if (( $# )); then
    php bin/release.php "$work/gaspar" "$ref" "$@"
else
    (cd "$work" && zip -qr gaspar.zip gaspar)
    mv "$work/gaspar.zip" "$project/gaspar.zip"
    echo 'gaspar.zip gerado para instalação simples, sem atualização assinada.'
fi
