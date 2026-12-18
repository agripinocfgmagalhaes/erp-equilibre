<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Medicao;
use Illuminate\Auth\Access\HandlesAuthorization;

class MedicaoPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Medicao');
    }

    public function view(AuthUser $authUser, Medicao $medicao): bool
    {
        return $authUser->can('View:Medicao');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Medicao');
    }

    public function update(AuthUser $authUser, Medicao $medicao): bool
    {
        return $authUser->can('Update:Medicao');
    }

    public function delete(AuthUser $authUser, Medicao $medicao): bool
    {
        return $authUser->can('Delete:Medicao');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:Medicao');
    }

    public function restore(AuthUser $authUser, Medicao $medicao): bool
    {
        return $authUser->can('Restore:Medicao');
    }

    public function forceDelete(AuthUser $authUser, Medicao $medicao): bool
    {
        return $authUser->can('ForceDelete:Medicao');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Medicao');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Medicao');
    }

    public function replicate(AuthUser $authUser, Medicao $medicao): bool
    {
        return $authUser->can('Replicate:Medicao');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Medicao');
    }

}