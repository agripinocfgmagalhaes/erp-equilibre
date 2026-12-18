<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Servico;
use Illuminate\Auth\Access\HandlesAuthorization;

class ServicoPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Servico');
    }

    public function view(AuthUser $authUser, Servico $servico): bool
    {
        return $authUser->can('View:Servico');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Servico');
    }

    public function update(AuthUser $authUser, Servico $servico): bool
    {
        return $authUser->can('Update:Servico');
    }

    public function delete(AuthUser $authUser, Servico $servico): bool
    {
        return $authUser->can('Delete:Servico');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:Servico');
    }

    public function restore(AuthUser $authUser, Servico $servico): bool
    {
        return $authUser->can('Restore:Servico');
    }

    public function forceDelete(AuthUser $authUser, Servico $servico): bool
    {
        return $authUser->can('ForceDelete:Servico');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Servico');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Servico');
    }

    public function replicate(AuthUser $authUser, Servico $servico): bool
    {
        return $authUser->can('Replicate:Servico');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Servico');
    }

}