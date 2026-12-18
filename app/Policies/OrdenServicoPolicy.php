<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\OrdenServico;
use Illuminate\Auth\Access\HandlesAuthorization;

class OrdenServicoPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:OrdenServico');
    }

    public function view(AuthUser $authUser, OrdenServico $ordenServico): bool
    {
        return $authUser->can('View:OrdenServico');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:OrdenServico');
    }

    public function update(AuthUser $authUser, OrdenServico $ordenServico): bool
    {
        return $authUser->can('Update:OrdenServico');
    }

    public function delete(AuthUser $authUser, OrdenServico $ordenServico): bool
    {
        return $authUser->can('Delete:OrdenServico');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:OrdenServico');
    }

    public function restore(AuthUser $authUser, OrdenServico $ordenServico): bool
    {
        return $authUser->can('Restore:OrdenServico');
    }

    public function forceDelete(AuthUser $authUser, OrdenServico $ordenServico): bool
    {
        return $authUser->can('ForceDelete:OrdenServico');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:OrdenServico');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:OrdenServico');
    }

    public function replicate(AuthUser $authUser, OrdenServico $ordenServico): bool
    {
        return $authUser->can('Replicate:OrdenServico');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:OrdenServico');
    }

}