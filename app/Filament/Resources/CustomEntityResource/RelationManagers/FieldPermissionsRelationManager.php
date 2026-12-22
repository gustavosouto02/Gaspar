<?php

namespace App\Filament\Resources\CustomEntityResource\RelationManagers;

use App\Enums\FieldPermissionEnum;
use App\Enums\UserRoleEnum;
use App\Filament\Resources\Concerns\SwitchesSystematizationMode;
use App\Filament\Resources\CustomEntityResource\Pages\EditCustomEntity;
use App\Filament\Resources\CustomEntityResource\Pages\ViewCustomEntity;
use App\Models\FieldPermission;
use App\Services\ProcessVersioningService;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Model;

/**
 * Aba "Permissões de Campos" da sistematização do processo. É uma grade (campo x situação),
 * não uma tabela do Filament: por isso usa view própria.
 */
class FieldPermissionsRelationManager extends RelationManager
{
    use SwitchesSystematizationMode;

    protected static string $relationship = 'fieldPermissions';

    protected static ?string $title = 'Permissões de Campos';

    protected static string $view = 'filament.resources.custom-entity-resource.relation-managers.field-permissions';

    /**
     * Público da matriz exibida ('participants' = participantes do processo, 'readers' = leitores)
     */
    public string $scope = 'participants';

    /**
     * matrix[custom_field_id][process_status_id] = permission (default: READONLY)
     *
     * @var array<string, array<string, string>>
     */
    public array $matrix = [];

    /** A aba só existe para o ADMIN, na edição e na visualização do processo */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return static::isAdmin()
            && (is_a($pageClass, EditCustomEntity::class, true) || is_a($pageClass, ViewCustomEntity::class, true));
    }

    protected static function isAdmin(): bool
    {
        return auth()->user()?->user_role === UserRoleEnum::ADMIN;
    }

    public function mount(): void
    {
        abort_unless(static::isAdmin(), 403);

        parent::mount();

        $this->loadMatrix();
    }

    /**
     * Só o ADMIN grava, em qualquer versão (vigente, rascunho, com demandas ou antiga): a alteração
     * vale para todas as versões do processo, então não depende de a estrutura estar liberada
     */
    public function isReadOnly(): bool
    {
        return ! static::isAdmin();
    }

    /** Trocar o público recarrega a matriz correspondente */
    public function updatedScope(mixed $value): void
    {
        $this->scope = $value === 'readers' ? 'readers' : 'participants';

        $this->loadMatrix();
    }

    public function isReaderScope(): bool
    {
        return $this->scope === 'readers';
    }

    /** Cada alteração já está gravada: a grade só volta a refletir o banco ao trocar de modo */
    protected function afterSystematizationModeChange(): void
    {
        $this->loadMatrix();
    }

    /** Campos do processo na ordem de field_order (pivô) */
    public function getFieldsProperty()
    {
        return $this->getOwnerRecord()->fields()->get();
    }

    /** Situações do processo na ordem de exibição, sem a Condicional (gateway) */
    public function getStatusesProperty()
    {
        return $this->getOwnerRecord()->processStatuses()->withoutConditional()->get();
    }

    public function getPermissionOptionsProperty(): array
    {
        return $this->isReaderScope()
            ? FieldPermissionEnum::readerOptions()
            : FieldPermissionEnum::options();
    }

    protected function loadMatrix(): void
    {
        $this->matrix = $this->storedMatrix();
    }

    /**
     * A grade como está gravada no banco (campo x situação) para o público selecionado
     *
     * @return array<string, array<string, string>>
     */
    protected function storedMatrix(): array
    {
        $rows = FieldPermission::where('entity_id', $this->getOwnerRecord()->id)
            ->where('is_reader', $this->isReaderScope())
            ->get();

        $matrix = [];

        foreach ($this->fields as $field) {
            foreach ($this->statuses as $status) {
                $row = $rows->first(
                    fn (FieldPermission $r) => $r->custom_field_id === $field->id
                        && $r->process_status_id === $status->id
                );

                $matrix[$field->id][$status->id] = $row?->permission?->value ?? FieldPermissionEnum::READONLY->value;
            }
        }

        return $matrix;
    }

    /**
     * Grava a célula assim que ela muda. $key é "campo.situação".
     * A grade chega do navegador: quem pode gravar e o pertencimento do
     * campo, da situação e do valor são conferidos aqui, e uma célula recusada volta ao gravado.
     */
    public function updatedMatrix(mixed $value, string $key): void
    {
        abort_unless(static::isAdmin(), 403);

        [$fieldId, $statusId] = array_pad(explode('.', $key, 2), 2, null);
        $permission = is_string($value) ? FieldPermissionEnum::tryFrom($value) : null;
        $allowed = array_keys($this->permissionOptions);

        if (! $permission
            || ! in_array($permission->value, $allowed, true)
            || ! $this->fields->contains('id', $fieldId)
            || ! $this->statuses->contains('id', $statusId)) {
            $this->loadMatrix();

            return;
        }

        app(ProcessVersioningService::class)->syncFieldPermission(
            $this->getOwnerRecord(),
            $fieldId,
            $statusId,
            $this->isReaderScope(),
            $permission,
        );

        Notification::make()
            ->title('Permissão salva em todas as versões')
            ->success()
            ->duration(2000)
            ->send();
    }
}
