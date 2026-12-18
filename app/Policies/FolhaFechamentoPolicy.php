<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\FolhaFechamento;
use Illuminate\Auth\Access\HandlesAuthorization;

class FolhaFechamentoPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:FolhaFechamento');
    }

    public function view(AuthUser $authUser, FolhaFechamento $folhaFechamento): bool
    {
        return $authUser->can('View:FolhaFechamento');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:FolhaFechamento');
    }

    public function update(AuthUser $authUser, FolhaFechamento $folhaFechamento): bool
    {
        return $authUser->can('Update:FolhaFechamento');
    }

    public function delete(AuthUser $authUser, FolhaFechamento $folhaFechamento): bool
    {
        return $authUser->can('Delete:FolhaFechamento');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:FolhaFechamento');
    }

    public function restore(AuthUser $authUser, FolhaFechamento $folhaFechamento): bool
    {
        return $authUser->can('Restore:FolhaFechamento');
    }

    public function forceDelete(AuthUser $authUser, FolhaFechamento $folhaFechamento): bool
    {
        return $authUser->can('ForceDelete:FolhaFechamento');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:FolhaFechamento');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:FolhaFechamento');
    }

    public function replicate(AuthUser $authUser, FolhaFechamento $folhaFechamento): bool
    {
        return $authUser->can('Replicate:FolhaFechamento');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:FolhaFechamento');
    }

}