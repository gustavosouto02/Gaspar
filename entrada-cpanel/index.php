<?php

// Entrada opcional para domínios cuja raiz pública é fixa no cPanel.
$dir = __DIR__;
while (basename($dir) !== 'public_html' && dirname($dir) !== $dir) {
    $dir = dirname($dir);
}
$gaspar = dirname($dir).'/gaspar-novo/gaspar';
if (basename($dir) !== 'public_html' || realpath($gaspar) !== $gaspar
    || ! is_file($gaspar.'/bootstrap/release.pub') || ! is_file($gaspar.'/release.json')) {
    http_response_code(503);
    exit('Confira a pasta privada gaspar-novo/gaspar e o ZIP oficial.');
}

require $gaspar.'/public/index.php';
