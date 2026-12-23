<?php

use App\Updates\Release;

require __DIR__.'/../app/Updates/Release.php';

if (($argv[1] ?? '') === 'keygen') {
    $path = $argv[2] ?? '';
    Release::check(str_starts_with($path, '/') && is_dir(dirname($path))
        && ! str_starts_with(realpath(dirname($path)).'/', dirname(__DIR__).'/'), 'Use um caminho absoluto fora do projeto.');
    umask(0077);
    $pair = sodium_crypto_sign_keypair();
    $file = fopen($path, 'x');
    Release::check($file && fwrite($file, base64_encode(sodium_crypto_sign_secretkey($pair))) === 88, 'Não foi possível criar a chave.');
    fclose($file);
    echo base64_encode(sodium_crypto_sign_publickey($pair)).PHP_EOL;
    exit;
}

[, $tree, $commit, $tag] = $argv;
$tree = realpath($tree);
$key = base64_decode(trim(file_get_contents(getenv('GASPAR_SIGNING_KEY') ?: throw new RuntimeException('Defina GASPAR_SIGNING_KEY.'))), true);
$public = base64_encode(sodium_crypto_sign_publickey_from_secretkey($key));
Release::check((bool) preg_match(Release::TAG, $tag), 'Tag inválida.');
$out = dirname(__DIR__)."/dist/$tag";
Release::check(! file_exists($out) && mkdir($out, 0700, true), 'Destino já existe.');
$sign = function (string $name, array $data) use ($out, $key) {
    $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    Release::check(file_put_contents("$out/$name.json", $json) === strlen($json)
        && file_put_contents("$out/$name.sig", base64_encode(sodium_crypto_sign_detached($json, $key))) === 88, 'Falha ao assinar arquivos.');
};
// Chave pública fixada no pacote, coberta pelo inventário assinado.
Release::check(file_put_contents("$tree/bootstrap/release.pub", $public.PHP_EOL) !== false, 'Falha ao incluir a chave pública.');
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS)) as $item) {
    $name = substr($item->getPathname(), strlen($tree) + 1);
    if (str_starts_with($name, 'bootstrap/cache/') || str_starts_with($name, 'storage/')) {
        continue;
    }
    Release::path($name);
    $files[$name] = hash_file('sha256', $item->getPathname());
}
ksort($files);
$release = ['format' => 1, 'tag' => $tag, 'commit' => $commit, 'files' => $files];
Release::audit($tree, $release);
$sign('release', $release);
$package = function (string $name, array $entries, bool $full) use ($tree, $out) {
    $zip = new ZipArchive;
    Release::check($zip->open("$out/$name", ZipArchive::CREATE | ZipArchive::EXCL) === true, 'Erro ao criar ZIP.');
    if ($full) {
        foreach (Release::DIRECTORIES as $dir) {
            $zip->addEmptyDir("gaspar/$dir");
        }
    }
    foreach (['release.json', 'release.sig'] as $meta) {
        $zip->addFile("$out/$meta", "gaspar/$meta");
    }
    foreach ($entries as $path => $hash) {
        Release::check($zip->addFile("$tree/$path", "gaspar/$path"), 'Falha no ZIP.');
    }
    Release::check($zip->close(), 'Erro ao fechar ZIP.');

    return ['name' => $name, 'sha256' => hash_file('sha256', "$out/$name"), 'size' => filesize("$out/$name")];
};
$manifest = ['format' => 1, 'tag' => $tag, 'commit' => $commit, 'breaking' => getenv('GASPAR_BREAKING') === '1',
    'full' => $package("gaspar-$tag.zip", $files, true), 'sources' => []];
foreach (array_slice($argv, 4) as $dir) {
    $old = Release::read($dir, $public);
    $from = $old['tag'];
    Release::check(version_compare(substr($tag, 1), substr($from, 1), '>'), 'Origem inválida.');
    foreach ($old['files'] as $path => $hash) {
        if (str_starts_with($path, 'database/migrations/')) {
            Release::check(($files[$path] ?? null) === $hash, "Migração anterior removida ou alterada ($path).");
        }
    }
    $new = array_diff_assoc($files, $old['files']);
    $manifest['sources'][$from] = [
        'inventory' => hash_file('sha256', "$dir/release.json"),
        'delta' => $package("gaspar-$from-para-$tag.zip", $new, false),
    ];
    echo "$from → $tag: ".count($new)." arquivos\n";
}
$sign('manifest', $manifest);
echo "Arquivos assinados em $out\nChave pública: $public\n";
