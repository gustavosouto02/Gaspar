<?php

namespace App\Updates;

use App\Support\EnvFile;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class BrowserInstallation
{
    public static function home(): ?string
    {
        return $GLOBALS['gasparHome'] ?? null;
    }

    public static function state(): string
    {
        return (self::home() ?? throw new RuntimeException('Instalação web ausente.')).'/.gaspar';
    }

    public static function active(): string
    {
        $slot = trim(file_get_contents(self::state().'/active'));

        return $slot === 'initial' ? self::home() : self::state()."/versions/$slot";
    }

    public static function key(): string
    {
        return trim(file_get_contents(self::home().'/bootstrap/release.pub'));
    }

    public static function put(string $file, string $data): void
    {
        $tmp = $file.'.'.bin2hex(random_bytes(8));
        Release::check(file_put_contents($tmp, $data) === strlen($data) && chmod($tmp, 0600)
            && rename($tmp, $file), 'Não foi possível salvar a configuração privada.');
    }

    private static function folder(string $path): void
    {
        Release::check(! is_link($path) && (is_dir($path) || mkdir($path, 0700)) && is_writable($path),
            'Confira as permissões de escrita da pasta privada.');
    }

    public static function requirements(): void
    {
        $env = Dotenv::parse(file_get_contents(base_path('.env')));
        Release::check(! app()->configurationIsCached() && ! ($GLOBALS['gasparDebug'] ?? config('app.debug')) && app()->environment('production')
            && config('app.key') && ($env['APP_KEY'] ?? '') === config('app.key')
            && ($env['DB_DATABASE'] ?? '') === config('database.connections.mysql.database')
            && empty($env['DB_URL']) && config('queue.default') === 'sync'
            && config('filesystems.default') === 'local' && config('filament.default_filesystem_disk') === 'public',
            'Confira o .env original. Use produção, depuração desligada, banco MySQL, fila sync e arquivos locais.');
        foreach ([self::state(), base_path(), storage_path('app'), storage_path('app/public'), base_path('bootstrap/cache')] as $dir) {
            Release::check(is_writable($dir) && ! is_link($dir), 'Confira as permissões de escrita e a pasta de anexos.');
        }
        Release::check(is_file(storage_path('app/installed.txt')), 'Copie o conteúdo da pasta storage/app da instalação antiga, incluindo installed.txt e os anexos.');
        Release::check(! is_link(public_path('storage')) && ! file_exists(public_path('storage')),
            'Use a pasta public do pacote novo. Os anexos devem ficar em storage/app/public.');
        Release::check(app('router')->has('filament.admin.auth.login'), 'A tela de acesso do Gaspar não está disponível.');
    }

    public static function record(array $event, string $status): void
    {
        $json = json_encode($event + ['time' => date(DATE_ATOM), 'status' => $status], JSON_THROW_ON_ERROR);
        Release::check(file_put_contents(self::state().'/history.jsonl', $json."\n", FILE_APPEND | LOCK_EX) !== false,
            'Falha ao registrar o histórico da atualização.');
    }

    public static function admin(string $email, string $password): bool
    {
        $user = DB::table('users')->where('email', $email)->where('user_role', 'ADMIN')
            ->where('is_active', true)->whereNull('deleted_at')->first();

        return $user && ! ($user->must_change_password ?? false) && password_verify($password, $user->password);
    }

    // O painel prepara a versão em uma pasta isolada. A requisição seguinte carrega o novo Laravel.
    public function stage(array $plan, ?string $database, ?string $local = null): string
    {
        $root = self::state();
        $source = base_path();
        $lock = fopen("$root/update.lock", 'c');
        Release::check(flock($lock, LOCK_EX | LOCK_NB) && self::active() === $source, 'Há outra atualização em andamento.');
        self::requirements();
        LocalData::schema();
        $key = self::key();
        $current = Release::read($source, $key);
        $repo = app(Repository::class);
        $verified = $repo->plan($plan['tag'], $key, $local);
        Release::check($verified == $plan, 'Os pacotes mudaram. Consulte a versão novamente.');
        Release::audit($source, $current);
        $id = bin2hex(random_bytes(8));
        $op = "$root/operations/$id";
        $target = "$root/versions/$id";
        self::folder($op);
        $event = ['id' => $id, 'from' => $current['tag'], 'to' => $plan['tag']];
        self::record($event, 'Preparando');
        try {
            $repo->download($verified, "$op/package.zip", $local);
            $candidate = Release::stage("$op/package.zip", $source, $target, $key, $plan['tag']);
            Release::check(isset($candidate['files']['app/Updates/BrowserInstallation.php'])
                && trim(file_get_contents("$target/bootstrap/release.pub")) === $key,
                'Esta versão precisa de instalação assistida.');
            Release::check(copy("$source/.env", "$target/.env") && chmod("$target/.env", 0600), 'Falha na cópia do .env.');
            unlink("$op/package.zip");
            self::put("$target/.candidate", $id);
            $token = bin2hex(random_bytes(32));
            self::put("$root/pending.json", json_encode($event + [
                'hash' => hash('sha256', $token), 'until' => time() + 300,
                'source' => trim(file_get_contents("$root/active")), 'database' => $database,
            ], JSON_THROW_ON_ERROR));

            return $token;
        } catch (Throwable $e) {
            self::record($event, 'Preparação interrompida');
            throw $e;
        }
    }

    public function activate(?array $pending, ?string $database): void
    {
        $root = self::state();
        $source = $pending['previous'] ?? base_path();
        $target = base_path();
        $access = $GLOBALS['gasparAccess'];
        Release::check(flock($access, LOCK_EX | LOCK_NB), 'Há outros acessos em andamento. Tente novamente.');
        clearstatcache(true);
        Release::check($pending ? self::active() === $source : ! is_file("$root/active"), 'A versão ativa mudou.');
        $release = Release::read($target, self::key());
        Release::audit($target, $release);
        self::folder("$root/operations");
        self::folder("$root/versions");
        $id = $pending['id'] ?? bin2hex(random_bytes(8));
        $op = "$root/operations/$id";
        self::folder($op);
        $event = ['id' => $id, 'from' => $pending['from'] ?? 'Instalação anterior', 'to' => $release['tag']];
        self::record($event, 'Conferindo dados e anexos');
        try {
            Release::check(! $pending || ($pending['to'] === $release['tag']
                && hash_file('sha256', "$source/.env") === hash_file('sha256', "$target/.env")),
                'A configuração mudou. Repita a atualização.');
            self::folder("$op/app");
            LocalData::files("$source/storage/app", "$op/app", true);
            if ($pending) {
                LocalData::files("$op/app", "$target/storage/app", true);
            }
            self::requirements();
            self::put("$op/.env", file_get_contents("$source/.env"));
            $active = app(HostedDatabase::class)->backupAndMigrate("$op/backup.sql", $database);
            LocalData::files("$source/storage/app", "$op/app");
            LocalData::files("$op/app", "$target/storage/app");
            Release::audit($target, $release);
            $env = Dotenv::parse(file_get_contents("$op/.env"));
            $changed = $env['DB_DATABASE'] !== $active;
            $env['DB_DATABASE'] = $active;
            self::put("$op/next.env", file_get_contents("$op/.env"));
            Release::check(! $changed || EnvFile::update(['DB_DATABASE' => $active], "$op/next.env")
                && is_file("$op/next.env"), 'Confira a configuração do banco.');
            Release::check($env === Dotenv::parse(file_get_contents("$op/next.env")), 'A configuração da candidata divergiu.');
            Release::check(hash_file('sha256', "$source/.env") === hash_file('sha256', "$op/.env"),
                'O arquivo de configuração mudou. Verifique o site antigo.');
            self::put("$target/.managed-installed", 'installed');
            self::put("$target/.managed", 'browser');
            self::put("$target/.env", file_get_contents("$op/next.env"));
            if ($pending) {
                unlink("$target/.candidate");
            }
            self::put("$root/active", $pending ? $id : 'initial');
        } catch (Throwable $e) {
            self::record($event, 'Interrompida antes da ativação');
            throw $e;
        }
        try {
            self::record($event, 'Ativada');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
