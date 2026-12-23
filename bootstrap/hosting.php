<?php

// O diretório público de entrada não muda. A seleção acontece antes de carregar o Laravel.
$home = dirname(__DIR__);
$state = "$home/.gaspar";
$base = $home;
$marker = "$home/.managed";
if (is_file("$home/.candidate")) {
    http_response_code(503);
    exit('Versão em preparação.');
}
if (is_dir($state) || (is_file($marker) && file_get_contents($marker) === 'browser')
    || (! is_file($marker) && is_file("$home/bootstrap/release.pub"))) {
    require_once "$home/bootstrap/host-entry.php";
    $base = gasparHostedBase($home, $state);
    if (isset($GLOBALS['gasparSetup']) && ! isset($GLOBALS['gasparActivation'])) {
        require __DIR__.'/browser-work.php';
    }
}

return $base;
