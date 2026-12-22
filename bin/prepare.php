<?php

use App\Updates\LocalData;
use App\Updates\Release;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../app/Updates/Release.php';

$base = dirname(__DIR__);
$root = dirname($base, 2);
$key = trim($argv[1] ?? '');
Release::check(PHP_SAPI === 'cli' && basename(dirname($base)) === 'versions' && PHP_OS_FAMILY !== 'Windows',
    'Extraia em uma pasta nova dentro de versions/ em sistema POSIX.');
Release::check(! file_exists("$root/current") && ! is_link("$root/current") && ! file_exists("$root/release.pub"),
    'Esta instalação já foi preparada.');
$release = Release::read($base, $key);
Release::audit($base, $release);
Release::check(! file_exists("$base/.env") && ! file_exists("$base/storage/app/installed.txt"), 'Use uma pasta nova.');
umask(0077);
if (isset($argv[2])) {
    $legacy = realpath($argv[2]);
    Release::check($legacy && is_file("$legacy/storage/app/installed.txt") && is_file("$legacy/.env")
        && ! is_file("$legacy/.managed") && ! is_dir("$legacy/.git")
        && realpath("$legacy/public/storage") === "$legacy/storage/app/public"
        && ! str_starts_with($base.'/', $legacy.'/'), 'Informe uma instalação antiga válida, fora da nova estrutura.');
    Release::check(! getenv('DB_DATABASE') && ! getenv('DB_URL') && copy("$legacy/.env", "$base/.env"),
        'Execute sem sobreposições externas da conexão.');
    require "$base/vendor/autoload.php";
    $app = require "$base/bootstrap/app.php";
    $app->make(Kernel::class)->bootstrap();
    $env = Dotenv\Dotenv::parse(file_get_contents("$base/.env"));
    Release::check(config('database.default') === 'mysql' && empty($env['DB_URL']) && ! empty($env['APP_KEY'])
        && $env['APP_KEY'] === config('app.key') && ($env['DB_DATABASE'] ?? '') === DB::scalar('SELECT DATABASE()')
        && config('filament.default_filesystem_disk') === 'public' && config('filesystems.default') === 'local',
        'Verifique banco, chave e discos da instalação original.');
    LocalData::schema();
    LocalData::files("$legacy/storage/app", "$base/storage/app", true);
    Release::check(symlink("$base/storage/app/public", "$base/public/storage")
        && file_put_contents("$base/.managed-installed", 'installed'), 'Falha ao adotar a instalação.');
}
Release::check(mkdir("$root/operations", 0700) && touch("$root/access.lock") && touch("$root/history.jsonl")
    && file_put_contents("$root/release.pub", $key) && touch("$base/.managed") && symlink($base, "$root/current"),
    'Falha ao preparar diretório de controle.');
echo "Versão {$release['tag']} pronta. Use $root/current/public no servidor web.\n";
