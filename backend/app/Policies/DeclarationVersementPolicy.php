<?php

namespace App\Policies;

use App\Models\DeclarationVersement;
use App\Models\User;

/**
 * Le doctorant déclare et suit ses propres versements ; la scolarité les vérifie ; un membre d'équipe n'y a pas accès.
 */
class DeclarationVersementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->estSuperAdmin();
    }

    public function view(User $user, DeclarationVersement $declaration): bool
    {
        return $user->estSuperAdmin() || $this->estLaSienne($user, $declaration);
    }

    public function create(User $user): bool
    {
        return $user->estDoctorant() && $user->doctorant !== null;
    }

    public function annuler(User $user, DeclarationVersement $declaration): bool
    {
        return $this->estLaSienne($user, $declaration);
    }

    public function traiter(User $user, DeclarationVersement $declaration): bool
    {
        return $user->estSuperAdmin();
    }

    private function estLaSienne(User $user, DeclarationVersement $declaration): bool
    {
        return $user->estDoctorant() && $user->doctorant?->id === $declaration->doctorant_id;
    }
}
