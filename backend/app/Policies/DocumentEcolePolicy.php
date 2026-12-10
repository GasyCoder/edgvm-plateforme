<?php

namespace App\Policies;

use App\Models\DocumentEcole;
use App\Models\User;

/**
 * La scolarité gère les documents de l'École ; tout compte connecté lit ceux qui sont visibles.
 */
class DocumentEcolePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, DocumentEcole $document): bool
    {
        return $user->estSuperAdmin() || $document->visible_doctorants;
    }

    public function create(User $user): bool
    {
        return $user->estSuperAdmin();
    }

    public function update(User $user, DocumentEcole $document): bool
    {
        return $user->estSuperAdmin();
    }

    public function delete(User $user, DocumentEcole $document): bool
    {
        return $user->estSuperAdmin();
    }
}
