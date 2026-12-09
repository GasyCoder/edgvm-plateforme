<?php

namespace App\Policies;

use App\Models\MembreEquipe;
use App\Models\User;

/**
 * Répertoire des membres d'équipe (responsables, encadrants, membres, personnes extérieures) : géré par l'administration.
 */
class MembreEquipePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->estSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->estSuperAdmin();
    }

    public function update(User $user, MembreEquipe $membreEquipe): bool
    {
        return $user->estSuperAdmin();
    }

    public function delete(User $user, MembreEquipe $membreEquipe): bool
    {
        return $user->estSuperAdmin();
    }
}
