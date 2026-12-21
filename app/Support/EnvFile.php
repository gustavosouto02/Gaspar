<?php

namespace App\Support;

class EnvFile
{
    /**
     * Grava chaves no .env: substitui as existentes (mesmo comentadas) e acrescenta as demais.
     */
    public static function update(array $data, ?string $path = null): bool
    {
        $path ??= app()->environmentFilePath();

        if (! file_exists($path)) {
            $examplePath = base_path('.env.example');

            if (! file_exists($examplePath) || ! copy($examplePath, $path)) {
                return false;
            }
        }

        $content = file_get_contents($path);

        foreach ($data as $key => $value) {
            // Quebra de linha em um valor criaria chaves novas no arquivo
            $value = str_replace(["\r", "\n"], '', (string) $value);

            // Aspas, barras, espaços, cerquilhas e cifrões só são lidos corretamente entre aspas
            $escaped = $value === '' || preg_match('/[\s#"\'\\\\$]/', $value)
                ? '"'.addcslashes($value, '"\\$').'"'
                : $value;

            $line = "{$key}={$escaped}";

            foreach (["/^{$key}=.*/m", "/^#\s*{$key}=.*/m"] as $pattern) {
                if (preg_match($pattern, $content)) {
                    // Callback para o preg não interpretar "$1" ou "\" presentes na senha
                    $content = preg_replace_callback($pattern, fn () => $line, $content);

                    continue 2;
                }
            }

            $content = rtrim($content, "\r\n").PHP_EOL.$line.PHP_EOL;
        }

        return file_put_contents($path, $content) !== false;
    }
}
