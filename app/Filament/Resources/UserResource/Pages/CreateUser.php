<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Support\InitialAccess;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** Senha provisória gerada para o usuário recém-criado. */
    private string $temporaryPassword;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->temporaryPassword = InitialAccess::generatePassword();

        $data['password'] = $this->temporaryPassword;
        $data['must_change_password'] = true;

        return $data;
    }

    protected function afterCreate(): void
    {
        // A tela do usuário abre a janela com a mensagem de acesso
        session()->flash('initial_access_password', $this->temporaryPassword);
    }

    protected function getRedirectUrl(): string
    {
        return UserResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
