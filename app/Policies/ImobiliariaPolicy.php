<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Imobiliaria;
use Illuminate\Auth\Access\HandlesAuthorization;

class ImobiliariaPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Imobiliaria');
    }

    public function view(AuthUser $authUser, Imobiliaria $imobiliaria): bool
    {
        return $authUser->can('View:Imobiliaria');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Imobiliaria');
    }

    public function update(AuthUser $authUser, Imobiliaria $imobiliaria): bool
    {
        return $authUser->can('Update:Imobiliaria');
    }

    public function delete(AuthUser $authUser, Imobiliaria $imobiliaria): bool
    {
        return $authUser->can('Delete:Imobiliaria');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:Imobiliaria');
    }

    public function restore(AuthUser $authUser, Imobiliaria $imobiliaria): bool
    {
        return $authUser->can('Restore:Imobiliaria');
    }

    public function forceDelete(AuthUser $authUser, Imobiliaria $imobiliaria): bool
    {
        return $authUser->can('ForceDelete:Imobiliaria');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Imobiliaria');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Imobiliaria');
    }

    public function replicate(AuthUser $authUser, Imobiliaria $imobiliaria): bool
    {
        return $authUser->can('Replicate:Imobiliaria');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Imobiliaria');
    }

}