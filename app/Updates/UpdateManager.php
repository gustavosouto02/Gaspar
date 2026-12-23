<?php

namespace App\Updates;

use App\Support\EnvFile;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Throwable;

final class UpdateManager
{
    public function __construct(private Repository $repository, private DatabaseCopy $database) {}

    public function root(): string
    {
        if (BrowserInstallation::home()) {
            Release::check(BrowserInstallation::active() === base_path(), 'A versão ativa mudou.');

            return BrowserInstallation::state();
        }
        $root = dirname(base_path(), 2);
        Release::check(is_file(base_path('.managed')) && is_link("$root/current") && realpath("$root/current") === base_path(),
            'Requer instalação versionada. Consulte o guia de ativação.');

        return $root;
    }

    public function key(): string
    {
        return BrowserInstallation::home() ? BrowserInstallation::key()
            : trim(file_get_contents($this->root().'/release.pub'));
    }

    public function current(): string
    {
        return Release::read(base_path(), $this->key())['tag'];
    }

    public function check(): ?array
    {
        $current = $this->current();
        $tag = $this->repository->latest();
        if (! $tag || version_compare(substr($tag, 1), substr($current, 1), '<=')) {
            return null;
        }

        return $this->repository->nextPlan($tag, $this->key());
    }

    public function history(): array
    {
        $lines = file($this->root().'/history.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        return array_map(fn ($line) => json_decode($line, true), array_reverse(array_slice($lines, -8)));
    }

    private function record(string $root, array $event, string $status): void
    {
        $json = json_encode($event + ['time' => date(DATE_ATOM), 'status' => $status], JSON_THROW_ON_ERROR);
        Release::check(file_put_contents("$root/history.jsonl", $json."\n", FILE_APPEND | LOCK_EX) !== false,
            'Falha ao registrar a operação.');
    }

    public function apply(string $tag, bool $allowBreaking, ?string $local = null, bool $full = false, bool $dryRun = false): void
    {
        Release::check(! BrowserInstallation::home(), 'Use Administração → Atualizações para esta instalação pelo navegador.');
        $root = $this->root();
        $key = $this->key();
        $source = base_path();
        $lock = fopen("$root/update.lock", 'c');
        Release::check(flock($lock, LOCK_EX | LOCK_NB), 'Já existe uma atualização em andamento.');
        $plan = $this->repository->plan($tag, $key, $local, $full);
        Release::check(! $plan['breaking'] || $allowBreaking, 'Confirme a mudança incompatível antes de atualizar.');
        $id = bin2hex(random_bytes(8));
        $database = "gaspar_$id";
        $target = "$root/versions/$tag-$id";
        $operation = "$root/operations/$id";
        $event = ['id' => $id, 'from' => $this->current(), 'to' => $tag, 'origin' => basename($source)];
        Release::check(mkdir($operation, 0700), 'Erro ao preparar diretório privado.');
        $this->record($root, $event, 'Preparando');
        try {
            $this->preflight();
            Release::audit($source, Release::read($source, $key));
            $zip = "$operation/package.zip";
            $this->repository->download($plan, $zip, $local);
            $release = Release::stage($zip, $source, $target, $key, $tag);
            unlink($zip);

            // A trava de acesso só é liberada no encerramento do processo que iniciou a atualização.
            $access = $GLOBALS['gasparAccess'] ?? null;
            Release::check($access && flock($access, LOCK_EX | LOCK_NB), 'Há acessos em andamento. Aguarde e tente novamente.');
            clearstatcache(true);
            Release::check(realpath("$root/current") === $source, 'A versão ativa mudou.');
            $this->record($root, $event, 'Backup e validação');
            $this->snapshot($source, $operation, $target, $database);
            $this->database->copy($database, "$operation/backup.sql");
            $this->verify($target, $database);
            $this->database->validate($database);
            Release::audit($target, $release);
            LocalData::files("$operation/app", "$target/storage/app");
            LocalData::files("$source/storage/app", "$target/storage/app");
            $before = Dotenv::parse(file_get_contents("$source/.env"));
            $before['DB_DATABASE'] = $database;
            Release::check($before === Dotenv::parse(file_get_contents("$target/.env")),
                'As configurações da candidata divergiram da origem.');
            if ($dryRun) {
                $this->record($root, $event, 'Ensaio aprovado, sem ativação');

                return;
            }
            Release::check(rename("$target/.candidate", "$target/.managed"), 'Não foi possível finalizar a candidata.');
            Release::check(symlink($target, "$operation/next"), 'Sem permissão para criar links.');
            $this->record($root, $event, 'Pronta para ativar');
            // Ponto único de ativação. Até aqui a origem continuou intacta, inclusive após interrupção.
            Release::check(rename("$operation/next", "$root/current"), 'Não foi possível ativar a versão.');
        } catch (Throwable $error) {
            $this->record($root, $event, 'Interrompida, origem preservada');
            throw $error;
        }
        try {
            $this->record($root, $event, 'Ativada');
        } catch (Throwable $error) {
            report($error);
        }
    }

    private function preflight(): void
    {
        Release::check(PHP_OS_FAMILY !== 'Windows' && function_exists('proc_open') && is_executable(config('updates.php'))
            && ! app()->configurationIsCached() && app()->environmentFilePath() === base_path('.env')
            && config('queue.default') === 'sync' && config('database.default') === 'mysql'
            && config('app.key') && is_file(storage_path('app/installed.txt'))
            && realpath(public_path('storage')) === storage_path('app/public')
            && config('filament.default_filesystem_disk') === 'public'
            && config('filesystems.default') === 'local',
            'Confira PHP CLI, links, configuração sem cache, discos locais, MySQL, fila sync, chave e trava.');
        $env = Dotenv::parse(file_get_contents(base_path('.env')));
        Release::check(($env['APP_KEY'] ?? '') === config('app.key') && empty($env['DB_URL'])
            && ($env['DB_DATABASE'] ?? '') === DB::connection()->getDatabaseName()
            && empty($GLOBALS['gasparExternalDatabase']), 'Remova sobreposições externas do banco e confira o .env.');
        LocalData::schema();
    }

    private function snapshot(string $source, string $operation, string $target, string $database): void
    {
        mkdir("$operation/app", 0700);
        LocalData::files("$source/storage/app", "$operation/app", true);
        LocalData::files("$operation/app", "$target/storage/app", true);
        Release::check(copy("$source/.env", "$operation/.env") && copy("$operation/.env", "$target/.env")
            && chmod("$target/.env", 0600) && EnvFile::update(['DB_DATABASE' => $database], "$target/.env")
            && symlink("$target/storage/app/public", "$target/public/storage")
            && file_put_contents("$target/.managed-installed", 'installed')
            && file_put_contents("$target/.candidate", $database), 'Erro ao preparar a configuração isolada.');
    }

    private function verify(string $target, string $database): void
    {
        $env = array_fill_keys(array_keys(Dotenv::parse(file_get_contents("$target/.env"))), false);
        $env['DB_URL'] = false;
        $env['DB_DATABASE'] = false;
        $process = new Process([config('updates.php'), 'bin/verify-update.php', $database], $target, $env, null, 1800);
        Release::check($process->run() === 0 && trim($process->getOutput()) === 'GASPAR_OK',
            'Falha na migração ou na verificação da candidata. Consulte o log da candidata.');
    }
}
