<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

require __DIR__.'/../bootstrap/access.php';

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// ── Gaspar: Auto-setup do .env antes do boot do Laravel ──────────────
// Quando o projeto é descomprimido "virgem" no servidor, o .env não existe.
// O Laravel precisa da APP_KEY para o EncryptCookies, que roda antes de
// qualquer middleware custom. Por isso criamos o .env aqui, antes do boot.
$envPath = __DIR__ . '/../.env';
$envExamplePath = __DIR__ . '/../.env.example';

$installed = is_file(__DIR__.'/../storage/app/installed.txt');
$previous = is_file(__DIR__.'/../.managed-installed');
if (! is_file($envPath) && ! $installed && ! $previous) {
    $file = fopen($envPath, 'x');
    if ($file) {
        chmod($envPath, 0600);
        $key = 'base64:'.base64_encode(random_bytes(32));
        $content = preg_replace('/^APP_KEY=.*/m', 'APP_KEY='.$key, file_get_contents($envExamplePath));
        $content = preg_replace('/^APP_ENV=.*/m', 'APP_ENV=production', $content);
        $content = preg_replace('/^APP_DEBUG=.*/m', 'APP_DEBUG=false', $content);
        fwrite($file, $content);
        fclose($file);
    }
}

if (! is_file($envPath) || ($installed && ! preg_match('/^APP_KEY=.+$/m', file_get_contents($envPath)))
    || (! $installed && $previous)) {
    http_response_code(503);
    exit('Instalação incompleta. Restaure a configuração e a trava originais antes de continuar.');
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
