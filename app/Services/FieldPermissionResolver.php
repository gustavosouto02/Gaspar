<?php

namespace App\Services;

use App\Enums\FieldPermissionEnum;
use App\Enums\UserRoleEnum;
use App\Models\CustomEntity;
use App\Models\CustomField;
use App\Models\FieldPermission;
use App\Models\ProcessStatus;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Resolve a permissão efetiva de cada campo do processo para uma situação
 * e um usuário. Sem linha configurada vale o padrão Somente leitura
 * (READONLY); ADMIN nunca fica abaixo de OPTIONAL.
 */
class FieldPermissionResolver
{
    /**
     * @return array<string, FieldPermissionEnum> mapa custom_field_id => permissão efetiva
     */
    public function resolve(CustomEntity $entity, ProcessStatus $status, User $user): array
    {
        return $this->resolveFor($entity, $status, $user, $entity->fields()->get());
    }

    /**
     * Mesma regra de resolve(), para um conjunto de campos informado (ex.: os
     * que a demanda preencheu e que já saíram do processo).
     *
     * @param  Collection<int, CustomField>  $fields
     * @return array<string, FieldPermissionEnum> mapa custom_field_id => permissão efetiva
     */
    public function resolveFor(CustomEntity $entity, ProcessStatus $status, User $user, Collection $fields): array
    {
        $rows = FieldPermission::where('entity_id', $entity->id)
            ->where('process_status_id', $status->id)
            ->get()
            ->keyBy('custom_field_id');

        $isAdmin = $user->user_role === UserRoleEnum::ADMIN;

        $permissions = [];

        foreach ($fields as $field) {
            $permission = $rows->get($field->id)?->permission ?? FieldPermissionEnum::READONLY;

            // ADMIN sempre recebe no mínimo OPTIONAL: nunca fica bloqueado pela matriz
            if ($isAdmin && $permission->rank() < FieldPermissionEnum::OPTIONAL->rank()) {
                $permission = FieldPermissionEnum::OPTIONAL;
            }

            $permissions[$field->id] = $permission;
        }

        return $permissions;
    }

    /**
     * Permissões que cada campo pode assumir na situação, para qualquer
     * usuário não ADMIN (valor configurado ou fallback READONLY).
     *
     * @return array<string, array<FieldPermissionEnum>> mapa custom_field_id => permissões possíveis
     */
    public function possiblePermissions(CustomEntity $entity, ProcessStatus $status): array
    {
        $fields = $entity->fields()->get();

        $rows = FieldPermission::where('entity_id', $entity->id)
            ->where('process_status_id', $status->id)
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
