<?php

namespace App\Updates;

use App\Updates\BrowserInstallation as Install;
use ZipArchive;

/** Compactação solicitada pelo administrador. Restringe-se ao vendor assinado de uma versão substituída. */
final class CodeArchive
{
    public static function eligible(): ?string
    {
        $root = Install::state();
        $active = trim(file_get_contents("$root/active"));
        if (! preg_match('/^[a-f0-9]{16}$/D', $active) || ! is_file("$root/operations/$active/previous")) {
            return null;
        }
        $previous = trim(file_get_contents("$root/operations/$active/previous"));
        if ($previous !== 'initial' && ! preg_match('/^[a-f0-9]{16}$/D', $previous)) {
            return null;
        }
        foreach (file("$root/history.jsonl", FILE_IGNORE_NEW_LINES) as $line) {
            $item = json_decode($line, true);
            $id = $item['id'] ?? '';
            if (($item['status'] ?? '') !== 'Ativada' || ! preg_match('/^[a-f0-9]{16}$/D', $id)
                || $id === $active || $id === $previous) {
                continue;
            }
            $base = "$root/versions/$id";
            if (realpath($base) === $base && is_file("$base/.managed") && ! is_file("$base/.candidate")
                && ! is_file("$base/.archived") && realpath("$root/operations/$id") === "$root/operations/$id") {
                return $id;
            }
        }

        return null;
    }

    public static function batch(string $id, int &$offset): bool
    {
        Release::check(self::eligible() === $id, 'A seleção de versões mudou. Verifique o histórico.');
        $root = Install::state();
        $base = "$root/versions/$id";
        $inventory = Release::read($base, Install::key());
        $vendor = array_filter($inventory['files'], fn ($name) => str_starts_with($name, 'vendor/'), ARRAY_FILTER_USE_KEY);
        $batch = array_slice($vendor, $offset, 600, true);
        Release::check((bool) $batch, 'Esta versão não possui dependências para compactar.');
        $file = "$root/operations/$id/vendor-$offset.zip";
        $zip = new ZipArchive;
        if (! file_exists($file)) {
            $tmp = $file.'.'.bin2hex(random_bytes(8));
            Release::check($zip->open($tmp, ZipArchive::CREATE | ZipArchive::EXCL) === true, 'Falha ao preparar o arquivo privado.');
            foreach ($batch as $name => $hash) {
                Release::path($name);
                $source = "$base/$name";
                Release::check(realpath($source) === $source && is_file($source) && hash_file('sha256', $source) === $hash
                    && $zip->addFile($source, $name), 'Dependência alterada. Compactação interrompida.');
            }
            Release::check($zip->close() && chmod($tmp, 0600) && rename($tmp, $file), 'Não foi possível concluir o ZIP.');
        }
        Release::check(realpath($file) === $file && $zip->open($file, ZipArchive::RDONLY | ZipArchive::CHECKCONS) === true,
            'Não foi possível conferir a cópia das dependências.');
        foreach ($batch as $name => $hash) {
            Release::path($name);
            $data = $zip->getFromName($name);
            Release::check($data !== false && hash('sha256', $data) === $hash, 'A cópia das dependências divergiu.');
        }
        $zip->close();
        // Só libera o arquivo que continua idêntico ao conteúdo assinado e já arquivado.
        foreach ($batch as $name => $hash) {
            $source = "$base/$name";
            if (is_file($source)) {
                Release::check(realpath($source) === $source && hash_file('sha256', $source) === $hash && unlink($source),
                    'Não foi possível liberar uma dependência. O ZIP foi preservado.');
                $dir = dirname($source);
                while (str_starts_with($dir, "$base/vendor/") && @rmdir($dir)) {
                    $dir = dirname($dir);
                }
            }
        }
        $offset += count($batch);
        if ($offset < count($vendor)) {
            return false;
        }
        Install::put("$base/.archived", $inventory['tag']);

        return true;
    }
}
