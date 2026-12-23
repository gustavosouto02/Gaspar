<?php

namespace App\Updates;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

final class DatabaseCopy
{
    public function copy(string $database, string $backup): void
    {
        $config = DB::connection()->getConfig();
        $source = DB::connection()->getDatabaseName();
        Release::check($config['driver'] === 'mysql' && empty($config['url'])
            && $source === DB::scalar('SELECT DATABASE()') && preg_match('/^[a-zA-Z0-9_-]+$/D', $source)
            && preg_match('/^gaspar_[a-f0-9]{16}$/D', $database), 'Use MySQL dedicado e DB_DATABASE sem DB_URL.');
        $this->checkSource();
        $schema = DB::selectOne('SELECT DEFAULT_CHARACTER_SET_NAME AS charset, DEFAULT_COLLATION_NAME AS collation_name
            FROM information_schema.schemata WHERE schema_name = DATABASE()');
        $bytes = DB::scalar('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()');
        Release::check(disk_free_space(dirname($backup)) > 3 * $bytes + 100_000_000, 'Espaço insuficiente para o backup.');
        $args = ['--no-defaults', '--default-character-set=utf8mb4', '--user='.$config['username']];
        if ($config['unix_socket']) {
            $args[] = '--socket='.$config['unix_socket'];
        } else {
            $args[] = '--host='.$config['host'];
            $args[] = '--port='.$config['port'];
        }
        $bin = config('updates.mysql_bin');
        $prefix = $bin ? rtrim($bin, '/').'/' : '';
        // O cliente MySQL 8.0 ainda lê .mylogin.cnf com --no-defaults e não aceita --no-login-paths.
        // O arquivo de login é isolado para os dois clientes, inclusive no MySQL 8.4.
        $login = dirname($backup).'/.login-'.bin2hex(random_bytes(12));
        $env = ['MYSQL_PWD' => (string) $config['password'], 'MYSQL_TEST_LOGIN_FILE' => $login];
        $dump = new Process([$prefix.'mysqldump', ...$args, '--single-transaction', '--no-tablespaces',
            '--set-gtid-purged=OFF', '--skip-add-drop-table', '--skip-triggers', '--hex-blob',
            '--result-file='.$backup, $source], null, $env, null, 1800);
        Release::check($dump->run() === 0 && filesize($backup) > 0, 'Não foi possível criar o backup com mysqldump.');
        chmod($backup, 0600);
        DB::statement("CREATE DATABASE `$database` CHARACTER SET {$schema->charset} COLLATE {$schema->collation_name}");
        $restore = new Process([$prefix.'mysql', ...$args, '--binary-mode', $database], null, $env, fopen($backup, 'rb'), 1800);
        Release::check($restore->run() === 0, 'Não foi possível restaurar o backup na cópia.');
        $this->validate($database);
    }

    public function checkSource(): void
    {
        Release::check(DB::scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()
            AND (table_type <> 'BASE TABLE' OR engine <> 'InnoDB')") == 0
            && DB::scalar('SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE()') == 0
            && DB::scalar('SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = DATABASE()') == 0
            && DB::scalar('SELECT COUNT(*) FROM information_schema.events WHERE event_schema = DATABASE()') == 0
            && DB::scalar('SELECT COUNT(*) FROM information_schema.key_column_usage WHERE table_schema = DATABASE()
            AND referenced_table_schema <> DATABASE()') == 0, 'A cópia automática exige tabelas InnoDB sem objetos externos.');
    }

    // Preservação estrita. Aceita novas colunas e tabelas, nunca descarta ou reescreve valores existentes.
    public function validate(string $database): void
    {
        $offset = 0;
        while (! $this->validateBatch($database, $offset)) {
            // No terminal, percorre todos os lotes na mesma execução.
        }
    }

    public function validateBatch(string $database, int &$offset): bool
    {
        Release::check((bool) preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $database)
            && strcasecmp($database, DB::scalar('SELECT DATABASE()')) !== 0, 'Nome de cópia inválido.');
        $columns = DB::select('SELECT table_name AS tbl, column_name AS col FROM information_schema.columns
            WHERE table_schema = DATABASE() ORDER BY table_name, ordinal_position');
        $tables = [];
        foreach ($columns as $row) {
            Release::check((bool) preg_match('/^\w+$/D', $row->tbl) && preg_match('/^\w+$/D', $row->col), 'Nome SQL incompatível.');
            $tables[$row->tbl][] = $row->col;
        }
        Release::check(isset($tables['migrations'], $tables['users'], $tables['demands']), 'Banco do Gaspar incompleto.');
        $available = [];
        foreach (DB::select('SELECT table_name AS tbl, column_name AS col FROM information_schema.columns WHERE table_schema = ?', [$database]) as $row) {
            $available[$row->tbl][] = $row->col;
        }
        $end = microtime(true) + 4;
        foreach (array_slice($tables, $offset, 12, true) as $table => $fields) {
            $missing = array_diff($fields, $available[$table] ?? []);
            Release::check(! $missing, "Colunas ausentes em $table: ".implode(', ', $missing));
            $target = "`$database`.`$table`";
            $before = DB::scalar("SELECT COUNT(*) FROM `$table`");
            $after = DB::scalar("SELECT COUNT(*) FROM $target");
            Release::check($table === 'migrations' ? $after >= $before : $after === $before, "Contagem divergente em $table.");
            $conditions = [];
            foreach ($fields as $column) {
                $conditions[] = "BINARY a.`$column` <=> BINARY b.`$column`";
            }
            // Igualdade indexável para tabelas grandes. A comparação binária também detecta alterações de caixa.
            if (in_array('id', $fields, true)) {
                array_unshift($conditions, 'a.id = b.id');
            }
            $where = implode(' AND ', $conditions);
            Release::check(! DB::selectOne("SELECT 1 FROM `$table` a WHERE NOT EXISTS
                (SELECT 1 FROM $target b WHERE $where) LIMIT 1"), "Valores divergentes em $table.");
            $offset++;
            if (microtime(true) >= $end) {
                break;
            }
        }

        return $offset === count($tables);
    }
}
