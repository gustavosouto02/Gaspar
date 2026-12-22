<?php

namespace App\Console\Commands;

use App\Updates\UpdateManager;
use Illuminate\Console\Command;
use Throwable;

class UpdateGaspar extends Command
{
    protected $signature = 'gaspar:update {tag?} {--apply} {--dry-run} {--breaking} {--local=} {--full}';

    protected $description = 'Consulta, ensaia ou aplica uma versão assinada do Gaspar';

    public function handle(UpdateManager $manager): int
    {
        try {
            $this->info('Ativa: '.$manager->current());
            if (! $this->argument('tag')) {
                $this->info('Disponível: '.($manager->check()['tag'] ?? 'nenhuma'));

                return self::SUCCESS;
            }

            $dry = $this->option('dry-run');
            if ($dry === $this->option('apply')) {
                $this->error('Escolha --dry-run para ensaiar ou --apply para ativar.');

                return self::INVALID;
            }
            $manager->apply($this->argument('tag'), $this->option('breaking'), $this->option('local'), $this->option('full'), $dry);
            $this->info($dry ? 'Ensaio aprovado. A versão ativa foi preservada.' : 'Atualização ativada.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            $this->error(get_class($e) === \RuntimeException::class ? $e->getMessage() : 'Falha na atualização. Consulte o log privado.');

            return self::FAILURE;
        }
    }
}
