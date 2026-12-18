<?php

namespace App\Policies;

use App\Models\DocumentEcole;
use App\Models\User;

/**
 * La scolarité gère les documents de l'École ; un membre d'équipe lit ceux qui sont visibles, un doctorant ceux de son niveau ou pour tous.
 */
class DocumentEcolePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, DocumentEcole $document): bool
    {
        if ($user->estSuperAdmin()) {
            return true;
        }

        $doctorant = $user->estDoctorant() ? $user->doctorant : null;

        return $document->visible_doctorants && ($doctorant === null || $document->concerne(DocumentEcole::niveauxDe($doctorant)));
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
