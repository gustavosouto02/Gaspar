<?php

namespace App\Updates;

use RuntimeException;
use ZipArchive;

final class Release
{
    public const TAG = '/^v(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/D';

    public const DIRECTORIES = [
        'bootstrap/cache', 'storage/app/public', 'storage/app/private', 'storage/framework/cache/data',
        'storage/framework/sessions', 'storage/framework/views', 'storage/logs',
    ];

    public static function check(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new RuntimeException($message);
        }
    }

    public static function verify(string $json, string $signature, string $key): array
    {
        $public = base64_decode(trim($key), true);
        $sig = base64_decode(trim($signature), true);
        self::check(strlen((string) $public) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            && strlen((string) $sig) === SODIUM_CRYPTO_SIGN_BYTES
            && sodium_crypto_sign_verify_detached($sig, $json, $public), 'Assinatura inválida.');
        $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        self::check(($data['format'] ?? null) === 1 && preg_match(self::TAG, $data['tag'] ?? ''), 'Versão inválida.');

        return $data;
    }

    public static function read(string $base, string $key): array
    {
        return self::verify(file_get_contents("$base/release.json"), file_get_contents("$base/release.sig"), $key);
    }

    public static function path(string $name): void
    {
        self::check(! preg_match('~(^/|[\\\\:\x00-\x1f]|(^|/)\.{0,2}(/|$))~', $name)
            && ! preg_match('~^(?:\.env(?!\.example$)|\.managed|\.candidate|\.gaspar(?:/|$)|storage(?:/|$)|bootstrap/cache/|public/storage(?:/|$)|database/[^/]*\.sqlite|release\.(json|sig)$)~i', $name),
            'Caminho proibido no pacote.');
    }

    public static function audit(string $base, array $release): void
    {
        $offset = 0;
        self::auditBatch($base, $release, $offset, false);
    }

    public static function auditBatch(string $base, array $release, int &$offset, bool $limited = true): bool
    {
        $end = microtime(true) + 4;
        foreach (['artisan', 'vendor/autoload.php', 'public/index.php', 'bootstrap/access.php', 'bin/verify-update.php'] as $name) {
            self::check(isset($release['files'][$name]), "Distribuição incompleta ($name).");
        }
        foreach (array_slice($release['files'], $offset, $limited ? 3000 : null, true) as $name => $hash) {
            self::path($name);
            $path = "$base/$name";
            self::check(realpath($path) === $path && is_file($path) && hash_file('sha256', $path) === $hash,
                "Arquivo ausente ou alterado ($name).");
            $offset++;
            if ($limited && microtime(true) >= $end) {
                break;
            }
        }

        return $offset === count($release['files']);
    }

    // Apenas caminhos assinados são reconstruídos. Nunca sobrepor a instalação ativa.
    public static function stage(string $zipFile, string $source, string $target, string $key, string $tag): array
    {
        $zip = new ZipArchive;
        self::check($zip->open($zipFile, ZipArchive::RDONLY) === true, 'ZIP inválido.');
        $json = $zip->getFromName('gaspar/release.json');
        $sig = $zip->getFromName('gaspar/release.sig');
        $release = self::verify($json, $sig, $key);
        self::check($release['tag'] === $tag, 'Versão diferente da selecionada.');
        self::check(! file_exists($target) && mkdir($target, 0700), 'A pasta de destino precisa ser nova.');
        foreach (self::DIRECTORIES as $dir) {
            mkdir("$target/$dir", 0750, true);
        }
        file_put_contents("$target/release.json", $json);
        file_put_contents("$target/release.sig", $sig);
        foreach ($release['files'] as $name => $hash) {
            self::path($name);
            $dest = "$target/$name";
            if (! is_dir(dirname($dest))) {
                mkdir(dirname($dest), 0750, true);
            }
            $input = $zip->locateName("gaspar/$name") !== false
                ? $zip->getStream("gaspar/$name")
                : fopen("$source/$name", 'rb');
            self::check($input !== false && file_put_contents($dest, $input) !== false, 'Falha ao montar pacote.');
            fclose($input);
        }
        $zip->close();
        chmod("$target/artisan", 0750);
        self::audit($target, $release);

        return $release;
    }
}
