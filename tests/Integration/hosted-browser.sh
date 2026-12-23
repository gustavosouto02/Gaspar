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
    CREATE TABLE lote_prova (id int PRIMARY KEY, texto varchar(40)) ENGINE=InnoDB;
    INSERT INTO lote_prova WITH RECURSIVE sequencia AS (SELECT 1 AS n UNION ALL SELECT n+1 FROM sequencia WHERE n<1000)
        SELECT n,CONCAT('Dado ',n) FROM sequencia;
    INSERT INTO lote_prova VALUES(1001,'Última linha');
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
    curl -fsS -c cookie -o page "$url/"
    token=$(sed -n 's/.*name="token" value="\([a-f0-9]*\)".*/\1/p' page)
    test -n "$token"
    result=$(curl -sS -b cookie -c cookie -o page -w '%{http_code}' \
        -d "email=admin@gaspar.com&backup=1&token=$token&password=$1&database=$2" "$url/")
    if [[ "$result" == 200 ]]; then
        sed -n 's/^let ticket = "\([a-f0-9]*\)".*/\1/p' page | tr -d '\n' > ticket
        test -s ticket
        activate "$3"
    else
        test "$result" = "$3"
    fi
}
run_php() {
    (cd "$host" && "${php[@]}" "$repo/tests/Integration/hosted-browser.php" "$@")
}
step() {
    curl -sS -o page -w '%{http_code}' --data-urlencode ticket@ticket "$url/gaspar-etapa"
}
activate() {
    local result i paused=0
    for i in {1..150}; do
        result=$(step)
        if [[ "$result" != 200 ]] || grep -q '"done":true' page; then
            if [[ "$result" != "$1" ]]; then
                head -c 350 page
                tail -10 "$work/web.log" | cut -c1-180
                exit 1
            fi
            if [[ "$result" == 200 ]]; then test "$paused" = 1; fi
            return
        fi
        grep -q '"done":false' page
        if grep -q 'Salvando os anexos' page; then
            test "$(curl -sS -o /dev/null -w '%{http_code}' "$url/admin/login")" = 503
            test "$(curl -sS -o /dev/null -w '%{http_code}' -d 'ticket=invalido' "$url/gaspar-etapa")" = 403
            curl -fsS -o /dev/null "$url/gaspar-progresso"
            paused=1
        fi
    done
    exit 1
}
prepare v1.0.0
confirm senha_errada '' 422
test ! -e "$host/.gaspar/active"
confirm Teste123 '' 200
grep -q '"done":true' page
test "$(cat "$host/.gaspar/active")" = initial
"${db[@]}" restaurado < "$(find "$host/.gaspar/operations" -name backup.sql)"
run_php restore
# Abandono durante a manutenção libera o site e impede usar a autorização antiga.
run_php v1.1.0 teste_ok
for i in {1..60}; do
    test "$(step)" = 200
    if grep -q 'Salvando os anexos' page; then break; fi
done
grep -q 'Salvando os anexos' page
php -r '$path=$argv[1]; $job=json_decode(file_get_contents($path),true); $job["until"]=time()-1; file_put_contents($path,json_encode($job));' "$host/.gaspar/work.json"
test "$(step)" = 403
test "$(cat "$host/.gaspar/active")" = initial
curl -fsS -o page "$url/admin/login"
run_php v2.0.0 teste_falha
activate 422
grep -q 'users: phone' page
test "$(cat "$host/.gaspar/active")" = initial
activate 403
run_php v1.1.0 teste_ok
activate 200
grep -q '"done":true' page
activate 403
curl -fsS -o page "$url/admin/login"
test "$(curl -fsS "$url/storage/prova.txt")" = preservado
test "$(curl -sS --path-as-is -o page -w '%{http_code}' "$url/storage/../.env")" = 404
active="$host/.gaspar/versions/$(cat "$host/.gaspar/active")"
test "$(cat "$host/.gaspar/operations/$(cat "$host/.gaspar/active")/previous")" = initial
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
grep -q 'banco auxiliar' page
test ! -e "$host/.gaspar/active"
confirm Teste123 teste_inicio 200
grep -q '^DB_DATABASE=teste_inicio$' "$host/.env"
test "$(curl -fsS "$url/storage/prova.txt")" = preservado
echo 'OK — adoção pelo cPanel, banco vazio, restauração do SQL, bloqueio, senha, ativação e anexos sem shell.'
