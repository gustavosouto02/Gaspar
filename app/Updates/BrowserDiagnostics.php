<?php

namespace App\Updates;

use Illuminate\Support\Facades\DB;
use Throwable;

final class BrowserDiagnostics
{
    /** Apenas para administradores. Nunca expor credenciais, caminhos ou mensagens do driver. */
    public function inspect(): array
    {
        $items = [];
        $check = static function (string $label, callable $run) use (&$items): void {
            try {
                $items[] = ['label' => $label, 'ok' => true, 'detail' => $run()];
            } catch (Throwable $e) {
                $items[] = ['label' => $label, 'ok' => false, 'detail' => get_class($e) === \RuntimeException::class
                    ? $e->getMessage() : 'Não foi possível verificar este item. Confira a configuração com o suporte.'];
            }
        };
        $check('PHP e extensões', static function () {
            $missing = array_filter(['sodium', 'zip', 'pdo_mysql', 'fileinfo', 'intl', 'mbstring'], fn ($name) => ! extension_loaded($name));
            Release::check(! $missing && PHP_VERSION_ID >= 80300 && function_exists('flock'),
                'Confira PHP 8.3 ou superior, bloqueio de arquivos e extensões. '.implode(', ', $missing));

            return PHP_VERSION.' · limite de execução informado pelo PHP de '.(ini_get('max_execution_time') ?: '0').' s';
        });
        $check('Instalação e anexos', static function () {
            BrowserInstallation::requirements();
            $state = BrowserInstallation::state();
            Release::check(BrowserInstallation::active() === base_path() && is_writable("$state/versions")
                && is_writable("$state/operations"), 'Verifique a permissão de gravação nas pastas privadas.');

            return 'Configuração, pastas e permissões conferidas.';
        });
        $check('Banco de dados', static function () {
            Release::check(! app(HostedDatabase::class)->pending(), 'O banco atual possui migrações pendentes.');
            app(DatabaseCopy::class)->checkSource();

            return 'MySQL '.DB::scalar('SELECT VERSION()').' · histórico conferido.';
        });
        $check('Armazenamento', static function () {
            $root = BrowserInstallation::state();
            $free = disk_free_space($root);
            Release::check($free !== false, 'Confira o espaço disponível no painel da hospedagem.');
            $slots = count(glob("$root/versions/*", GLOB_ONLYDIR));
            $count = count(Release::read(base_path(), BrowserInstallation::key())['files']);

            return "Cada versão tem cerca de $count arquivos de código. Há $slots pastas adicionais. ".
                'O disco informa '.number_format($free / 1073741824, 1, ',', '.').' GB livres. A cota de arquivos e espaço da conta pode ser menor.';
        });
        $check('GitHub e assinatura', static function () {
            $repo = app(Repository::class);
            $tag = $repo->latest();
            Release::check((bool) $tag, 'Não foi possível localizar uma versão pública.');
            $repo->manifest($tag, BrowserInstallation::key());

            return "Versão pública $tag com manifesto assinado.";
        });

        return $items;
    }
}
