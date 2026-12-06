<?php

namespace App\Filament\Resources\CustomEntityResource\RelationManagers;

use App\Enums\FieldPermissionEnum;
use App\Enums\UserRoleEnum;
use App\Filament\Resources\Concerns\SwitchesSystematizationMode;
use App\Filament\Resources\CustomEntityResource\Pages\EditCustomEntity;
use App\Filament\Resources\CustomEntityResource\Pages\ViewCustomEntity;
use App\Models\FieldPermission;
use App\Models\ProcessRole;
use App\Services\ProcessVersioningService;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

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
     * Papel selecionado no topo (null = "Todos os papéis", a linha genérica)
     */
    public ?string $roleId = null;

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

    /** Só o contexto de edição grava, e apenas enquanto a estrutura da versão está liberada */
    public function isReadOnly(): bool
    {
        return ! $this->isOnEditPage() || $this->isLocked;
    }

    protected function isOnEditPage(): bool
    {
        return is_a($this->getPageClass(), EditCustomEntity::class, true);
    }

    /** Versão com demandas (ou antiga) */
    public function getIsLockedProperty(): bool
    {
        return app(ProcessVersioningService::class)->isStructureLocked($this->getOwnerRecord());
    }

    public function getLockedMessageProperty(): ?string
    {
        return app(ProcessVersioningService::class)->lockedMessage($this->getOwnerRecord());
    }

    /**
     * Trocar o papel recarrega a grade daquele papel
     */
    public function updatedRoleId($value): void
    {
        $this->roleId = $value === '' ? null : $value;

        $this->loadMatrix();
    }

    /**
     * Alterações não salvas não podem ficar na grade como se estivessem gravadas. Quem encerra
     * a edição sem clicar em "Salvar Permissões" é avisado do que foi descartado.
     */
    protected function afterSystematizationModeChange(): void
    {
        if ($this->matrix !== $this->storedMatrix()) {
            Notification::make()
                ->title('Alterações de permissões descartadas')
                ->body('A grade tinha alterações não salvas. Use "Salvar Permissões" antes de concluir a edição.')
                ->warning()
                ->send();
        }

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

    public function getRolesProperty()
    {
        return ProcessRole::orderBy('name')->pluck('name', 'id');
    }

    public function getPermissionOptionsProperty(): array
    {
        return FieldPermissionEnum::options();
    }

    protected function loadMatrix(): void
    {
        $this->matrix = $this->storedMatrix();
    }

    /**
     * A grade como está gravada, para o papel selecionado
     *
     * @return array<string, array<string, string>>
     */
    protected function storedMatrix(): array
    {
        $rows = FieldPermission::where('entity_id', $this->getOwnerRecord()->id)
            ->when(
                $this->roleId,
                fn ($q) => $q->where('process_role_id', $this->roleId),
                fn ($q) => $q->whereNull('process_role_id'),
            )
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
     * Salva a grade do papel selecionado em lote
     */
    public function save(): void
    {
        abort_unless(static::isAdmin() && $this->isOnEditPage(), 403);

        // Garantia no servidor: com a estrutura travada nada é gravado
        if ($this->isLocked) {
            Notification::make()
                ->title('Permissões travadas')
                ->body($this->lockedMessage)
                ->danger()
                ->send();

            return;
        }

        DB::transaction(function () {
            foreach ($this->matrix as $fieldId => $byStatus) {
                foreach ($byStatus as $statusId => $permission) {
                    $keys = [
                        'entity_id' => $this->getOwnerRecord()->id,
                        'custom_field_id' => $fieldId,
                        'process_status_id' => $statusId,
                        'process_role_id' => $this->roleId,
                    ];

                    FieldPermission::updateOrCreate(
                        $keys,
                        ['permission' => $permission ?: FieldPermissionEnum::READONLY->value]
                    );
                }
            }
        });

        Notification::make()
            ->title('Permissões de campos salvas com sucesso!')
            ->success()
            ->send();
    }
}
