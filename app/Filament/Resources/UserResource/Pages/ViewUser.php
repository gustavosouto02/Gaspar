<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\Concerns\HasInitialAccessActions;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewUser extends ViewRecord
{
    use HasInitialAccessActions;

    protected static string $resource = UserResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // Logo após o cadastro: abre a mensagem de acesso com a senha provisória
        if ($password = session()->pull('initial_access_password')) {
            $this->temporaryPassword = $password;
            $this->mountAction('accessMessage');
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->resetPasswordAction(),
            $this->accessMessageAction(),
            Actions\EditAction::make(),
        ];
    }
}
