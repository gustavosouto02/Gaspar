<?php

namespace App\Updates;

use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class LocalData
{
    public static function schema(): void
    {
        $ran = DB::table('migrations')->pluck('migration')->all();
        $expected = array_map(fn ($name) => basename($name, '.php'), glob(database_path('migrations/*.php')));
        Release::check(! array_diff($ran, $expected) && ! array_diff($expected, $ran), 'Histórico de migrações divergente na origem.');
    }

    public static function files(string $from, string $dest, bool $copy = false): void
    {
        Release::check(is_dir($from) && ! is_link($from), 'Armazenamento fora da pasta local.');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($from, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $file) {
            $path = $file->getPathname();
            $to = $dest.substr($path, strlen($from));
            Release::check(! $file->isLink(), 'Link inesperado nos dados locais.');
            if ($file->isDir()) {
                if ($copy && ! is_dir($to)) {
                    mkdir($to, 0750);
                }

                continue;
            }
            if ($copy) {
                Release::check(copy($path, $to), 'Falha na cópia dos dados locais.');
            }
            Release::check(is_file($to) && ! is_link($to) && hash_file('sha256', $path) === hash_file('sha256', $to),
                'Conteúdo do armazenamento divergente.');
        }
    }
}
