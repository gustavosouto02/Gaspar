<?php

namespace App\Policies;

use App\Enums\UserRoleEnum;
use App\Models\CustomRecordType;
use App\Models\User;

/**
 * Regra dos cadastros: qualquer conteúdo só é criado, editado ou excluído pelo Administrador
 * ou por quem foi designado Gestor daquele cadastro. Ver e listar continua livre.
 */
trait AuthorizesCadastro
{
    protected function managesCadastro(User $user, CustomRecordType|string|null $cadastro): bool
    {
        return $user->user_role === UserRoleEnum::ADMIN || $user->managesRecordType($cadastro);
    }
}
