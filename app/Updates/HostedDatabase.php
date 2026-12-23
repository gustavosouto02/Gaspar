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
        $state = $this->begin($backup, $destination);
        while (! $this->exportBatch($backup, $state)) {
            // Compatibilidade com a primeira atualização de instalações v1.0.1.
        }
        if ($state['target']) {
            $this->checks->validate($destination);
            $this->migrate($destination);
            $this->checks->validate($destination);
        }

        return $state['target'] ?: $state['source'];
    }

    private function connect(string $destination)
    {
        Release::check(preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $destination)
            && strcasecmp(DB::scalar('SELECT DATABASE()'), $destination) !== 0,
            'Informe outro banco vazio criado no cPanel para receber as alterações.');
        config(['database.connections.gaspar_copy' => array_replace(config('database.connections.mysql'), [
            'database' => $destination, 'url' => null,
        ])]);
        DB::purge('gaspar_copy');
        $target = DB::connection('gaspar_copy');
        Release::check($target->scalar('SELECT DATABASE()') === $destination, 'Banco auxiliar divergente.');

        return $target;
    }

    public function begin(string $backup, ?string $destination): array
    {
        $pending = $this->pending();
        $this->checks->checkSource();
        $source = DB::scalar('SELECT DATABASE()');
        if ($pending) {
            $target = $this->connect((string) $destination);
            Release::check(! $target->select('SHOW TABLES')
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
        fclose($stream);

        return ['tables' => array_column($tables, 'tbl'), 'source' => $source, 'target' => $pending ? $destination : null,
            'index' => 0, 'row' => 0, 'size' => 0];
    }

    // A origem permanece em manutenção durante todos os lotes. Um lote SQL interrompido
    // nunca é repetido automaticamente sobre uma cópia que possa ter ficado incompleta.
    public function exportBatch(string $backup, array &$state): bool
    {
        $source = $state['source'];
        Release::check(DB::scalar('SELECT DATABASE()') === $source && is_file($backup)
            && filesize($backup) === $state['size'], 'Origem ou backup alterado durante a atualização.');
        $target = $state['target'] ? $this->connect($state['target']) : null;
        $stream = fopen($backup, 'ab');
        Release::check((bool) $stream, 'Não foi possível continuar o backup.');
        $write = static function (string $line) use ($stream): void {
            Release::check(fwrite($stream, $line) === strlen($line), 'Gravação do backup interrompida.');
        };
        $end = microtime(true) + 4;
        try {
            if (! $state['size']) {
                $write("SET NAMES utf8mb4;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS=0;\n");
            }
            $target?->statement("SET SESSION sql_mode = CONCAT_WS(',', @@sql_mode, 'NO_AUTO_VALUE_ON_ZERO')");
            $target?->statement('SET FOREIGN_KEY_CHECKS=0');
            for ($n = 0; $n < 10 && isset($state['tables'][$state['index']]); $n++) {
                $name = $state['tables'][$state['index']];
                Release::check((bool) preg_match('/^\w+$/D', $name), 'Nome de tabela incompatível.');
                if (! $state['row']) {
                    $ddl = DB::selectOne("SHOW CREATE TABLE `$name`")->{'Create Table'};
                    Release::check(str_starts_with($ddl, "CREATE TABLE `$name`")
                        && ! preg_match('/REFERENCES\s+`[^`]+`\s*\.|DATA DIRECTORY|INDEX DIRECTORY|TABLESPACE|GENERATED ALWAYS/i', $ddl),
                        'Estrutura incompatível com a cópia automática.');
                    $write($ddl.";\n");
                    $target?->statement($ddl);
                }
                $keys = DB::select("SHOW INDEX FROM `$name` WHERE Key_name = 'PRIMARY'");
                $order = [];
                foreach ($keys as $key) {
                    Release::check((bool) preg_match('/^\w+$/D', $key->Column_name), 'Chave incompatível.');
                    $order[] = "`{$key->Column_name}`";
                }
                // Sem chave estável, percorre a tabela inteira em um único cursor.
                $page = $order ? ' ORDER BY '.implode(',', $order).' LIMIT 1000 OFFSET '.(int) $state['row'] : '';
                $target?->statement("INSERT INTO `$name` SELECT * FROM `$source`.`$name`".$page);
                // Um literal hexadecimal em coluna numérica vira o código do caractere.
                // Convertemos os textos e números para strings e mantemos binários como bytes.
                $binary = array_map(
                    fn ($column) => preg_match('/binary|blob|^bit$/i', $column->kind) === 1,
                    DB::select('SELECT DATA_TYPE AS kind FROM information_schema.columns
                        WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ORDINAL_POSITION', [$name])
                );
                $pdo = DB::connection()->getPdo();
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                $count = 0;
                try {
                    $rows = $pdo->query("SELECT * FROM `$name`".$page);
                    while ($values = $rows->fetch(PDO::FETCH_NUM)) {
                        $count++;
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
                if ($order && $count === 1000) {
                    $state['row'] += $count;
                } else {
                    $state['index']++;
                    $state['row'] = 0;
                }
                if (microtime(true) >= $end) {
                    break;
                }
            }
            $done = $state['index'] === count($state['tables']);
            if ($done) {
                $write("SET FOREIGN_KEY_CHECKS=1;\n");
            }
            Release::check(fflush($stream), 'O backup não foi concluído.');
            $state['size'] = fstat($stream)['size'];
        } finally {
            fclose($stream);
            $target?->statement('SET FOREIGN_KEY_CHECKS=1');
            clearstatcache(true, $backup);
        }

        return $done;
    }

    public function migrate(string $destination): void
    {
        $this->connect($destination);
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
    }
}
