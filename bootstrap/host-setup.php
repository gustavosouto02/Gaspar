<?php

use App\Updates\BrowserInstallation;
use App\Updates\BrowserUpdate;
use App\Updates\HostedDatabase;
use App\Updates\Release;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

// Este assistente nunca encaminha uma base existente ao instalador de banco vazio.
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
$home = $GLOBALS['gasparHome'];
$pending = $GLOBALS['gasparActivation'] ?? null;
$local = PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if (! $local && ! in_array($_SERVER['HTTPS'] ?? '', ['on', '1'], true) && ($_SERVER['SERVER_PORT'] ?? '') != 443) {
    gasparStop('Abra o endereço seguro do Gaspar com https:// antes de continuar.', 403);
}
try {
    require_once "$home/app/Updates/Release.php";
    $key = trim(file_get_contents("$home/bootstrap/release.pub"));
    $inventory = Release::read($base, $key);
    if ($pending) {
        Release::audit($base, $inventory);
    }
    require "$base/vendor/autoload.php";
    $app = require "$base/bootstrap/app.php";
    $app->instance('request', Request::capture());
    $app->make(Kernel::class)->bootstrap();
    $GLOBALS['gasparDebug'] = config('app.debug');
    config(['app.debug' => false, 'cache.default' => 'file', 'session.driver' => 'file']);
} catch (Throwable $e) {
    gasparStop('Não foi possível abrir a versão assinada. Confira o ZIP, o PHP e o arquivo .env original.');
}

$error = null;
$success = false;
$needsDatabase = false;
$token = bin2hex(random_bytes(32));
$version = $inventory['tag'];
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
    }
    if ($pending) {
        app(BrowserInstallation::class)->activate($pending, $pending['database']);
        $success = true;
    } else {
        setcookie('gaspar_setup', $token, ['path' => '/', 'secure' => ! $local, 'httponly' => true, 'samesite' => 'Strict']);
        BrowserInstallation::requirements();
        $needsDatabase = (bool) app(HostedDatabase::class)->pending();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $request = Request::capture();
            $cookie = $_COOKIE['gaspar_setup'] ?? '';
            Release::check(is_string($cookie) && strlen($cookie) === 64 && hash_equals($cookie, (string) $request->string('token')),
                'A confirmação expirou. Recarregue a página.');
            Release::check($request->boolean('backup'), 'Confirme o backup e a pausa dos acessos antes de continuar.');
            $throttle = 'gaspar-setup-'.hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
            Release::check(! RateLimiter::tooManyAttempts($throttle, 5), 'Aguarde alguns minutos antes de tentar novamente.');
            RateLimiter::hit($throttle, 300);
            Release::check(BrowserInstallation::admin(trim((string) $request->string('email')), (string) $request->string('password')),
                'Confira o e-mail e a senha de um administrador ativo do Gaspar.');
            RateLimiter::clear($throttle);
            $ticket = BrowserUpdate::start(null, trim((string) $request->string('database')));
            require __DIR__.'/browser-progress.php';
            exit;
        }
    }
} catch (Throwable $e) {
    $error = get_class($e) === RuntimeException::class ? $e->getMessage()
        : 'Confira o .env, o acesso do usuário aos bancos e o espaço disponível. Preserve o site anterior e peça ajuda se o erro continuar.';
    http_response_code(422);
}
require __DIR__.'/host-view.php';
