<?php

use App\Http\Controllers\InstaladorController;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$work = getenv('GASPAR_LAB');
if (! $work || ! is_socket_path($work) || ! str_starts_with(getcwd(), "$work/")) {
    exit(1);
}
function is_socket_path(string $dir): bool
{
    return filetype("$dir/mysql.sock") === 'socket' && ini_get('pdo_mysql.default_socket') === "$dir/mysql.sock";
}

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.mysql.unix_socket') !== "$work/mysql.sock") {
    exit(2);
}
$request = Request::create('/instalar', 'POST', [
    'db_host' => 'localhost', 'db_port' => 3306, 'db_database' => 'gaspar_lab', 'db_username' => 'root',
]);
$installer = new InstaladorController;
if ($installer->executarInstalacao($request)->status() !== 200) {
    exit(3);
}
config(['app.installed_file_path' => storage_path('app/missing')]);
if ($installer->executarInstalacao($request)->status() !== 409 || DB::table('users')->count() !== 1) {
    exit(4);
}
file_put_contents(storage_path('app/public/prova.txt'), 'preservado');
