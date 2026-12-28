<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\DemandByProcessChart;
use App\Filament\Widgets\DemandSLAChart;
use App\Filament\Widgets\DemandStatsWidget;
use App\Filament\Widgets\GeneralStatsOverview;
use App\Filament\Widgets\ValueChainWidget;
use App\Http\Controllers\InstaladorController;
use App\Updates\BrowserInstallation;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Wizard\Step;
use Filament\Pages\Dashboard as BaseDashboard;

class ControlPanel extends BaseDashboard
{
    protected static string $routePath = 'painel-de-controle';

    protected static ?string $slug = 'painel-de-controle';

    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-bar';

    protected static ?string $navigationLabel = 'Painel de Controle';

    protected static ?string $title = 'Painel de Controle';

    protected static ?int $navigationSort = -1;

    public function getWidgets(): array
    {
        return [
            DemandStatsWidget::class,
            GeneralStatsOverview::class,
            DemandByProcessChart::class,
            DemandSLAChart::class,
            ValueChainWidget::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->uninstallAction(),
        ];
    }

    /**
     * Desinstalação com três confirmações e a senha do administrador no meio.
     */
    protected function uninstallAction(): Action
    {
        return Action::make('uninstall')
            ->label('Desinstalar sistema')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(fn (): bool => InstaladorController::uninstallAvailable(BrowserInstallation::home(), is_file(base_path('.managed'))) && (bool) auth()->user()?->isAdmin())
            ->modalHeading('Desinstalar o Gaspar')
            ->modalSubmitAction(fn ($action) => $action->label('Desinstalar definitivamente')->color('danger'))
            ->steps([
                Step::make('Atenção')
                    ->schema([
                        Placeholder::make('warning')
                            ->label('Tem certeza?')
                            ->content(fn (): string => 'Serão apagados o banco de dados, os usuários, processos, demandas, anexos e todos os arquivos do sistema no servidor.'
                                .(BrowserInstallation::home() !== null ? ' Também serão apagadas as versões anteriores, os backups de cada atualização e o conteúdo de todos os bancos usados.' : '')
                                .' Não há como desfazer.'),
                        Checkbox::make('confirm_understood')
                            ->label('Entendi o que será apagado')
                            ->accepted(),
                    ]),
                Step::make('Senha')
                    ->schema([
                        TextInput::make('password')
                            ->label('Digite sua senha novamente')
                            ->password()
                            ->autocomplete('current-password')
                            ->required()
                            ->rule('current_password'),
                    ]),
                Step::make('Última chance')
                    ->schema([
                        Placeholder::make('last_warning')
                            ->label('Tem certeza absoluta?')
                            ->content('Ao clicar em "Desinstalar definitivamente", o sistema será apagado imediatamente.'),
                        Checkbox::make('confirm_final')
                            ->label('Sim, quero desinstalar o sistema')
                            ->accepted(),
                    ]),
            ])
            ->action(function (): void {
                abort_unless((bool) auth()->user()?->isAdmin(), 403);

                session()->put(InstaladorController::UNINSTALL_AUTHORIZATION_KEY, [
                    'user_id' => auth()->id(),
                    'expires_at' => now()->addMinute()->getTimestamp(),
                ]);

                $this->redirect(route('desinstalar.executar'));
            });
    }
}
