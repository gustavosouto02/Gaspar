<?php

namespace App\Updates;

use App\Updates\BrowserInstallation as Install;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Throwable;
use ZipArchive;

/** A página avança uma etapa por POST. Só o servidor escolhe a etapa e os caminhos. */
final class BrowserUpdate
{
    private const STEPS = [
        'source' => 'Verificando a instalação atual',
        'download' => 'Baixando o pacote assinado',
        'assemble' => 'Montando a nova versão',
        'audit' => 'Conferindo os arquivos assinados',
        'pause' => 'Aguardando o fim dos acessos',
        'backup' => 'Salvando os anexos',
        'files' => 'Copiando os anexos',
        'begin' => 'Conferindo o banco de dados',
        'dump' => 'Salvando os dados em lotes',
        'validate' => 'Conferindo a cópia do banco',
        'migrate' => 'Aplicando as mudanças na cópia',
        'compare' => 'Comparando os registros',
        'original' => 'Verificando os anexos originais',
        'copy' => 'Verificando os anexos da nova versão',
        'recheck' => 'Conferindo a versão antes da troca',
        'finish' => 'Ativando a versão',
        'done' => 'Versão ativada',
    ];

    public static function start(?array $plan, ?string $database, ?string $local = null, bool $compact = false): string
    {
        $root = Install::state();
        $lock = fopen("$root/update.lock", 'c');
        Release::check(flock($lock, LOCK_EX | LOCK_NB), 'Há outra atualização em andamento.');
        $initial = $plan === null && ! $compact;
        $slot = $initial ? null : trim(file_get_contents("$root/active"));
        Release::check($initial ? ! is_file("$root/active") : Install::active() === base_path(), 'A versão ativa mudou.');
        if (is_file("$root/work.json")) {
            $previous = json_decode(file_get_contents("$root/work.json"), true, 32, JSON_THROW_ON_ERROR);
            Release::check($previous['source'] !== $slot || $previous['until'] <= time(),
                'Há uma operação em andamento. Volte à aba de progresso ou aguarde até três minutos.');
            if ($previous['source'] === $slot) {
                Install::record($previous['event'], 'Expirada sem ativação');
            }
        }
        $version = Release::read(base_path(), Install::key())['tag'];
        $id = bin2hex(random_bytes(8));
        $ticket = bin2hex(random_bytes(32));
        Install::folder("$root/operations");
        Install::folder("$root/versions");
        Install::folder("$root/operations/$id");
        $event = ['id' => $id, 'from' => $initial ? 'Instalação anterior' : $version, 'to' => $plan['tag'] ?? $version];
        $job = [
            'event' => $event, 'source' => $slot, 'database' => $database, 'plan' => $plan,
            'ticket' => hash('sha256', $ticket), 'phase' => $initial ? 'audit' : 'source',
            'offset' => 0, 'maintenance' => false, 'env' => hash_file('sha256', base_path('.env')),
        ];
        if ($compact) {
            $job['archive'] = CodeArchive::eligible();
            Release::check($job['archive'] !== null, 'Não há uma versão antiga disponível para compactar.');
            $job['phase'] = 'compact';
        }
        // A integração usa o mesmo fluxo com um pacote de ensaio já disponível no disco.
        if ($local !== null) {
            app(Repository::class)->download($plan, "$root/operations/$id/package.zip", $local);
            $job['downloaded'] = true;
        }
        Install::record($event, $compact ? 'Preparando compactação' : 'Preparando');
        self::save($job);

        return $ticket;
    }

    private static function save(array $job): void
    {
        $job['until'] = time() + 180;
        Install::put(Install::state().'/work.json', json_encode($job, JSON_THROW_ON_ERROR));
    }

    public static function advance(array $job, string $source): array
    {
        $root = Install::state();
        $id = $job['event']['id'];
        $initial = $job['source'] === null;
        $target = $initial ? $source : "$root/versions/$id";
        $op = "$root/operations/$id";
        $phase = $job['phase'];
        try {
            Release::check(empty($job['writing']), 'A gravação foi interrompida. Inicie outra tentativa e mantenha a cópia anterior.');
            Release::check(hash_file('sha256', "$source/.env") === $job['env'], 'O .env mudou. Confira a configuração e reinicie.');
            $offset = &$job['offset'];
            $next = null;
            if ($phase === 'compact') {
                $done = CodeArchive::batch($job['archive'], $offset);
                if ($done) {
                    self::close($job, 'Dependências antigas compactadas');
                } else {
                    self::save($job);
                }

                return ['done' => $done, 'compact' => true, 'label' => $done ? 'Compactação concluída' : "Compactando dependências · $offset arquivos"];
            }
            if (in_array($phase, ['download', 'begin', 'dump', 'validate', 'migrate', 'compare'], true)) {
                $base = $phase === 'download' ? $source : $target;
                Release::check(hash_file('sha256', "$base/.env") === $job['env'], 'A configuração da cópia mudou.');
                require "$base/vendor/autoload.php";
                $app = require "$base/bootstrap/app.php";
                $app->instance('request', Request::capture());
                $app->make(Kernel::class)->bootstrap();
                Install::requirements();
            }
            // Nunca repetir automaticamente uma operação SQL que possa ter sido parcialmente aplicada.
            if (in_array($phase, ['begin', 'dump', 'migrate'], true)) {
                self::save($job + ['writing' => true]);
            }
            switch ($phase) {
                case 'source':
                    $release = Release::read($source, Install::key());
                    Release::check($release['tag'] === $job['event']['from'], 'A versão de origem mudou.');
                    if (Release::auditBatch($source, $release, $offset)) {
                        $next = isset($job['downloaded']) ? 'assemble' : 'download';
                    }
                    break;
                case 'download':
                    app(Repository::class)->download($job['plan'], "$op/package.zip");
                    $next = 'assemble';
                    break;
                case 'assemble':
                    if (self::assemble($job, $op, $source, $target)) {
                        $next = 'audit';
                    }
                    break;
                case 'recheck':
                case 'audit':
                    $release = Release::read($target, Install::key());
                    Release::check($release['tag'] === $job['event']['to']
                        && isset($release['files']['app/Updates/BrowserUpdate.php'], $release['files']['bootstrap/release.pub'])
                        && trim(file_get_contents("$target/bootstrap/release.pub")) === Install::key(),
                        'Esta versão requer instalação assistida.');
                    if (Release::auditBatch($target, $release, $offset)) {
                        $next = $phase === 'audit' ? 'pause' : 'finish';
                    }
                    break;
                case 'pause':
                    $job['maintenance'] = true;
                    Install::folder("$op/app");
                    Install::put("$op/.env", file_get_contents("$source/.env"));
                    if (! $initial) {
                        Install::put("$target/.env", file_get_contents("$source/.env"));
                    }
                    $next = 'backup';
                    break;
                case 'backup':
                    if (LocalData::filesBatch("$source/storage/app", "$op/app", true, $offset)) {
                        $next = $initial ? 'begin' : 'files';
                    }
                    break;
                case 'files':
                    if (LocalData::filesBatch("$op/app", "$target/storage/app", true, $offset)) {
                        $next = 'begin';
                    }
                    break;
                case 'begin':
                    $job['db'] = app(HostedDatabase::class)->begin("$op/backup.sql", $job['database']);
                    $next = 'dump';
                    break;
                case 'dump':
                    if (app(HostedDatabase::class)->exportBatch("$op/backup.sql", $job['db'])) {
                        $next = $job['db']['target'] ? 'validate' : 'original';
                    }
                    break;
                case 'validate':
                case 'compare':
                    if (app(DatabaseCopy::class)->validateBatch($job['db']['target'], $offset)) {
                        $next = $phase === 'validate' ? 'migrate' : 'original';
                    }
                    break;
                case 'migrate':
                    app(HostedDatabase::class)->migrate($job['db']['target']);
                    $next = 'compare';
                    break;
                case 'original':
                    if (LocalData::filesBatch("$source/storage/app", "$op/app", false, $offset)) {
                        $next = $initial ? 'recheck' : 'copy';
                    }
                    break;
                case 'copy':
                    if (LocalData::filesBatch("$op/app", "$target/storage/app", false, $offset)) {
                        $next = 'recheck';
                    }
                    break;
                case 'finish':
                    require "$target/vendor/autoload.php";
                    Release::check(hash_file('sha256', "$target/.env") === $job['env'], 'A configuração mudou.');
                    $active = $job['db']['target'] ?: $job['db']['source'];
                    Install::commitVersion($op, $source, $target, $active, $initial ? 'initial' : $id);
                    $next = 'done';
                    break;
                default:
                    throw new \RuntimeException('Etapa não reconhecida.');
            }
            if ($next !== null) {
                $job['phase'] = $next;
                $offset = 0;
            }
            if ($next !== 'done') {
                self::save($job);
            }
        } catch (Throwable $e) {
            self::close($job, 'Interrompida antes da ativação');
            throw $e;
        }
        if ($next === 'done') {
            self::close($job, 'Ativada');
        }

        return ['done' => $next === 'done', 'label' => self::STEPS[$job['phase']],
            'percent' => (int) (100 * array_search($job['phase'], array_keys(self::STEPS), true) / (count(self::STEPS) - 1))];
    }

    private static function close(array $job, string $message): void
    {
        try {
            unlink(Install::state().'/work.json');
            Install::record($job['event'], $message);
        } catch (Throwable $e) {
            error_log('Gaspar: falha ao finalizar o registro da operação.');
        }
    }

    private static function assemble(array &$job, string $op, string $source, string $target): bool
    {
        $zip = new ZipArchive;
        Release::check($zip->open("$op/package.zip", ZipArchive::RDONLY) === true, 'Pacote incompleto.');
        $json = $zip->getFromName('gaspar/release.json');
        $signature = $zip->getFromName('gaspar/release.sig');
        $release = Release::verify($json, $signature, Install::key());
        Release::check($release['tag'] === $job['event']['to'], 'Pacote de outra versão.');
        if (! $job['offset']) {
            Install::folder($target);
            Install::put("$target/.candidate", $job['event']['id']);
            foreach (Release::DIRECTORIES as $dir) {
                if (! is_dir("$target/$dir")) {
                    mkdir("$target/$dir", 0750, true);
                }
            }
            Install::put("$target/release.json", $json);
            Install::put("$target/release.sig", $signature);
        }
        $end = microtime(true) + 4;
        foreach (array_slice($release['files'], $job['offset'], 2000, true) as $name => $hash) {
            Release::path($name);
            $dest = "$target/$name";
            if (! is_dir(dirname($dest))) {
                mkdir(dirname($dest), 0750, true);
            }
            Release::check(realpath(dirname($dest)) === dirname($dest) && ! is_link($dest), 'Destino incompatível.');
            $input = $zip->locateName("gaspar/$name") !== false ? $zip->getStream("gaspar/$name") : fopen("$source/$name", 'rb');
            Release::check($input && file_put_contents($dest, $input) !== false && hash_file('sha256', $dest) === $hash,
                'Não foi possível reconstruir os arquivos assinados.');
            fclose($input);
            $job['offset']++;
            if (microtime(true) >= $end) {
                break;
            }
        }
        $zip->close();
        if ($job['offset'] < count($release['files'])) {
            return false;
        }
        chmod("$target/artisan", 0750);
        unlink("$op/package.zip");

        return true;
    }
}
