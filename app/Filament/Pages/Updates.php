<?php

namespace App\Filament\Pages;

use App\Updates\BrowserInstallation;
use App\Updates\BrowserDiagnostics;
use App\Updates\BrowserUpdate;
use App\Updates\CodeArchive;
use App\Updates\UpdateManager;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Throwable;

class Updates extends Page
{
    protected static ?string $slug = 'atualizacoes';

    protected static ?string $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static ?string $navigationGroup = 'Administração';

    protected static ?string $title = 'Atualizações';

    protected static string $view = 'filament.pages.updates';

    #[Locked]
    public ?array $plan = null;

    #[Locked]
    public ?string $version = null;

    #[Locked]
    public array $history = [];

    #[Locked]
    public ?string $ticket = null;

    #[Locked]
    public ?string $result = null;

    #[Locked]
    public array $diagnostics = [];

    /**
     * O item do menu é único e fica em Sistema; esta tela aparece nas abas dele.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function mount(UpdateManager $manager): void
    {
        abort_unless(static::canAccess(), 403);
        if (is_file(base_path('.managed'))) {
            $this->version = $manager->current();
            $this->history = $manager->history();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('compact')
                ->label('Compactar código antigo')
                ->color('gray')
                ->visible(fn () => BrowserInstallation::home() && CodeArchive::eligible() !== null)
                ->requiresConfirmation()
                ->modalDescription('Guarda as dependências assinadas de uma versão antiga em arquivos ZIP privados. A versão ativa, a anterior, os bancos, os anexos e os backups ficam intactos.')
                ->form([TextInput::make('password')->label('Confirme sua senha')->password()->required()->currentPassword()])
                ->action(function () {
                    abort_unless(static::canAccess() && BrowserInstallation::home(), 403);
                    try {
                        $this->ticket = BrowserUpdate::start(null, null, compact: true);
                    } catch (Throwable $e) {
                        $this->failure($e);
                    }
                }),
            Action::make('diagnose')
                ->label('Diagnóstico')
                ->color('gray')
                ->visible(fn () => (bool) BrowserInstallation::home())
                ->action(function (BrowserDiagnostics $diagnostics) {
                    abort_unless(static::canAccess() && BrowserInstallation::home(), 403);
                    $this->diagnostics = $diagnostics->inspect();
                }),
            Action::make('check')
                ->label('Verificar atualizações')
                ->visible(fn () => $this->version !== null)
                ->action(function (UpdateManager $manager) {
                    abort_unless(static::canAccess(), 403);
                    $this->plan = null;
                    $this->result = null;
                    $this->ticket = null;
                    try {
                        $this->plan = $manager->check();
                        if (! $this->plan) {
                            $this->result = 'Você já está na versão mais recente disponível.';
                        }
                    } catch (Throwable $e) {
                        $this->failure($e);
                    }
                }),
            Action::make('apply')
                ->label('Atualizar agora')
                ->visible(fn () => $this->plan !== null)
                ->requiresConfirmation()
                ->modalHeading(fn () => 'Instalar '.($this->plan['tag'] ?? ''))
                ->modalDescription('O sistema ficará em manutenção durante o backup e a validação. Suspenda tarefas externas e aguarde o fim da operação.')
                ->form([
                    TextInput::make('database')->label('Nome completo de um banco vazio no cPanel')
                        ->helperText('Adicione o mesmo usuário MySQL a esse banco com todos os privilégios. O anterior será mantido.')
                        ->visible(fn () => (bool) ($this->plan['needs_database'] ?? false))
                        ->required()->maxLength(64)->regex('/^[a-zA-Z0-9_-]+$/D'),
                    TextInput::make('password')->label('Confirme sua senha')->password()->required()->currentPassword(),
                ])
                ->action(function (UpdateManager $manager, array $data) {
                    abort_unless(static::canAccess() && $this->plan, 403);
                    try {
                        if (BrowserInstallation::home()) {
                            $this->ticket = app(BrowserInstallation::class)->stage($this->plan, $data['database'] ?? null);

                            return;
                        }
                        ignore_user_abort(true);
                        if (function_exists('set_time_limit')) {
                            @set_time_limit(0);
                        }
                        $manager->apply($this->plan['tag'], $this->plan['breaking']);
                        $this->redirect(static::getUrl());
                    } catch (Throwable $e) {
                        $this->failure($e);
                        $this->history = $manager->history();
                    }
                }),
        ];
    }

    private function failure(Throwable $e): void
    {
        report($e);
        $this->result = get_class($e) === \RuntimeException::class ? $e->getMessage() : 'Verifique a conexão e o log privado da instalação.';
    }
}
