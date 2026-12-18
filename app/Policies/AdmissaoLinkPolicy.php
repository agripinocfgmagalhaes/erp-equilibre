<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\AdmissaoLink;
use Illuminate\Auth\Access\HandlesAuthorization;

class AdmissaoLinkPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:AdmissaoLink');
    }

    public function view(AuthUser $authUser, AdmissaoLink $admissaoLink): bool
    {
        return $authUser->can('View:AdmissaoLink');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:AdmissaoLink');
    }

    public function update(AuthUser $authUser, AdmissaoLink $admissaoLink): bool
    {
        return $authUser->can('Update:AdmissaoLink');
    }

    public function delete(AuthUser $authUser, AdmissaoLink $admissaoLink): bool
    {
        return $authUser->can('Delete:AdmissaoLink');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:AdmissaoLink');
    }

    public function restore(AuthUser $authUser, AdmissaoLink $admissaoLink): bool
    {
        return $authUser->can('Restore:AdmissaoLink');
    }

    public function forceDelete(AuthUser $authUser, AdmissaoLink $admissaoLink): bool
    {
        return $authUser->can('ForceDelete:AdmissaoLink');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:AdmissaoLink');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:AdmissaoLink');
    }

    public function replicate(AuthUser $authUser, AdmissaoLink $admissaoLink): bool
    {
        return $authUser->can('Replicate:AdmissaoLink');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:AdmissaoLink');
    }

}