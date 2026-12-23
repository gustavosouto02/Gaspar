<?php

// Executado pela versão ativa antes de iniciar sessões e gravações do Laravel.
// O acesso compartilhado já foi adquirido em host-entry.php.
use App\Updates\BrowserUpdate;

(function (string $base): void {
    $root = $GLOBALS['gasparHome'].'/.gaspar';
    $file = "$root/work.json";
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    $action = $post && $path === '/gaspar-etapa';
    $view = $path === '/gaspar-progresso' && PHP_SAPI !== 'cli';
    $read = static function () use ($file, $root): ?array {
        clearstatcache(true);
        if (! is_file($file)) {
            return null;
        }
        $job = json_decode(file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
        $slot = is_file("$root/active") ? trim(file_get_contents("$root/active")) : null;

        return $job['source'] === $slot && $job['until'] > time() ? $job : null;
    };
    $job = $read();
    if (! $action && ! $view) {
        if ($job['maintenance'] ?? false) {
            gasparStop('Gaspar em manutenção. Tente novamente em instantes.');
        }
        return;
    }
    $local = PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    if (! $local && ! in_array($_SERVER['HTTPS'] ?? '', ['on', '1'], true) && ($_SERVER['SERVER_PORT'] ?? '') != 443) {
        gasparStop('Use o endereço seguro do Gaspar.', 403);
    }
    $ticket = $_POST['ticket'] ?? '';
    if (! $job || ($post && (! is_string($ticket) || ! preg_match('/^[a-f0-9]{64}$/D', $ticket)
        || ! hash_equals($job['ticket'], hash('sha256', $ticket))))) {
        gasparStop('Operação encerrada ou expirada. Consulte o histórico e confira a versão ativa.', 403);
    }
    if ($view) {
        require __DIR__.'/browser-progress.php';
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $lock = fopen("$root/update.lock", 'c');
    if (! flock($lock, LOCK_EX | LOCK_NB) || (($job['maintenance'] || $job['phase'] === 'pause')
        && ! flock($GLOBALS['gasparAccess'], LOCK_EX | LOCK_NB))) {
        http_response_code(409);
        exit('{"busy":true}');
    }
    if ($job !== $read()) {
        gasparStop('Operação alterada. Confira a versão instalada.', 409);
    }
    ignore_user_abort(true);
    try {
        foreach (['Release', 'BrowserInstallation', 'BrowserUpdate', 'LocalData', 'HostedDatabase', 'DatabaseCopy', 'CodeArchive'] as $class) {
            require_once "$base/app/Updates/$class.php";
        }
        echo json_encode(BrowserUpdate::advance($job, $base), JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['error' => get_class($e) === RuntimeException::class ? $e->getMessage()
            : 'Falha durante a preparação. Confira a configuração, o espaço disponível e o histórico antes de repetir.']);
    }
    exit;
})(dirname(__DIR__));
