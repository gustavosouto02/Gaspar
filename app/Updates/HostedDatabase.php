<?php

namespace App\Updates;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;

/** Operações de hospedagem compartilhada. Nunca executa migrações na origem. */
final class HostedDatabase
{
    public function __construct(private DatabaseCopy $checks) {}

    public function pending(): array
    {
        $config = config('database.connections.mysql');
        Release::check(config('database.default') === 'mysql' && empty($config['url'])
            && $config['database'] === DB::scalar('SELECT DATABASE()')
            && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $config['database'])
            && empty($GLOBALS['gasparExternalDatabase']), 'Confira o banco MySQL do .env e remova configurações externas.');
        $ran = DB::table('migrations')->pluck('migration')->all();
        $expected = array_map(fn ($file) => basename($file, '.php'), glob(database_path('migrations/*.php')));
        Release::check($ran && ! array_diff($ran, $expected), 'Histórico de migrações diferente. Peça uma revisão técnica sem reinstalar o Gaspar.');

        return array_diff($expected, $ran);
    }

    public function backupAndMigrate(string $backup, ?string $destination): string
    {
        $pending = $this->pending();
        $this->checks->checkSource();
        $source = DB::scalar('SELECT DATABASE()');
        $target = null;
        if ($pending) {
            Release::check($destination && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $destination)
                && strcasecmp($source, $destination) !== 0, 'Informe outro banco vazio criado no cPanel para receber as alterações.');
            config(['database.connections.gaspar_copy' => array_replace(config('database.connections.mysql'), [
                'database' => $destination, 'url' => null,
            ])]);
            DB::purge('gaspar_copy');
            $target = DB::connection('gaspar_copy');
            Release::check($target->scalar('SELECT DATABASE()') === $destination
                && ! $target->select('SHOW TABLES')
                && ! $target->scalar('SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = DATABASE()')
                && ! $target->scalar('SELECT COUNT(*) FROM information_schema.events WHERE event_schema = DATABASE()'),
                'O banco auxiliar já contém dados. Escolha outro banco vazio. Nada será apagado.');
        }

        $tables = DB::select('SELECT TABLE_NAME AS tbl, DATA_LENGTH AS bytes FROM information_schema.tables
            WHERE table_schema = DATABASE() ORDER BY TABLE_NAME');
        Release::check($tables && disk_free_space(dirname($backup)) > array_sum(array_column($tables, 'bytes')) * 3 + 50000000,
            'Espaço insuficiente para salvar a cópia de segurança.');
        $stream = fopen($backup, 'xb');
        Release::check($stream && chmod($backup, 0600), 'Não foi possível criar o backup privado.');
        $write = static function (string $line) use ($stream): void {
            Release::check(fwrite($stream, $line) === strlen($line), 'Gravação do backup interrompida.');
        };
        try {
            $write("SET NAMES utf8mb4;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS=0;\n");
            $target?->statement("SET SESSION sql_mode = CONCAT_WS(',', @@sql_mode, 'NO_AUTO_VALUE_ON_ZERO')");
            $target?->statement('SET FOREIGN_KEY_CHECKS=0');
            foreach ($tables as $row) {
                $name = $row->tbl;
                Release::check((bool) preg_match('/^\w+$/D', $name), 'Nome de tabela incompatível.');
                $ddl = DB::selectOne("SHOW CREATE TABLE `$name`")->{'Create Table'};
                Release::check(str_starts_with($ddl, "CREATE TABLE `$name`")
                    && ! preg_match('/REFERENCES\s+`[^`]+`\s*\.|DATA DIRECTORY|INDEX DIRECTORY|TABLESPACE|GENERATED ALWAYS/i', $ddl),
                    'Estrutura incompatível com a cópia automática.');
                $write($ddl.";\n");
                $target?->statement($ddl);
                $target?->statement("INSERT INTO `$name` SELECT * FROM `$source`.`$name`");
                // Um literal hexadecimal em coluna numérica vira o código do caractere.
                // Convertemos os textos e números para strings e mantemos binários como bytes.
                $binary = array_map(
                    fn ($column) => preg_match('/binary|blob|^bit$/i', $column->kind) === 1,
                    DB::select('SELECT DATA_TYPE AS kind FROM information_schema.columns
                        WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ORDINAL_POSITION', [$name])
                );
                $pdo = DB::connection()->getPdo();
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                try {
                    $rows = $pdo->query("SELECT * FROM `$name`");
                    while ($values = $rows->fetch(PDO::FETCH_NUM)) {
                        foreach ($values as $index => $value) {
                            $hex = "X'".bin2hex((string) $value)."'";
                            $values[$index] = $value === null ? 'NULL' : ($binary[$index] ? $hex : "CONVERT($hex USING utf8mb4)");
                        }
                        $write("INSERT INTO `$name` VALUES (".implode(',', $values).");\n");
                    }
                    $rows->closeCursor();
                } finally {
                    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                }
            }
            $write("SET FOREIGN_KEY_CHECKS=1;\n");
            Release::check(fflush($stream), 'O backup não foi concluído.');
        } finally {
            fclose($stream);
            $target?->statement('SET FOREIGN_KEY_CHECKS=1');
        }
        if (! $target) {
            return $source;
        }

        $this->checks->validate($destination);
        // O Laravel usa a conexão padrão em algumas migrações, inclusive via DB e Schema.
        $original = config('database.connections.mysql');
        try {
            config(['database.connections.mysql' => config('database.connections.gaspar_copy')]);
            DB::purge('mysql');
            app()->forgetInstance('db.schema');
            \Illuminate\Support\Facades\Schema::clearResolvedInstance('db.schema');
            Release::check(DB::scalar('SELECT DATABASE()') === $destination
                && Artisan::call('migrate', ['--database' => 'mysql', '--force' => true]) === 0,
                'Não foi possível migrar a cópia. O banco original foi preservado.');
            LocalData::schema();
        } finally {
            config(['database.connections.mysql' => $original]);
            DB::purge('mysql');
            app()->forgetInstance('db.schema');
            \Illuminate\Support\Facades\Schema::clearResolvedInstance('db.schema');
        }
        $this->checks->validate($destination);

        return $destination;
    }
}
