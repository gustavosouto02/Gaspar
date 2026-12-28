<?php

namespace App\Updates;

use Dotenv\Dotenv;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Remoção completa de uma instalação versionada pelo navegador: arquivos, versões, backups e bancos.
 * Só prepara e executa a parte de dados. A confirmação em três etapas continua no Painel de Controle.
 */
final class BrowserUninstall
{
    private const NAME = '/^[a-zA-Z0-9_-]{1,64}$/D';

    private const ENTRY_FILES = ['index.php', '.htaccess'];

    /** Confere se o alvo é mesmo a raiz de uma instalação assinada e se nada está em andamento. */
    public static function guard(string $home): string
    {
        $real = realpath($home);
        Release::check($real !== false && ! is_link($home) && $real !== '/' && count(array_filter(explode('/', $real))) >= 3,
            'Raiz da instalação inválida. Nada foi apagado.');
        Release::check(is_file("$real/bootstrap/release.pub") && is_file("$real/artisan") && is_dir("$real/.gaspar"),
            'A pasta não parece uma instalação do Gaspar. Nada foi apagado.');
        Release::check(! in_array(basename($real), ['public_html', 'www', 'html'], true), 'Pasta pública recusada. Nada foi apagado.');
        foreach (self::accountHomes() as $account) {
            Release::check($real !== $account, 'A pasta pessoal da conta não pode ser removida. Nada foi apagado.');
        }
        $job = "$real/.gaspar/work.json";
        if (is_file($job)) {
            $data = json_decode((string) file_get_contents($job), true);
            Release::check(! is_array($data) || ($data['until'] ?? 0) < time(),
                'Há uma atualização em andamento. Conclua ou aguarde três minutos e tente de novo.');
        }

        return $real;
    }

    /** Levanta bancos e arquivos de entrada antes de qualquer remoção. */
    public static function plan(string $home): array
    {
        $real = self::guard($home);

        return ['home' => $real, 'databases' => self::databases($real), 'entries' => self::entries($real)];
    }

    /** Todos os bancos citados por algum .env: o ativo, os de versões anteriores e os de cada operação. */
    public static function databases(string $home): array
    {
        $files = array_merge(
            [base_path('.env'), "$home/.env"],
            glob("$home/.gaspar/versions/*/.env") ?: [],
            glob("$home/.gaspar/operations/*/.env") ?: [],
            glob("$home/.gaspar/operations/*/next.env") ?: [],
        );
        $default = config('database.connections.mysql', []);
        $found = [];
        foreach (array_unique($files) as $file) {
            if (! is_file($file) || ! is_readable($file)) {
                continue;
            }
            try {
                $env = Dotenv::parse((string) file_get_contents($file));
            } catch (Throwable) {
                continue;
            }
            $name = (string) ($env['DB_DATABASE'] ?? '');
            if (! preg_match(self::NAME, $name)) {
                continue;
            }
            $db = [
                'name' => $name,
                'host' => (string) (($env['DB_HOST'] ?? '') ?: ($default['host'] ?? '127.0.0.1')),
                'port' => (string) (($env['DB_PORT'] ?? '') ?: ($default['port'] ?? '3306')),
                'username' => (string) (($env['DB_USERNAME'] ?? '') ?: ($default['username'] ?? '')),
                'password' => (string) ($env['DB_PASSWORD'] ?? ($default['password'] ?? '')),
            ];
            // O .env ativo vem primeiro: suas credenciais valem para o mesmo banco citado de novo.
            $found[implode('|', [$db['host'], $db['port'], $name])] ??= $db;
        }

        return array_values($found);
    }

    /** Apaga o banco ou, quando o usuário MySQL não pode, tudo o que há dentro dele. */
    public static function wipe(array $databases): array
    {
        $result = [];
        foreach ($databases as $db) {
            $result[] = ['name' => $db['name']] + self::wipeOne($db);
        }

        return $result;
    }

    private static function wipeOne(array $db): array
    {
        try {
            $pdo = new PDO("mysql:host={$db['host']};port={$db['port']}", $db['username'], $db['password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $exists = $pdo->prepare('SELECT 1 FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?');
            $exists->execute([$db['name']]);
            if (! $exists->fetchColumn()) {
                return ['status' => 'missing'];
            }
            $quoted = '`'.str_replace('`', '``', $db['name']).'`';
            try {
                $pdo->exec("DROP DATABASE $quoted");

                return ['status' => 'dropped'];
            } catch (Throwable) {
                // Em hospedagem compartilhada o usuário costuma não poder apagar o banco. Esvazia.
            }
            $pdo->exec("USE $quoted");
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $list = static fn (string $sql): array => $pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
            foreach ($list("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'VIEW'") as [$name]) {
                $pdo->exec('DROP VIEW `'.str_replace('`', '``', $name).'`');
            }
            foreach ($list("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'") as [$name]) {
                $pdo->exec('DROP TABLE `'.str_replace('`', '``', $name).'`');
            }
            foreach ($list('SELECT ROUTINE_NAME, ROUTINE_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()') as [$name, $type]) {
                $pdo->exec('DROP '.($type === 'FUNCTION' ? 'FUNCTION' : 'PROCEDURE').' `'.str_replace('`', '``', $name).'`');
            }
            foreach ($list('SELECT EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()') as [$name]) {
                $pdo->exec('DROP EVENT `'.str_replace('`', '``', $name).'`');
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

            return ['status' => 'emptied'];
        } catch (Throwable) {
            return ['status' => 'failed'];
        }
    }

    /**
     * Arquivos de entrada copiados para a pasta pública fixa do cPanel. Só entram para remoção
     * quando o par é idêntico, byte a byte, ao do pacote. Qualquer diferença vira aviso.
     */
    public static function entries(string $home): array
    {
        $none = ['remove' => [], 'keep' => []];
        $hashes = [];
        foreach (self::ENTRY_FILES as $file) {
            if (! is_file("$home/entrada-cpanel/$file")) {
                return $none;
            }
            $hashes[$file] = hash_file('sha256', "$home/entrada-cpanel/$file");
        }
        $public = null;
        $dir = dirname($home);
        for ($i = 0; $i < 4 && $dir !== dirname($dir); $i++, $dir = dirname($dir)) {
            if (is_dir("$dir/public_html") && ! is_link("$dir/public_html")) {
                $public = "$dir/public_html";
                break;
            }
        }
        if ($public === null) {
            return $none;
        }
        $dirs = [$public];
        foreach (glob("$public/*", GLOB_ONLYDIR) ?: [] as $sub) {
            if (! is_link($sub)) {
                $dirs[] = $sub;
            }
        }
        $remove = $keep = [];
        foreach ($dirs as $folder) {
            $same = [];
            foreach (self::ENTRY_FILES as $file) {
                $path = "$folder/$file";
                if (is_file($path) && ! is_link($path) && hash_file('sha256', $path) === $hashes[$file]) {
                    $same[] = $path;
                }
            }
            if (count($same) === count(self::ENTRY_FILES)) {
                array_push($remove, ...$same);
            } elseif ($same) {
                array_push($keep, ...$same);
            }
        }

        return compact('remove', 'keep');
    }

    public static function removeEntries(array $paths): void
    {
        foreach ($paths as $path) {
            @unlink($path);
        }
    }

    /** Pastas pessoais da conta, para nunca serem confundidas com a raiz da instalação. */
    private static function accountHomes(): array
    {
        $homes = [getenv('HOME') ?: ($_SERVER['HOME'] ?? '')];
        if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
            $homes[] = posix_getpwuid(posix_geteuid())['dir'] ?? '';
        }

        return array_values(array_filter(array_map(fn ($dir) => $dir ? (realpath($dir) ?: $dir) : '', $homes)));
    }
}
