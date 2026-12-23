<?php

use App\Updates\BrowserInstallation;
use App\Updates\DatabaseCopy;
use App\Updates\Repository;
use Illuminate\Contracts\Console\Kernel;

$work = getenv('GASPAR_LAB');
if (! $work || getcwd() !== "$work/gaspar-novo/gaspar" || filetype("$work/mysql.sock") !== 'socket') {
    exit(1);
}
$base = require 'bootstrap/hosting.php';
require "$base/vendor/autoload.php";
$app = require "$base/bootstrap/app.php";
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.mysql.unix_socket') !== "$work/mysql.sock") {
    exit(2);
}
if ($argv[1] === 'restore') {
    app(DatabaseCopy::class)->validate('restaurado');
    exit;
}
$dir = "$work/code/dist/{$argv[1]}";
$plan = app(Repository::class)->plan($argv[1], BrowserInstallation::key(), $dir);
if (! $plan['needs_database']) {
    exit(3);
}
file_put_contents("$work/ticket", app(BrowserInstallation::class)->stage($plan, $argv[2], $dir));
