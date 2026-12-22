<?php

namespace App\Filament\Pages;

use App\Updates\UpdateManager;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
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
            Action::make('check')
                ->label('Verificar atualizações')
                ->visible(fn () => $this->version !== null)
                ->action(function (UpdateManager $manager) {
                    abort_unless(static::canAccess(), 403);
                    $this->plan = null;
                    try {
                        $this->plan = $manager->check();
                        if (! $this->plan) {
                            Notification::make()->info()->title('Nenhuma versão mais recente disponível.')->send();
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
                ->form([TextInput::make('password')->label('Confirme sua senha')->password()->required()->currentPassword()])
                ->action(function (UpdateManager $manager) {
                    abort_unless(static::canAccess() && $this->plan, 403);
                    try {
                        ignore_user_abort(true);
                        set_time_limit(0);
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
        Notification::make()->danger()->persistent()->title('Operação interrompida')
            ->body(get_class($e) === \RuntimeException::class ? $e->getMessage() : 'Verifique a conexão e o log privado da instalação.')
            ->send();
    }
}
