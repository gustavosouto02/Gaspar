<?php

namespace App\Filament\Resources\UserResource\Pages\Concerns;

use App\Notifications\UserAccessNotification;
use App\Support\InitialAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Throwable;

/**
 * Ações da tela do usuário para entregar o acesso inicial: gerar nova senha provisória
 * e exibir a mensagem (com link) pronta para copiar ou enviar por e-mail.
 */
trait HasInitialAccessActions
{
    /** Senha provisória recém-gerada, mantida só enquanto a janela está aberta. */
    public ?string $temporaryPassword = null;

    protected function resetPasswordAction(): Action
    {
        return Action::make('resetPassword')
            ->label('Gerar nova senha provisória')
            ->icon('heroicon-o-key')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('A senha atual deixará de funcionar e o usuário terá de definir uma nova no próximo acesso.')
            ->action(function () {
                $this->temporaryPassword = InitialAccess::reset($this->getRecord());
                $this->replaceMountedAction('accessMessage');
            });
    }

    protected function accessMessageAction(): Action
    {
        return Action::make('accessMessage')
            ->label('Mensagem de acesso')
            ->modalHeading('Acesso do usuário')
            ->modalContent(fn () => view('filament.resources.user-resource.access-message', [
                'message' => $this->temporaryPassword
                    ? InitialAccess::message($this->getRecord(), $this->temporaryPassword)
                    : '',
            ]))
            ->modalSubmitActionLabel('Enviar por e-mail')
            ->modalCancelActionLabel('Fechar')
            // Só abre via resetPassword/cadastro: o botão fica oculto, mas a ação precisa existir
            ->extraAttributes(['class' => 'hidden'])
            ->action(function () {
                // O limite de 30 s do PHP web não é capturável: dá folga para o SMTP falhar com erro tratável
                if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) {
                    set_time_limit(60);
                }

                try {
                    $this->getRecord()->notify(new UserAccessNotification($this->temporaryPassword));

                    Notification::make()->title('E-mail enviado para '.$this->getRecord()->email)->success()->send();
                } catch (Throwable $e) {
                    report($e);

                    Notification::make()
                        ->title('Não foi possível enviar o e-mail')
                        ->body('Verifique a Configuração de E-mail ou copie a mensagem e envie manualmente.')
                        ->danger()
                        ->send();
                }
            })
            ->after(fn () => $this->temporaryPassword = null);
    }
}
