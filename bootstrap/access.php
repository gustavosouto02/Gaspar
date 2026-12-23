<?php

// Cada requisição e cada processo Artisan mantêm a trava até o encerramento.
// Em instalações simples não há diretório de controle.
$versionDir = dirname(__DIR__);
if (isset($GLOBALS['gasparHome'])) {
    require __DIR__.'/browser-work.php';
}
if (! isset($GLOBALS['gasparHome']) && is_file($versionDir.'/.managed')) {
    $GLOBALS['gasparExternalDatabase'] = getenv('DB_DATABASE') !== false || isset($_SERVER['DB_DATABASE']) || isset($_ENV['DB_DATABASE']);
    $root = dirname($versionDir, 2);
    $GLOBALS['gasparAccess'] = fopen($root.'/access.lock', 'r+');
    clearstatcache(true);
    if (! $GLOBALS['gasparAccess'] || ! flock($GLOBALS['gasparAccess'], LOCK_SH | LOCK_NB)
        || realpath($root.'/current') !== $versionDir) {
        http_response_code(503);
        echo 'Gaspar em manutenção. Tente novamente em instantes.';
        exit(1);
    }
}
