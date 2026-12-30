<?php

namespace App\Policies;

use App\Models\CustomRecord;
use App\Models\User;

class CustomRecordPolicy
{
    use AuthorizesCadastro;

    /**
     * Todos os usuários autenticados veem a lista e cada registro.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, CustomRecord $customRecord): bool
    {
        return true;
    }

    /**
     * Sem saber o cadastro, basta ser Administrador ou Gestor de algum. A conferência exata,
     * do cadastro escolhido, é feita pelas páginas de criação.
     */
    public function create(User $user): bool
    {
        return $this->managesCadastro($user, null) || $user->managedRecordTypes()->exists();
    }

    /**
     * Editar, excluir e restaurar: Administrador ou Gestor do cadastro do registro.
     * Ser o criador não basta.
     */
    public function update(User $user, CustomRecord $customRecord): bool
    {
        return $this->managesCadastro($user, $customRecord->custom_record_type_id);
    }

    public function delete(User $user, CustomRecord $customRecord): bool
    {
        return $this->managesCadastro($user, $customRecord->custom_record_type_id);
    }

    public function restore(User $user, CustomRecord $customRecord): bool
    {
        return $this->managesCadastro($user, $customRecord->custom_record_type_id);
    }

    public function forceDelete(User $user, CustomRecord $customRecord): bool
    {
        return $this->managesCadastro($user, $customRecord->custom_record_type_id);
    }
}
