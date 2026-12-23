#!/usr/bin/env bash
# Testa o commit HEAD em MySQL efêmero sem TCP. Não usa o .env ou banco do checkout.
set -euo pipefail
cd "$(dirname "$0")/../.."
repo=$PWD
mysql=${GASPAR_MYSQL_BIN:?Informe o diretório absoluto de binários MySQL 8.4}
work=$(mktemp -d /tmp/gaspar-lab.XXXXXXXX)
cd "$work"
work=$(pwd -P)
export GASPAR_LAB=$work
unset DB_URL DB_SOCKET DB_DATABASE DB_CONNECTION DB_PASSWORD DB_HOST DB_USERNAME APP_KEY APP_ENV
export GASPAR_SIGNING_KEY=$work/test.secret
cleanup() {
    if [[ -n ${server:-} ]]; then
        kill "$server" 2>/dev/null || true
        wait "$server" || true
    fi
    cd "$repo"
    [[ "$work" == */gaspar-lab.???????? ]] && rm -rf -- "$work"
}
trap cleanup EXIT
args=(--no-defaults --basedir="$(dirname "$mysql")" --datadir="$work/db" --log-error="$work/mysql.log")
"$mysql/mysqld" "${args[@]}" --initialize-insecure
"$mysql/mysqld" "${args[@]}" --skip-networking --mysqlx=0 --socket="$work/mysql.sock" --pid-file="$work/mysql.pid" &
server=$!
for n in {1..60}; do
    if "$mysql/mysqladmin" --no-defaults -uroot --socket="$work/mysql.sock" ping 2>/dev/null; then break; fi
    sleep 1
done
test -S "$work/mysql.sock"
mkdir code client client/versions
git -C "$repo" archive HEAD | tar -xf - -C code
cd code
git -C "$repo" show HEAD:bin/release.php > bin/release.php
git -C "$repo" show HEAD:build.sh > build.sh
chmod +x build.sh
git init -q
release() {
    git add .
    git -c user.name=Test -c user.email=test@example.org commit -qm "$1"
    git tag "$1"
    ./build.sh "$@"
}
key=$(php bin/release.php keygen "$GASPAR_SIGNING_KEY")
release v1.0.0
cd "$work/client/versions"
unzip -q "$work/code/dist/v1.0.0/gaspar-v1.0.0.zip"
php gaspar/bin/prepare.php "$key"
cd gaspar
cp .env.example .env
printf '\nDB_SOCKET=%s/mysql.sock\nGASPAR_MYSQL_BIN=%s\n' "$work" "$mysql" >> .env
php artisan key:generate
php -d pdo_mysql.default_socket="$work/mysql.sock" "$repo/tests/Integration/install-update.php"
cd "$work/code"
migration=database/migrations/2099_01_01_000000_update_probe.php
cat > "$migration" <<'PHP'
<?php
return new class extends Illuminate\Database\Migrations\Migration {
    public function up(): void {
        Illuminate\Support\Facades\Schema::table('users', function ($table) {
            $table->string('test_column')->nullable();
        });
    }
};
PHP
release v1.1.0 dist/v1.0.0
sed "s/->string('test_column')->nullable()/->dropColumn('phone')/" "$migration" > probe.tmp
mv probe.tmp "$migration"
release v2.0.0 dist/v1.0.0
cd "$work/client"
update() {
    php current/artisan gaspar:update "$1" --local="$work/code/dist/$1" "${@:2}"
}
if update v2.0.0 --apply --breaking > failure.log 2>&1; then exit 1; fi
grep 'users: phone' failure.log
test "$(readlink current)" = "$work/client/versions/gaspar"
update v1.1.0 --dry-run --full
test "$(readlink current)" = "$work/client/versions/gaspar"
update v1.1.0 --apply
test "$(cat current/storage/app/public/prova.txt)" = preservado
cmp <(grep '^APP_KEY=' versions/gaspar/.env) <(grep '^APP_KEY=' current/.env)
schema=$(sed -n 's/^DB_DATABASE=//p' current/.env)
[[ "$schema" =~ ^gaspar_[a-f0-9]{16}$ ]]
"$mysql/mysql" --no-defaults --socket="$work/mysql.sock" -uroot "$schema" -e 'SELECT test_column, phone FROM users'
if update v1.1.0 --apply; then exit 1; fi
if php versions/gaspar/artisan --version; then exit 1; fi
echo 'OK — instalação, proteção de banco populado, bloqueio, ensaio, ativação, anexos e versão anterior.'

bash "$repo/tests/Integration/hosted-browser.sh"
