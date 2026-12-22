<?php

namespace App\Services;

use App\Enums\FieldPermissionEnum;
use App\Enums\UserRoleEnum;
use App\Models\CustomEntity;
use App\Models\CustomField;
use App\Models\Demand;
use App\Models\FieldPermission;
use App\Models\ProcessMember;
use App\Models\ProcessStatus;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Resolve a permissão efetiva de cada campo do processo para uma situação
 * e um usuário. Usuários fora do processo (exceto ADMIN, gestor autorizado
 * e participantes diretos da demanda) recebem a matriz de Leitores.
 * Sem linha configurada vale o padrão Somente leitura (READONLY);
 * ADMIN nunca fica abaixo de OPTIONAL.
 */
class FieldPermissionResolver
{
    /**
     * @return array<string, FieldPermissionEnum> mapa custom_field_id => permissão efetiva
     */
    public function resolve(CustomEntity $entity, ProcessStatus $status, User $user, ?Demand $demand = null): array
    {
        return $this->resolveFor($entity, $status, $user, $entity->fields()->get(), $demand);
    }

    /**
     * Mesma regra de resolve(), para um conjunto de campos informado (ex.: os
     * que a demanda preencheu e que já saíram do processo).
     *
     * @param  Collection<int, CustomField>  $fields
     * @return array<string, FieldPermissionEnum> mapa custom_field_id => permissão efetiva
     */
    public function resolveFor(CustomEntity $entity, ProcessStatus $status, User $user, Collection $fields, ?Demand $demand = null): array
    {
        $isAdmin = $user->user_role === UserRoleEnum::ADMIN;
        $isReader = ! $isAdmin && $this->isReader($entity, $user, $demand);

        $rows = FieldPermission::where('entity_id', $entity->id)
            ->where('process_status_id', $status->id)
            ->where('is_reader', $isReader)
            ->get()
            ->keyBy('custom_field_id');

        $permissions = [];

        foreach ($fields as $field) {
            $permission = $rows->get($field->id)?->permission ?? FieldPermissionEnum::READONLY;

            if ($isReader && $permission !== FieldPermissionEnum::HIDDEN) {
                $permission = FieldPermissionEnum::READONLY;
            }

            // ADMIN sempre recebe no mínimo OPTIONAL: nunca fica bloqueado pela matriz
            if ($isAdmin && $permission->rank() < FieldPermissionEnum::OPTIONAL->rank()) {
                $permission = FieldPermissionEnum::OPTIONAL;
            }

            $permissions[$field->id] = $permission;
        }

        return $permissions;
    }

    /**
     * Usuário fora do processo (não é membro, nem ADMIN, nem gestor autorizado
     * do processo/macroprocesso, nem participante direto da demanda).
     */
    public function isReader(CustomEntity $entity, User $user, ?Demand $demand = null): bool
    {
        if ($user->user_role === UserRoleEnum::ADMIN) {
            return false;
        }

        if (app(MoneyFieldVisibility::class)->canView($user, $entity)) {
            return false;
        }

        if ($demand !== null && (
            ! $demand->exists
            || $demand->requested_by === $user->id
            || $demand->created_by === $user->id
            || $demand->assigned_to === $user->id
            || ($demand->parent_demand_id !== null && $demand->parent?->assigned_to === $user->id)
        )) {
            return false;
        }

        return ! ProcessMember::where('entity_id', $entity->id)
            ->where('user_id', $user->id)
            ->exists();
    }

    /**
     * Permissões que cada campo pode assumir na situação para participantes
     * do processo não ADMIN (valor configurado ou fallback READONLY).
     *
     * @return array<string, array<FieldPermissionEnum>> mapa custom_field_id => permissões possíveis
     */
    public function possiblePermissions(CustomEntity $entity, ProcessStatus $status): array
    {
        $fields = $entity->fields()->get();

        $rows = FieldPermission::where('entity_id', $entity->id)
            ->where('process_status_id', $status->id)
            ->where('is_reader', false)
            ->get()
            ->keyBy('custom_field_id');

        $permissions = [];

        foreach ($fields as $field) {
            $permissions[$field->id] = [
                $rows->get($field->id)?->permission ?? FieldPermissionEnum::READONLY,
            ];
        }

        return $permissions;
    }
}
