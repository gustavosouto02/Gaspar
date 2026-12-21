<?php

// Único processo que executa o código candidato. Iniciado pelo atualizador com o nome da cópia.
use App\Enums\UserRoleEnum;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli' || ! preg_match('/^gaspar_[a-f0-9]{16}$/D', $argv[1] ?? '')
    || ! is_file(__DIR__.'/../.candidate') || is_file(__DIR__.'/../.managed')) {
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'mysql' || DB::scalar('SELECT DATABASE()') !== $argv[1]
    || ! config('app.key') || ! is_file(storage_path('app/installed.txt'))) {
    exit(2);
}

$ran = DB::table('migrations')->pluck('migration')->all();
$expected = array_map(fn ($file) => basename($file, '.php'), glob(database_path('migrations/*.php')));
if (array_diff($ran, $expected) || Artisan::call('migrate', ['--force' => true, '--database' => 'mysql']) !== 0
    || array_diff($expected, DB::table('migrations')->pluck('migration')->all())) {
    exit(3);
}

$admin = User::where('is_active', true)->where('user_role', UserRoleEnum::ADMIN)->first();
if (! $admin?->isAdmin() || ! app('router')->has('filament.admin.auth.login')
    || ! is_readable(public_path('storage')) || ! is_writable(storage_path('app'))) {
    exit(4);
}
echo 'GASPAR_OK';
