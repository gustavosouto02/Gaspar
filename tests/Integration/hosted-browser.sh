#!/usr/bin/env bash
# Executado somente em updates-mysql.sh, após o teste da instalação via CLI.
set -euo pipefail
repo=$(cd "$(dirname "$0")/../.." && pwd)
work=${GASPAR_LAB:?}
[[ "$work" == */gaspar-lab.???????? && -S "$work/mysql.sock" ]]
unset GASPAR_SIGNING_KEY
cd "$work"
db=("$GASPAR_MYSQL_BIN/mysql" --no-defaults -uroot --socket="$work/mysql.sock")
password=$(php -r 'echo password_hash("Teste123", PASSWORD_BCRYPT);')
"${db[@]}" gaspar_lab -e "UPDATE users SET password='$password', must_change_password=0, is_active=1;
    CREATE DATABASE restaurado; CREATE DATABASE teste_falha; CREATE DATABASE teste_ok; CREATE DATABASE teste_inicio;"
php=(php -d disable_functions=symlink,proc_open,exec,passthru,shell_exec,system)
host="$work/gaspar-novo/gaspar"
prepare() {
    unzip -q "$work/code/dist/$1/gaspar-$1.zip" -d "$work/gaspar-novo"
    sed -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' -e 's/^APP_ENV=.*/APP_ENV=production/' "$work/client/versions/gaspar/.env" > "$host/.env"
    cp -R "$work/client/versions/gaspar/storage/app/." "$host/storage/app/"
    cp -R "$host/entrada-cpanel" "$work/public_html"
    address=$(php -r '$s=stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s,false);')
    url="http://$address"
    "${php[@]}" -S "$address" -t "$work/public_html" "$work/public_html/index.php" >>"$work/web.log" 2>&1 &
    web=$!
    curl -fsS --retry 3 --retry-connrefused -c cookie -o page "$url/" 2>>"$work/web.log"
    grep -q 'Preparar o Gaspar existente' page
}
stop_web() {
    kill "$web" || true
    wait "$web" || true
    web=''
}
trap 'if [[ -n ${web:-} ]]; then stop_web; fi' EXIT
confirm() {
    token=$(sed -n 's/.*name="token" value="\([a-f0-9]*\)".*/\1/p' page)
    test -n "$token"
    test "$(curl -sS -b cookie -c cookie -o page -w '%{http_code}' \
        -d "email=admin@gaspar.com&backup=1&token=$token&password=$1&database=$2" "$url/")" = "$3"
}
run_php() {
    (cd "$host" && "${php[@]}" "$repo/tests/Integration/hosted-browser.php" "$@")
}
activate() {
    test "$(curl -sS -o page -w '%{http_code}' --data-urlencode ticket@ticket "$url/gaspar-ativar")" = "$1"
}
prepare v1.0.0
confirm senha_errada '' 422
test ! -e "$host/.gaspar/active"
confirm Teste123 '' 200
grep -q 'Versão ativada' page
test "$(cat "$host/.gaspar/active")" = initial
"${db[@]}" restaurado < "$(find "$host/.gaspar/operations" -name backup.sql)"
run_php restore
run_php v2.0.0 teste_falha
activate 422
grep -q 'users: phone' page
test "$(cat "$host/.gaspar/active")" = initial
activate 403
run_php v1.1.0 teste_ok
activate 200
grep -q 'Versão ativada' page
activate 403
curl -fsS -o page "$url/admin/login"
test "$(curl -fsS "$url/storage/prova.txt")" = preservado
test "$(curl -sS --path-as-is -o page -w '%{http_code}' "$url/storage/../.env")" = 404
active="$host/.gaspar/versions/$(cat "$host/.gaspar/active")"
grep -q '^DB_DATABASE=teste_ok$' "$active/.env"
grep -q '^DB_DATABASE=gaspar_lab$' "$host/.env"
cmp <(grep '^APP_KEY=' "$host/.env") <(grep '^APP_KEY=' "$active/.env")
"${db[@]}" teste_ok -e 'SELECT test_column, phone FROM users'
stop_web
mv gaspar-novo anterior
mv public_html entrada-anterior
prepare v1.1.0
grep -q 'name="database"' page
confirm Teste123 gaspar_lab 422
confirm Teste123 restaurado 422
grep -q 'já contém dados' page
test ! -e "$host/.gaspar/active"
confirm Teste123 teste_inicio 200
grep -q '^DB_DATABASE=teste_inicio$' "$host/.env"
test "$(curl -fsS "$url/storage/prova.txt")" = preservado
echo 'OK — adoção pelo cPanel, banco vazio, restauração do SQL, bloqueio, senha, ativação e anexos sem shell.'
