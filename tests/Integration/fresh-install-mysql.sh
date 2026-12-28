#!/usr/bin/env bash
# Instalação nova pelo assistente, atualização pelo navegador e desinstalação total do commit HEAD.
# Usa MySQL efêmero, sem TCP, e um servidor PHP sem symlink, proc_open ou exec. Não toca no checkout.
set -euo pipefail
cd "$(dirname "$0")/../.."
repo=$PWD
mysql=${GASPAR_MYSQL_BIN:?Informe o diretório absoluto de binários MySQL}
work=$(mktemp -d /tmp/gaspar-lab.XXXXXXXX)
cd "$work"
work=$(pwd -P)
export GASPAR_LAB=$work
unset DB_URL DB_SOCKET DB_DATABASE DB_CONNECTION DB_PASSWORD DB_HOST DB_USERNAME APP_KEY APP_ENV
export GASPAR_SIGNING_KEY=$work/test.secret
cleanup() {
    status=$?
    if (( status )); then
        echo "FALHOU (código $status). Fim do log do servidor web:" >&2
        tail -15 "$work/web.log" 2>/dev/null | cut -c1-220 >&2 || true
    fi
    for pid in ${web:-} ${server:-}; do
        kill "$pid" 2>/dev/null || true
        wait "$pid" 2>/dev/null || true
    done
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
db=("$mysql/mysql" --no-defaults -uroot --socket="$work/mysql.sock")
"${db[@]}" -e 'CREATE DATABASE fresh_a; CREATE DATABASE fresh_b; CREATE DATABASE intocado;
    CREATE TABLE intocado.recado (id int PRIMARY KEY); INSERT INTO intocado.recado VALUES (1);'

# ── Duas versões assinadas: a segunda traz uma migration, que pede um banco novo ──
mkdir code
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
php bin/release.php keygen "$GASPAR_SIGNING_KEY" > /dev/null
release v1.0.0
cat > database/migrations/2099_01_01_000000_update_probe.php <<'PHP'
<?php
return new class extends Illuminate\Database\Migrations\Migration {
    public function up(): void {
        Illuminate\Support\Facades\Schema::table('users', function ($table) {
            $table->string('test_column')->nullable();
        });
    }
};
PHP
release v1.0.1 dist/v1.0.0
cd "$work"

# ── Como no cPanel: ZIP enviado e extraído numa pasta fora de public_html ──
mkdir -p conta/public_html
unzip -q code/dist/v1.0.0/gaspar-v1.0.0.zip -d conta/gaspar-novo
cp code/dist/v1.0.0/gaspar-v1.0.0.zip conta/gaspar-novo/
host=$work/conta/gaspar-novo/gaspar
test ! -e "$host/.env"
php=(php -d "pdo_mysql.default_socket=$work/mysql.sock" -d disable_functions=symlink,proc_open,exec,passthru,shell_exec,system)
address=$(php -r '$s=stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s,false);')
url="http://$address"
"${php[@]}" -S "$address" -t "$host/public" "$host/public/index.php" >> "$work/web.log" 2>&1 &
web=$!
run_php() {
    (cd "$host" && "${php[@]}" "$repo/tests/Integration/fresh-install.php" "$@")
}

# ── Abrir a URL leva ao assistente, não ao pedido de .env ──
curl -fsS --retry 3 --retry-connrefused -L -c cookie -o page "$url/" 2>> "$work/web.log"
grep -q 'name="db_host"' page
if grep -q 'Copie o .env' page; then exit 1; fi
token=$(sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' page | head -1)
test -n "$token"
test -f "$host/.gaspar/fresh"

# ── Instalar ──
install() {
    curl -sS -b cookie -c cookie -o page -w '%{http_code}' --data-urlencode "_token=$token" \
        -d db_host=localhost -d db_port=3306 -d "db_database=$1" -d db_username=root -d db_password= \
        -d mail_host= -d mail_encryption=auto "$url/instalar"
}
test "$(install fresh_a)" = 200
grep -q 'admin@gaspar.com' page
senha=$(sed -n 's/.*<span class="credential-value">\(.*\)<\/span>.*/\1/p' page | sed -n 3p)
test "${#senha}" = 24
run_php admin "$senha"
if run_php admin errada; then exit 1; fi

# ── A instalação nasce no estado de uma adoção, sem link de anexos ──
test "$(cat "$host/.gaspar/active")" = initial
test "$(cat "$host/.managed")" = browser
test "$(cat "$host/.managed-installed")" = installed
grep -qF 'Instala\u00e7\u00e3o nova' "$host/.gaspar/history.jsonl"
grep -qF '"to":"v1.0.0"' "$host/.gaspar/history.jsonl"
test ! -e "$host/.gaspar/fresh"
test ! -e "$host/public/storage"
grep -q '^APP_ENV=production$' "$host/.env"
grep -q '^APP_DEBUG=false$' "$host/.env"
grep -q '^DB_DATABASE=fresh_a$' "$host/.env"
test "$(curl -sS -o /dev/null -w '%{http_code}' "$url/admin/login")" = 200
test "$(curl -sS -o /dev/null -w '%{http_code}' "$url/instalar")" = 302
test "$(curl -sS -b cookie -o /dev/null -w '%{http_code}' --data-urlencode "_token=$token" -d db_host=localhost -d db_port=3306 -d db_database=fresh_b -d db_username=root "$url/instalar")" != 200
test -z "$("${db[@]}" -N -e "SHOW TABLES FROM fresh_b")"

# ── Atualização pelo navegador a partir da instalação nova ──
run_php update v1.0.1 fresh_b
for i in {1..300}; do
    code=$(curl -sS -o page -w '%{http_code}' --data-urlencode ticket@ticket "$url/gaspar-etapa")
    if [[ "$code" != 200 ]]; then head -c 400 page; tail -10 "$work/web.log" | cut -c1-200; exit 1; fi
    if grep -q '"done":true' page; then break; fi
done
grep -q '"done":true' page
slot=$(cat "$host/.gaspar/active")
[[ "$slot" =~ ^[a-f0-9]{16}$ ]]
test "$(cat "$host/.gaspar/operations/$slot/previous")" = initial
grep -q '^DB_DATABASE=fresh_b$' "$host/.gaspar/versions/$slot/.env"
grep -q '^DB_DATABASE=fresh_a$' "$host/.env"
test "$(curl -sS -o /dev/null -w '%{http_code}' "$url/admin/login")" = 200
"${db[@]}" fresh_b -e 'SELECT test_column FROM users' > /dev/null
test -n "$(find "$host/.gaspar/operations" -name backup.sql)"

# ── Desinstalação total ──
cp "$host/entrada-cpanel/index.php" "$host/entrada-cpanel/.htaccess" conta/public_html/
kill "$web"
wait "$web" 2>/dev/null || true
web=
run_php uninstall
grep -q 'Versões, backups e histórico de atualizações removidos' "$work/uninstall.html"
grep -q 'fresh_a' "$work/uninstall.html"
grep -q 'fresh_b' "$work/uninstall.html"
for n in {1..40}; do
    if [[ ! -e conta/gaspar-novo ]]; then break; fi
    sleep 0.5
done
test ! -e conta/gaspar-novo
test -d conta/public_html
test ! -e conta/public_html/index.php
test ! -e conta/public_html/.htaccess
bancos=$("${db[@]}" -N -e 'SHOW DATABASES')
if grep -qx -e fresh_a -e fresh_b <<< "$bancos"; then
    # Quando o usuário não pode apagar o banco, ele precisa ter ficado vazio.
    test -z "$("${db[@]}" -N -e 'SHOW TABLES FROM fresh_a')$("${db[@]}" -N -e 'SHOW TABLES FROM fresh_b')"
fi
test "$("${db[@]}" -N -e 'SELECT id FROM intocado.recado')" = 1
echo 'OK — URL leva ao assistente, instalação nasce versionada, atualiza pelo navegador e a desinstalação remove arquivos, versões, backups e bancos.'
