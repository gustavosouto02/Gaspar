<?php

use App\Updates\Release;

function gasparStop(string $message, int $code = 503): never
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    exit($message);
}

function gasparHostedBase(string $home, string $state): string
{
    $GLOBALS['gasparHome'] = $home;
    $GLOBALS['gasparExternalDatabase'] = getenv('DB_DATABASE') !== false || isset($_SERVER['DB_DATABASE']) || isset($_ENV['DB_DATABASE']);
    if (! function_exists('sodium_crypto_sign_verify_detached') || ! class_exists(ZipArchive::class)
        || ! extension_loaded('pdo_mysql') || ! function_exists('flock')) {
        gasparStop('Confira no cPanel as extensões PHP sodium, zip e pdo_mysql e o bloqueio de arquivos.');
    }
    if (! is_file("$home/bootstrap/release.pub") || ! is_file("$home/release.json") || ! is_file("$home/release.sig")) {
        gasparStop('Pacote incompleto. Extraia o ZIP oficial em uma pasta nova.');
    }
    if (! is_dir($state) && ! @mkdir($state, 0700) && ! is_dir($state)) {
        gasparStop('O Gaspar precisa de permissão para gravar na pasta privada.');
    }
    $lock = $GLOBALS['gasparAccess'] = @fopen("$state/access.lock", 'c');
    if (! $lock || ! flock($lock, LOCK_SH | LOCK_NB)) {
        gasparStop('Gaspar em manutenção. Tente novamente em instantes.');
    }
    clearstatcache(true);
    $activation = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) === '/gaspar-ativar';
    $initial = ! is_file("$state/active");
    // O assistente terminou, mas a queda veio antes do registro final. Só vale para instalação nova:
    // uma adoção sempre grava o histórico antes de ativar.
    if (is_file("$home/.managed-installed") && is_file("$home/storage/app/installed.txt") && is_file("$home/.env")
        && ! is_file("$state/history.jsonl") && ($initial || ! is_file("$home/.managed"))) {
        if (! is_file("$home/.managed")) {
            file_put_contents("$home/.managed", 'browser');
        }
        if ($initial) {
            file_put_contents("$state/active", 'initial');
        }
        @unlink("$state/fresh");
        $initial = false;
    }
    // Pacote assinado recém-extraído: segue para o assistente de instalação. A marca preserva o modo
    // depois que o .env automático é criado. Dados copiados de outra instalação nunca entram aqui.
    if ($initial && ! is_file("$home/.managed") && ! is_file("$home/storage/app/installed.txt")
        && ! is_file("$home/.managed-installed") && (is_file("$state/fresh") || ! is_file("$home/.env"))) {
        if (! is_file("$state/fresh")) {
            @file_put_contents("$state/fresh", 'fresh');
        }
        $GLOBALS['gasparFresh'] = true;
        if (PHP_SAPI !== 'cli') {
            gasparAsset($home);
        }

        return $home;
    }
    if ($initial && is_file("$home/.managed")) {
        gasparStop('Registro da versão ativa ausente. Restaure a pasta .gaspar do backup.');
    }
    $slot = $initial ? 'initial' : trim(file_get_contents("$state/active"));
    if ($slot !== 'initial' && ! preg_match('/^[a-f0-9]{16}$/D', $slot)) {
        gasparStop('Registro da versão inválido. Restaure o backup.');
    }
    $base = $slot === 'initial' ? $home : "$state/versions/$slot";
    if (! $initial && (! is_file("$base/.managed") || ! is_file("$base/.env")
        || ! is_file("$base/storage/app/installed.txt") || ! is_file("$base/.managed-installed"))) {
        gasparStop('Instalação incompleta. Restaure a pasta da versão ativa.');
    }
    if ($activation) {
        $ticket = $_POST['ticket'] ?? '';
        if ($initial || ! is_string($ticket) || ! preg_match('/^[a-f0-9]{64}$/D', $ticket)
            || ! is_file("$state/pending.json")) {
            gasparStop('Confirmação inválida.', 403);
        }
        $pending = json_decode(file_get_contents("$state/pending.json"), true);
        if (! hash_equals($pending['hash'] ?? '', hash('sha256', $ticket)) || ($pending['until'] ?? 0) < time()
            || ($pending['source'] ?? null) !== $slot || ! preg_match('/^[a-f0-9]{16}$/D', $pending['id'] ?? '')) {
            gasparStop('Confirmação expirada. Verifique a versão novamente.', 403);
        }
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            gasparStop('Há acessos em andamento. Aguarde e reenvie a confirmação.');
        }
        clearstatcache(true);
        if (trim(file_get_contents("$state/active")) !== $slot || ! is_file("$state/pending.json")
            || json_decode(file_get_contents("$state/pending.json"), true) !== $pending
            || ! rename("$state/pending.json", "$state/operations/{$pending['id']}/consumed.json")) {
            gasparStop('Versão alterada. Consulte o histórico.', 409);
        }
        $GLOBALS['gasparActivation'] = $pending + ['previous' => $base];
        $base = "$state/versions/{$pending['id']}";
    }
    if ($initial || $activation) {
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Conclua a preparação pelo navegador.\n");
            exit(1);
        }
        if (! is_file("$base/.env")) {
            gasparStop('Copie o .env da instalação atual para a pasta privada gaspar, junto de artisan, e siga o guia de instalação. Nenhum banco foi alterado.');
        }
        $GLOBALS['gasparSetup'] = true;
    } elseif (PHP_SAPI !== 'cli') {
        gasparAsset($base);
    }

    return $base;
}

// Serve apenas recursos estáticos conhecidos. Anexos nunca são executados como PHP.
function gasparAsset(string $base): void
{
    $path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0]);
    if (! str_starts_with($path, '/') || str_contains($path, "\0") || str_contains($path, '\\')
        || preg_match('~(?:^|/)\.~', $path)) {
        gasparStop('Endereço inválido.', 404);
    }
    $attachment = str_starts_with($path, '/storage/');
    $file = $attachment ? "$base/storage/app/public/".substr($path, 9) : "$base/public$path";
    if (! is_file($file) || realpath($file) !== $file) {
        if ($attachment) {
            gasparStop('Arquivo não encontrado.', 404);
        }
        return;
    }
    $type = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $static = ['css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'txt' => 'text/plain',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'];
    if (! $attachment && ! isset($static[$type])) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    if ($attachment) {
        $mime = mime_content_type($file);
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'], true)) {
            header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode(basename($file)));
            $mime = 'application/octet-stream';
        }
        header("Content-Security-Policy: sandbox; default-src 'none'");
        header('Cache-Control: private, no-store');
    } else {
        $mime = $static[$type];
        header('Cache-Control: no-cache');
    }
    header('Content-Type: '.$mime);
    header('Content-Length: '.filesize($file));
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        readfile($file);
    }
    exit;
}
