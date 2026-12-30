<?php

namespace App\Filament\Resources\CustomRecordResource\Pages;

use App\Filament\Resources\CustomRecordResource;
use App\Enums\UserRoleEnum;
use App\Models\CustomRecordType;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

use Livewire\Attributes\Url;

class CreateCustomRecord extends CreateRecord
{
    protected static string $resource = CustomRecordResource::class;

    #[Url]
    public ?string $type_id = null;

    /**
     * Só o Administrador ou o Gestor do cadastro escolhido cria registros nele.
     */
    private function authorizeCadastro(): string
    {
        $typeId = $this->type_id ?? request()->query('type_id');
        $user = auth()->user();
        $type = $typeId ? CustomRecordType::find($typeId) : null;

        abort_unless($type && $user && ($user->user_role === UserRoleEnum::ADMIN || $user->managesRecordType($type)), 403);

        return $type->getKey();
    }

    public function mount(): void
    {
        $this->authorizeCadastro();

        parent::mount();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['custom_record_type_id'] = $this->authorizeCadastro();
        $data['created_by'] = auth()->id();
        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index', ['type_id' => $this->record->custom_record_type_id]);
    }
}
