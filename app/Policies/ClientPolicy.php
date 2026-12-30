<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;

class ClientPolicy
{
    use AuthorizesCadastro;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Client $client): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $this->managesCadastro($user, Client::class);
    }

    public function update(User $user, Client $client): bool
    {
        return $this->managesCadastro($user, Client::class);
    }

    public function delete(User $user, Client $client): bool
    {
        return $this->managesCadastro($user, Client::class);
    }
}
