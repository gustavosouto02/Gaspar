<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy
{
    use AuthorizesCadastro;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $this->managesCadastro($user, Supplier::class);
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $this->managesCadastro($user, Supplier::class);
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $this->managesCadastro($user, Supplier::class);
    }

    public function deleteAny(User $user): bool
    {
        return $this->managesCadastro($user, Supplier::class);
    }

    public function restore(User $user, Supplier $supplier): bool
    {
        return $this->managesCadastro($user, Supplier::class);
    }

    public function restoreAny(User $user): bool
    {
        return $this->managesCadastro($user, Supplier::class);
    }

    public function forceDelete(User $user, Supplier $supplier): bool
    {
        return $this->managesCadastro($user, Supplier::class);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $this->managesCadastro($user, Supplier::class);
    }
}
